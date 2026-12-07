<?php
// Reconcile only the latest production MB WAY attempt, never other Easypay methods.
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) exit;

function dotbright_mbw_db()
{
    return new PDO('mysql:host='.$GLOBALS['DB_host'].';dbname='.$GLOBALS['DB_name'].';charset=utf8mb4',
        $GLOBALS['DB_user'], $GLOBALS['DB_pass'], array(PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false));
}

function dotbright_mbw_initial($raw)
{
    $decoded = @unserialize($raw, array('allowed_classes'=>false));
    return is_array($decoded) ? $decoded : json_decode($raw, true);
}

function dotbright_mbw_plan($row, $response)
{
    $initial = dotbright_mbw_initial($row['Resposta1']);
    if ((int)$row['MetodoTipo'] !== 22 || (int)$row['Tipo'] !== 3 ||
        (int)$row['SandBox'] !== 0 || (int)$row['MetodoSandbox'] !== 0 ||
        strtolower(isset($initial['method']['type']) ? $initial['method']['type'] : '') !== 'mbw') {
        return array('result'=>'skipped', 'reason'=>'not_production_mbway');
    }
    if (!empty($row['Encomenda_Paga']) || !empty($row['Anulada']) ||
        !in_array((string)$row['EncEstado'], array('', '0', '1', '5', '14', '15'), true)) {
        return array('result'=>'skipped', 'reason'=>'order_already_handled');
    }
    if (!is_array($response) || !isset($response['id'], $response['method']['type'], $response['payment_status'], $response['value']) ||
        $response['id'] !== $row['checkoutId'] || strtolower($response['method']['type']) !== 'mbw' ||
        !isset($response['currency']) || strtoupper($response['currency']) !== 'EUR' ||
        !is_numeric($response['value']) ||
        (int)round($response['value'] * 100) !== (int)round($row['TotalDocComIva'] * 100)) {
        return array('result'=>'error', 'reason'=>'payment_identity_or_amount_mismatch');
    }
    $status = strtolower($response['payment_status']);
    $states = array('paid'=>array(13,13,1), 'failed'=>array(2,14,0),
        'timeout'=>array(5,14,0), 'error'=>array(4,14,0),
        'deleted'=>array(3,15,0), 'voided'=>array(3,15,0));
    if (!isset($states[$status])) return array('result'=>'pending', 'gateway_status'=>$status);
    return array('result'=>'terminal', 'gateway_status'=>$status,
        'payment_state'=>$states[$status][0], 'order_state'=>$states[$status][1], 'paid'=>$states[$status][2]);
}

function dotbright_mbw_fetch($checkoutId)
{
    if (!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i', $checkoutId)) {
        return array('error'=>'invalid_payment_id', 'raw'=>'');
    }
    $config = isset($GLOBALS['pgm_metodos'][22]) ? $GLOBALS['pgm_metodos'][22] : array();
    if (empty($config['user']) || empty($config['key'])) return array('error'=>'missing_configuration', 'raw'=>'');
    $ch = curl_init('https://api.prod.easypay.pt/2.0/single/'.$checkoutId);
    curl_setopt_array($ch, array(CURLOPT_HTTPGET=>true, CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_CONNECTTIMEOUT=>2, CURLOPT_TIMEOUT=>4, CURLOPT_SSL_VERIFYPEER=>true,
        CURLOPT_SSL_VERIFYHOST=>2, CURLOPT_HTTPHEADER=>array('Accept: application/json',
        'AccountId:'.$config['user'], 'ApiKey:'.$config['key'])));
    $raw = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $errno = curl_errno($ch);
    curl_close($ch);
    if ($errno || $http !== 200 || !is_string($raw)) {
        return array('error'=>'gateway_http_'.$http.'_curl_'.$errno, 'raw'=>'');
    }
    $response = json_decode($raw, true);
    if (!is_array($response)) return array('error'=>'invalid_gateway_json', 'raw'=>'');
    // The existing payment table is latin1: preserve Unicode safely as JSON escapes.
    return array('error'=>'', 'raw'=>json_encode($response), 'response'=>$response);
}

function dotbright_mbw_rows(PDO $db, $orderId=0, $limit=10)
{
    $sql = "SELECT p.*, e.Estado AS EncEstado, e.Encomenda_Paga, e.Anulada,
        e.TotalDocComIva, m.Tipo AS MetodoTipo, m.Sandbox AS MetodoSandbox,
        TIMESTAMPDIFF(SECOND,p.UDate,NOW()) AS CheckedSecondsAgo
        FROM pagamentos_easypay p JOIN encomendas e ON e.ID=p.ID_Encomenda
        JOIN metodos_pagamento m ON m.ID=e.Metodo_pagamento
        LEFT JOIN pagamentos_easypay newer ON newer.ID_Encomenda=p.ID_Encomenda AND newer.ID>p.ID
        WHERE m.Tipo=22 AND m.Sandbox=0 AND p.SandBox=0 AND p.Tipo=3 AND newer.ID IS NULL";
    if ($orderId > 0) $sql .= ' AND e.ID='.(int)$orderId;
    else $sql .= " AND p.Estado=0 AND e.Encomenda_Paga=0 AND e.Anulada=0
        AND e.Estado IN ('','0','1','5','14','15') AND p.CDate>=NOW()-INTERVAL 7 DAY
        AND (p.UDate='0000-00-00 00:00:00' OR p.UDate<NOW()-INTERVAL 20 SECOND)";
    $sort = $orderId > 0 ? 'p.ID DESC' : 'p.UDate ASC,p.ID ASC';
    return $db->query($sql.' ORDER BY '.$sort.' LIMIT '.max(1,min(100,(int)$limit)))->fetchAll();
}

function dotbright_mbw_sync(PDO $db, $orderId, $apply=false, $fetcher=null)
{
    $lockName = 'dotbright_mbw_'.(int)$orderId;
    $lock = $db->prepare('SELECT GET_LOCK(?,0)');
    $lock->execute(array($lockName));
    if (!$lock->fetchColumn()) return array('result'=>'busy');
    try {
        $rows = dotbright_mbw_rows($db, $orderId, 1);
        if (!$rows) return array('result'=>'skipped', 'reason'=>'not_mbway');
        $row = $rows[0];
        $base = array('order'=>(int)$orderId, 'payment'=>(int)$row['ID'], 'state'=>(int)$row['Estado']);
        if ((int)$row['Estado'] !== 0) return $base + array('result'=>'unchanged');
        $initial = dotbright_mbw_initial($row['Resposta1']);
        if (strtolower(isset($initial['method']['type']) ? $initial['method']['type'] : '') !== 'mbw' ||
            !empty($row['Encomenda_Paga']) || !empty($row['Anulada']) ||
            !in_array((string)$row['EncEstado'], array('', '0', '1', '5', '14', '15'), true)) {
            return $base + array('result'=>'skipped', 'reason'=>'order_already_handled_or_wrong_method');
        }
        if ($apply && $row['UDate'] !== '0000-00-00 00:00:00' &&
            isset($row['CheckedSecondsAgo']) && (int)$row['CheckedSecondsAgo'] < 20) {
            return $base + array('result'=>'throttled');
        }
        $fetch = $fetcher ? call_user_func($fetcher, $row['checkoutId']) : dotbright_mbw_fetch($row['checkoutId']);
        $plan = empty($fetch['error']) ? dotbright_mbw_plan($row, $fetch['response']) :
            array('result'=>'error', 'reason'=>$fetch['error']);
        if (!$apply) return $base + $plan;
        $error = $plan['result'] === 'error' ? $plan['reason'] : '';
        // Store the provider reply privately in the existing DB fields; never output credentials/customer data.
        $save = $db->prepare('UPDATE pagamentos_easypay SET Resposta2=?,Erro=?,UDate=NOW() WHERE ID=? AND Estado=0');
        $save->execute(array($fetch['raw'], $error, $row['ID']));
        if ($plan['result'] !== 'terminal') return $base + $plan;
        // One conditional statement covers MyISAM orders and InnoDB payments. Recheck all guards after the HTTP call.
        $update = $db->prepare("UPDATE encomendas e
            JOIN metodos_pagamento m ON m.ID=e.Metodo_pagamento
            JOIN pagamentos_easypay p ON p.ID_Encomenda=e.ID
            LEFT JOIN pagamentos_easypay newer ON newer.ID_Encomenda=e.ID AND newer.ID>p.ID
            SET e.Estado=?,e.Encomenda_Paga=?,e.Transaction_Code=?,p.Estado=?
            WHERE p.ID=? AND p.Estado=0 AND newer.ID IS NULL AND p.Tipo=3 AND p.SandBox=0
            AND m.Tipo=22 AND m.Sandbox=0 AND e.Encomenda_Paga=0 AND e.Anulada=0
            AND e.Estado IN ('','0','1','5','14','15') AND e.TotalDocComIva=?");
        $update->execute(array($plan['order_state'], $plan['paid'], $row['checkoutId'],
            $plan['payment_state'], $row['ID'], $row['TotalDocComIva']));
        if (!$update->rowCount()) return $base + array('result'=>'skipped', 'reason'=>'concurrent_order_change');
        if ($plan['paid']) {
            // Only the caller that won the conditional transition sends the usual paid-order notification.
            update_encomendas_paga((int)$orderId);
            enviarEmailCliente((int)$orderId, '', 13);
        }
        $base['state'] = $plan['payment_state'];
        $plan['result'] = 'updated';
        return $base + $plan;
    } finally {
        $release = $db->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute(array($lockName));
    }
}
