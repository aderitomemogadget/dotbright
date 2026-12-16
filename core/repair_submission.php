<?php
// JSON submission, recovery and notification helpers. No actions on include.
require_once __DIR__.'/repair_orders.php';
function dotbright_repair_submission_token($token)
{
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D',$token)) throw new InvalidArgumentException('Atualize a página para iniciar o pedido.');
    return hash('sha256',$token);
}
function dotbright_repair_submission_find(PDO $db,$token)
{
    $hash=dotbright_repair_submission_token($token);
    $q=$db->prepare('SELECT * FROM repair_orders WHERE details_json LIKE ? ORDER BY id DESC LIMIT 1');
    $q->execute(array('%"submission_token":"'.$hash.'"%'));
    return $q->fetch(PDO::FETCH_ASSOC);
}
function dotbright_repair_submission_create(PDO $db,$product,$quote,$input,$token)
{
    $hash=dotbright_repair_submission_token($token);
    $record=dotbright_repair_order_payload($product,$quote,$input);
    $details=json_decode($record['details_json'],true,512,JSON_THROW_ON_ERROR);
    $fingerprint=hash('sha256',json_encode(array($details['customer'],$details['product'],$record['access_mode'],$details['payment_choice']),JSON_THROW_ON_ERROR));
    $mysql=$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql';
    $lock='rre-submit-'.substr(hash('sha256',($GLOBALS['DB_name'] ?? '').$hash),0,48);
    if ($mysql) {
        $q=$db->prepare('SELECT GET_LOCK(?, 5)');$q->execute(array($lock));
        if ((int)$q->fetchColumn()!==1) throw new RuntimeException('Submission is being processed.');
    }
    try {
        $db->beginTransaction();
        $existing=dotbright_repair_submission_find($db,$token);
        if ($existing) {
            $saved=json_decode($existing['details_json'],true);
            if (!hash_equals($saved['submission_fingerprint'] ?? '',$fingerprint)) throw new InvalidArgumentException('Este pedido já foi registado com outros dados. Inicie um novo pedido para alterar os dados.');
            $db->commit();return $existing;
        }
        $details['submission_token']=$hash;$details['submission_fingerprint']=$fingerprint;
        // Reserve an idempotent draft for the cart; confirmation happens with the shop order.
        if ($details['payment_choice']==='now') $details['checkout_pending']=true;
        $record['details_json']=json_encode($details,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $id=dotbright_repair_order_insert($db,$record);
        $db->commit();
        return dotbright_repair_order_find($db,$id);
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    } finally {
        if ($mysql) {$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute(array($lock));}
    }
}
function dotbright_repair_submission_result($row)
{
    if (!$row) return array('ok'=>false,'state'=>'not_found','message'=>'Ainda não foi possível confirmar o registo do pedido.');
    $mail=array();foreach(array('staff','copy','customer') as $role) $mail[$role]=$row[$role.'_mail'];
    if (dotbright_repair_checkout_pending($row)) return array('ok'=>true,'state'=>'checkout_pending','id'=>(int)$row['id'],'reference'=>'','message'=>'Continue para o checkout para concluir o pedido. Ainda não foi enviado nenhum email de confirmação.','mail'=>$mail,'payment_choice'=>'now');
    $details=json_decode($row['details_json'],true);
    return array('ok'=>true,'state'=>'registered','id'=>(int)$row['id'],'reference'=>'REP-'.(int)$row['id'],'message'=>'O seu pedido ficou registado. A equipa irá contactá-lo para confirmar os detalhes e agendar a recolha.','mail'=>$mail,'payment_choice'=>$details['payment_choice'] ?? 'later');
}
function dotbright_repair_submission_messages($row)
{
    $details=json_decode($row['details_json'],true,512,JSON_THROW_ON_ERROR);
    $p=$details['product'];
    $product=array('prod_nome'=>$p['name'],'prod_ref'=>$p['reference'],'Ref_Ean'=>$p['ean']);
    $summary='<p><strong>Pedido: REP-'.(int)$row['id'].'</strong></p>'.dotbright_repair_email_summary($product,$details['customer'],$details['quote'],$details['payment_choice'] ?? 'later');
    $summary.='<p><strong>Opção de pagamento:</strong> '.(($details['payment_choice'] ?? 'later')==='now'?'Pagar agora, através do checkout. A escolha não confirma o pagamento.':'Pagar após a reparação.').'</p>';
    $html='<p>Pedido de recolha solicitado com sucesso!</p><p>Recebemos o seu pedido. A equipa irá confirmar consigo os detalhes e o valor estimado, agendar a recolha e combinar o pagamento. Este email confirma a receção do pedido; a recolha ainda está sujeita a agendamento.</p>'.$summary;
    if (($details['payment_choice'] ?? 'later')==='now') $html=str_replace('agendar a recolha e combinar o pagamento.','agendar a recolha. O pedido foi concluído no checkout; o pagamento depende da confirmação do método escolhido.',$html);
    $html.='<h3>Próximos passos</h3><p><strong>1. Acondicionamento:</strong> proteja devidamente o equipamento dentro de uma caixa de envio.</p><p><strong>2. Recolha:</strong> aguarde o contacto da equipa para confirmar a data e o período.</p><p><strong>3. Reparação:</strong> após a receção, a equipa dará seguimento à intervenção e contactá-lo-á caso seja necessário confirmar informações adicionais.</p><p>Para esclarecimentos, contacte-nos pelo <a href="https://wa.me/351914228888">WhatsApp 914 228 888</a>.</p><p>Cumprimentos,<br>Equipa DotBright — Serviço RRE</p>';
    return array('staff'=>array('assistencia@dotbright.pt',$summary),'customer'=>array($row['customer_email'],$html),'copy'=>array('aderitofernandes@gmail.com',$summary));
}
function dotbright_repair_submission_notify(PDO $db,$row,$sender=null)
{
    // Re-read so stale browser tabs cannot dispatch a draft or miss its confirmation.
    $row=dotbright_repair_order_find($db,(int)$row['id']);
    if (!$row || dotbright_repair_checkout_pending($row)) return;
    $sender=$sender ?: 'dotbright_repair_order_send';
    foreach(dotbright_repair_submission_messages($row) as $role=>$message) {
        // Claim before SMTP. Concurrent dispatches and repeats cannot resend a role.
        $q=$db->prepare('UPDATE repair_orders SET '.$role.'_mail=?,mail_updated_at=? WHERE id=? AND '.$role.'_mail=?');
        $q->execute(array('uncertain',gmdate('Y-m-d H:i:s'),(int)$row['id'],'pending'));
        if ($q->rowCount()!==1) continue;
        try {
            $ok=(bool)$sender((int)$row['id'],$role,$message[0],'Pedido de recolha para reparação.',$message[1]);
            // Preserve an explicit transport result, including intentionally skipped mail.
            $q=$db->prepare('UPDATE repair_orders SET '.$role.'_mail=?,mail_updated_at=? WHERE id=? AND '.$role.'_mail=?');
            $q->execute(array($ok?'accepted':'failed',gmdate('Y-m-d H:i:s'),(int)$row['id'],'uncertain'));
        }
        catch(Throwable $e) {error_log('Repair notification interrupted: order='.(int)$row['id'].' role='.$role.' type='.get_class($e));}
        // Each recipient is independent: failure must not skip the customer.
    }
}
function dotbright_repair_submission_json($data,$status=200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
    echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
}
function dotbright_repair_submission_handle($input)
{
    // Neither SMTP nor a slow notification request may keep the session locked.
    if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
    $responded=false;
    try {
        $token=$input['r_submission_token'] ?? '';
        dotbright_repair_submission_token($token);
        $db=dotbright_repair_orders_db();
        $action=$input['r_action'] ?? 'submit';
        if (!in_array($action,array('submit','status','notify'),true)) throw new InvalidArgumentException('Operação inválida.');
        if ($action==='submit') {
            $product=get_produtc_info((int)($input['prod_id'] ?? 0));
            if (!is_array($product) || empty($product['prod_id'])) throw new InvalidArgumentException('Não foi possível identificar a reparação.');
            $row=dotbright_repair_submission_create($db,$product,dotbright_repair_quote($product),$input,$token);
        } else $row=dotbright_repair_submission_find($db,$token);
        if ($action==='notify' && $row && !dotbright_repair_checkout_pending($row)) {
            ignore_user_abort(true);@set_time_limit(180);
            dotbright_repair_submission_json(array('ok'=>true,'state'=>'notifications_started'));
            $responded=true;
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            // Runs after the registration response, independently of the UI result.
            dotbright_repair_submission_notify($db,$row);
        } else dotbright_repair_submission_json(dotbright_repair_submission_result($row));
    } catch(InvalidArgumentException $e) {
        if (!$responded) dotbright_repair_submission_json(array('ok'=>false,'state'=>'validation_error','message'=>$e->getMessage()),422);
    } catch(Throwable $e) {
        error_log('Repair submission failed: type='.get_class($e));
        if (!$responded) dotbright_repair_submission_json(array('ok'=>false,'state'=>'unconfirmed','message'=>'Não foi possível confirmar o pedido. Verifique o estado antes de voltar a submeter.'),503);
    }
}
