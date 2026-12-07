<?php
// Dedicated Multibanco reconciliation: no reference generation and no MB WAY/card handling.
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) exit;

function dotbright_lusopay_mb_db()
{
    return new PDO('mysql:host='.$GLOBALS['DB_host'].';dbname='.$GLOBALS['DB_name'].';charset=utf8mb4',
        $GLOBALS['DB_user'], $GLOBALS['DB_pass'], array(PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false));
}

function dotbright_lusopay_mb_cents($value)
{
    if (!is_string($value) && !is_int($value)) return null;
    if (!preg_match('/\A([0-9]{1,8})(?:\.([0-9]{1,4}))?\z/', (string)$value, $match)) return null;
    $fraction = str_pad(isset($match[2]) ? $match[2] : '', 4, '0');
    if (substr($fraction, 2) !== '00') return null;
    return (int)$match[1] * 100 + (int)substr($fraction, 0, 2);
}

function dotbright_lusopay_mb_parse($xml)
{
    if (!is_string($xml) || strlen($xml) > 4*1024*1024 || stripos($xml, '<!DOCTYPE') !== false) {
        throw new RuntimeException('invalid_provider_xml');
    }
    $previous = libxml_use_internal_errors(true);
    try {
        $doc = new DOMDocument();
        if (!$doc->loadXML($xml, LIBXML_NONET)) throw new RuntimeException('invalid_provider_xml');
        $xpath = new DOMXPath($doc);
        if ($xpath->query('//*[local-name()="Fault"]')->length) throw new RuntimeException('provider_soap_fault');
        $result = $xpath->query('//*[local-name()="getNewDynamicMovementsByDatesResult"]');
        if ($result->length !== 1 || !$xpath->query('.//*[local-name()="diffgram"]', $result->item(0))->length) {
            throw new RuntimeException('unexpected_provider_dataset');
        }
        $movements = array();
        foreach ($xpath->query('.//*[local-name()="diffgram"]//*[local-name()="Table"]', $result->item(0)) as $table) {
            $movement = array();
            foreach ($table->childNodes as $field) {
                if ($field instanceof DOMElement) {
                    if (isset($movement[$field->localName])) throw new RuntimeException('duplicate_provider_field');
                    $movement[$field->localName] = trim($field->textContent);
                }
            }
            // A schema/authentication error is not an empty, successful payment response.
            foreach (array('id','reference','amount','serviceId','description','transactionDateTime') as $field) {
                if (!isset($movement[$field])) throw new RuntimeException('incomplete_provider_movement');
            }
            $movements[] = $movement;
        }
        return $movements;
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }
}

function dotbright_lusopay_mb_fetch($profile, $days=7)
{
    if (empty($profile['chavebo']) || !preg_match('/\A[0-9]{9}\z/', $profile['subentidade'])) {
        throw new RuntimeException('missing_lusopay_configuration');
    }
    $escape = function($value) { return htmlspecialchars($value, ENT_XML1|ENT_QUOTES, 'UTF-8'); };
    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $start = $now->modify('-'.max(1,min(31,(int)$days)).' days')->format('Y-m-d\TH:i:sP');
    $end = $now->format('Y-m-d\TH:i:sP');
    $xml = '<?xml version="1.0" encoding="utf-8"?>'.
        '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/" xmlns:t="http://tempuri.org/">'.
        '<soap:Body><t:getNewDynamicMovementsByDates><t:clientGuid>'.$escape($profile['chavebo']).
        '</t:clientGuid><t:vatNumber>'.$escape($profile['subentidade']).'</t:vatNumber>'.
        '<t:startDate>'.$start.'</t:startDate><t:endDate>'.$end.'</t:endDate>'.
        '</t:getNewDynamicMovementsByDates></soap:Body></soap:Envelope>';
    $ch = curl_init('https://services.lusopay.com/PaymentServices/PaymentServices.svc');
    curl_setopt_array($ch, array(CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>$xml,
        CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>3, CURLOPT_TIMEOUT=>20,
        CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_HTTPHEADER=>array('Content-Type: text/xml; charset=utf-8',
        'SOAPAction: http://tempuri.org/IPaymentServices/getNewDynamicMovementsByDates')));
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $errno = curl_errno($ch);
    curl_close($ch);
    if ($errno || $status !== 200 || !is_string($raw)) {
        throw new RuntimeException('lusopay_http_'.$status.'_curl_'.$errno);
    }
    return array('movements'=>dotbright_lusopay_mb_parse($raw), 'raw'=>$raw);
}

function dotbright_lusopay_mb_plan($row, $profile, $movement)
{
    if ((int)$profile['Tipo'] !== 9 || (int)$profile['Sandbox'] !== 0 ||
        (int)$row['Metodo_pagamento'] !== (int)$profile['ID']) {
        return array('result'=>'skipped', 'reason'=>'other_payment_method');
    }
    if (!empty($row['Encomenda_Paga']) || !empty($row['Anulada']) ||
        !in_array((string)$row['Estado'], array('', '0', '1', '5', '14', '15'), true)) {
        return array('result'=>'skipped', 'reason'=>'order_already_handled');
    }
    foreach (array('id','reference','amount','serviceId','description','transactionDateTime') as $field) {
        if (!isset($movement[$field]) || !is_string($movement[$field])) return array('result'=>'error', 'reason'=>'invalid_movement');
    }
    if ($movement['serviceId'] !== '1') return array('result'=>'skipped', 'reason'=>'not_multibanco');
    if (!preg_match('/\A[1-9][0-9]{0,18}\z/', $movement['id']) ||
        !preg_match('/\A[1-9][0-9]{0,9}\z/', $movement['description']) ||
        (string)$row['ID'] !== $movement['description'] ||
        !preg_match('/\A[0-9]{9}\z/', $movement['reference']) ||
        !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T/', $movement['transactionDateTime']) ||
        strtotime($movement['transactionDateTime']) === false) {
        return array('result'=>'error', 'reason'=>'invalid_movement_identity');
    }
    $paid = dotbright_lusopay_mb_cents($movement['amount']);
    $expected = dotbright_lusopay_mb_cents($row['TotalDocComIva']);
    if ($paid === null || $paid <= 0 || $paid !== $expected ||
        $paid !== dotbright_lusopay_mb_cents($row['ReferenceValue']) ||
        $row['Ref_atm'] !== $movement['reference'] || $row['StoredReference'] !== $movement['reference'] ||
        !preg_match('/\A[0-9]{5}\z/', $profile['entidade']) || $row['Ent_atm'] !== $profile['entidade']) {
        return array('result'=>'error', 'reason'=>'reference_entity_or_amount_mismatch');
    }
    return array('result'=>'confirmed', 'order_state'=>13);
}

function dotbright_lusopay_mb_sync(PDO $db, $profile, $movement, $apply=false)
{
    if (!isset($movement['description']) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $movement['description'])) {
        return array('result'=>'skipped', 'reason'=>'unknown_order');
    }
    $orderId = (int)$movement['description'];
    $base = array('order'=>$orderId, 'movement'=>isset($movement['id']) ? $movement['id'] : '');
    $lockName = 'dotbright_lusopay_mb_'.$orderId;
    $lock = $db->prepare('SELECT GET_LOCK(?,0)');
    $lock->execute(array($lockName));
    if (!$lock->fetchColumn()) return $base + array('result'=>'busy');
    try {
        $query = $db->prepare('SELECT e.*,r.refMB AS StoredReference,r.value AS ReferenceValue
            FROM encomendas e JOIN magnimeiosreferences r ON r.id_order=e.ID AND r.refMB=e.Ref_atm
            WHERE e.ID=? AND e.Metodo_pagamento=?');
        $query->execute(array($orderId,$profile['ID']));
        $row = $query->fetch();
        if (!$row) return $base + array('result'=>'skipped','reason'=>'no_matching_lusopay_order');
        $plan = dotbright_lusopay_mb_plan($row,$profile,$movement);
        if (!$apply || $plan['result'] !== 'confirmed') return $base + $plan;
        // MyISAM order: the conditional update wins once, even if a callback/manual action races this job.
        $update = $db->prepare("UPDATE encomendas e
            JOIN metodos_pagamento m ON m.ID=e.Metodo_pagamento
            JOIN magnimeiosreferences r ON r.id_order=e.ID AND r.refMB=e.Ref_atm
            SET e.Encomenda_Paga=1,e.Estado='13',e.Transaction_Code=?
            WHERE e.ID=? AND e.Metodo_pagamento=? AND m.Tipo=9 AND m.Sandbox=0
            AND e.Encomenda_Paga=0 AND e.Anulada=0 AND e.Estado IN ('','0','1','5','14','15')
            AND e.Ref_atm=? AND e.Ent_atm=? AND m.entidade=e.Ent_atm
            AND e.TotalDocComIva=? AND CAST(r.value AS DECIMAL(10,4))=e.TotalDocComIva");
        $update->execute(array($movement['id'],$orderId,$profile['ID'],$movement['reference'],
            $profile['entidade'],$row['TotalDocComIva']));
        if (!$update->rowCount()) return $base + array('result'=>'skipped','reason'=>'concurrent_order_change');
        $result = $base + array('result'=>'updated','order_state'=>13);
        try {
            update_encomendas_paga($orderId);
            enviarEmailCliente($orderId,'',13);
        } catch (Throwable $e) {
            // Keep the confirmed payment; never resend automatically and risk duplicate notifications/stock effects.
            $result['followup_error'] = get_class($e);
        }
        return $result;
    } finally {
        $release = $db->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute(array($lockName));
    }
}
