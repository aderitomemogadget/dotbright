<?php
// RRE accounting and existing-order association. Never calls a payment provider.
function dotbright_repair_payment_choice($input)
{
    $value=$input['r_payment_choice'] ?? 'later';
    if (!is_string($value) || !in_array($value,array('later','now'),true)) throw new InvalidArgumentException('Escolha quando pretende pagar a reparação.');
    return $value;
}
function dotbright_repair_payment_ready(PDO $db)
{
    try {$db->query('SELECT repair_order_id,order_id,expected_cents FROM repair_order_billing WHERE 1=0');$db->query('SELECT id,repair_order_id,kind,amount_cents,reference FROM repair_order_money WHERE 1=0');return true;}
    catch(PDOException $e){return false;}
}
function dotbright_repair_money_cents($value,$allowZero=false)
{
    if (!is_string($value) || !preg_match('/^([0-9]{1,7})(?:[.,]([0-9]{1,2}))?$/D',trim($value),$m)) throw new InvalidArgumentException('Indique um valor em euros, com até duas casas decimais.');
    $cents=(int)$m[1]*100+(int)str_pad($m[2] ?? '',2,'0');
    if ((!$allowZero && $cents<=0) || $cents>999999999) throw new InvalidArgumentException('Valor inválido.');
    return $cents;
}
function dotbright_repair_payment_summary(PDO $db,$row)
{
    $q=$db->prepare('SELECT * FROM repair_order_billing WHERE repair_order_id=?');$q->execute(array($row['id']));$billing=$q->fetch(PDO::FETCH_ASSOC);
    $q=$db->prepare('SELECT * FROM repair_order_money WHERE repair_order_id=? ORDER BY id DESC');$q->execute(array($row['id']));$events=$q->fetchAll(PDO::FETCH_ASSOC);
    $paid=$refunded=0;foreach($events as $event){if($event['kind']==='payment')$paid+=(int)$event['amount_cents'];else $refunded+=(int)$event['amount_cents'];}
    $expected=$billing?(int)$billing['expected_cents']:(int)$row['total_cents'];$net=$paid-$refunded;
    return array('order_id'=>$billing?(int)$billing['order_id']:0,'expected_cents'=>$expected,'paid_cents'=>$paid,'refunded_cents'=>$refunded,'net_cents'=>$net,'balance_cents'=>max(0,$expected-$net),'refund_due_cents'=>max(0,$net-$expected),'events'=>$events);
}
function dotbright_repair_payment_order(PDO $db,$orderId,$row)
{
    $q=$db->prepare('SELECT ID,Referencia,Encomenda_Paga,Anulada,TotalDocComIva,email,enc_Email,Metodo_pagamento,MOEDA FROM encomendas WHERE ID=?');$q->execute(array($orderId));$order=$q->fetch(PDO::FETCH_ASSOC);
    if (!$order || (int)$order['Anulada']===1) throw new InvalidArgumentException('Encomenda inexistente ou anulada.');
    if (!in_array(strtoupper(trim((string)$order['MOEDA'])),array('','EUR','EURO','€'),true)) throw new InvalidArgumentException('A encomenda tem uma moeda diferente de euros.');
    $emails=array(strtolower(trim((string)$order['email'])),strtolower(trim((string)$order['enc_Email'])));
    if (!in_array(strtolower(trim($row['customer_email'])),$emails,true)) throw new InvalidArgumentException('O email da encomenda não corresponde ao cliente do pedido RRE.');
    $q=$db->prepare('SELECT COUNT(*) FROM encomendas_produtos WHERE ID_PAI=? AND ID_Produto=?');$q->execute(array($orderId,$row['product_id']));
    if ((int)$q->fetchColumn()!==1) throw new InvalidArgumentException('A encomenda não contém a reparação deste pedido.');
    $q=$db->prepare('SELECT ID_Produto,Qtd FROM encomendas_produtos WHERE ID_PAI=?');$q->execute(array($orderId));$lines=$q->fetchAll(PDO::FETCH_ASSOC);
    if (count($lines)!==1 || !is_numeric($lines[0]['Qtd']) || (float)$lines[0]['Qtd']!==1.0) throw new InvalidArgumentException('Associe uma encomenda exclusiva desta reparação, com quantidade 1.');
    return $order;
}
function dotbright_repair_payment_change(PDO $db,$id,$version,$action,$input,$actor,$system=false)
{
    if (($actor<=0 && !($system && in_array($action,array('link_order','sync_payment'),true))) || !in_array($action,array('link_order','record_payment','record_refund','revise_total','sync_payment'),true)) throw new InvalidArgumentException('Operação financeira inválida.');
    $db->beginTransaction();
    try {
        $lock=$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
        $q=$db->prepare('SELECT * FROM repair_orders WHERE id=?'.$lock);$q->execute(array($id));$row=$q->fetch(PDO::FETCH_ASSOC);
        if (!$row || (int)$row['version']!==(int)$version) throw new RuntimeException('O pedido foi alterado. Recarregue antes de registar o movimento.');
        $before=dotbright_repair_payment_summary($db,$row);
        $q=$db->prepare('SELECT repair_order_id FROM repair_order_billing WHERE repair_order_id=?');$q->execute(array($id));
        if (!$q->fetchColumn()) {$q=$db->prepare('INSERT INTO repair_order_billing (repair_order_id,expected_cents) VALUES (?,?)');$q->execute(array($id,(int)$row['total_cents']));}
        $reason=$input['money_reason'] ?? '';
        if (!is_string($reason) || strlen(trim($reason))<3 || strlen($reason)>1000) throw new InvalidArgumentException('Indique o motivo ou descrição do registo.');
        $reason=trim($reason);
        if ($action==='link_order') {
            $orderId=filter_var($input['money_order_id'] ?? '',FILTER_VALIDATE_INT,array('options'=>array('min_range'=>1)));
            if (!$orderId) throw new InvalidArgumentException('Indique o número da encomenda.');
            if ($before['order_id'] && $before['order_id']!==$orderId) throw new InvalidArgumentException('Este pedido já tem uma encomenda associada.');
            $order=dotbright_repair_payment_order($db,$orderId,$row);
            $expected=dotbright_repair_money_cents(number_format((float)$order['TotalDocComIva'],2,'.',''),true);
            $q=$db->prepare('UPDATE repair_order_billing SET order_id=?,expected_cents=? WHERE repair_order_id=?');$q->execute(array($orderId,$expected,$id));
            if (dotbright_repair_checkout_pending($row)) {
                if (!$system) throw new InvalidArgumentException('Conclua este pedido através do checkout.');
                $details=json_decode($row['details_json'],true,512,JSON_THROW_ON_ERROR);
                $details['checkout_pending']=false;
                $details['checkout_confirmed_at']=gmdate('Y-m-d H:i:s');
                $q=$db->prepare('UPDATE repair_orders SET details_json=?,created_at=? WHERE id=?');
                $q->execute(array(json_encode($details,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$details['checkout_confirmed_at'],$id));
            }
        } elseif ($action==='revise_total') {
            $amount=dotbright_repair_money_cents($input['money_amount'] ?? '',true);
            $q=$db->prepare('UPDATE repair_order_billing SET expected_cents=? WHERE repair_order_id=?');$q->execute(array($amount,$id));
        } else {
            $kind=$action==='record_refund'?'refund':'payment';
            if ($action==='sync_payment') {
                if (!$before['order_id']) throw new InvalidArgumentException('Associe primeiro a encomenda.');
                $order=dotbright_repair_payment_order($db,$before['order_id'],$row);
                if ((int)$order['Encomenda_Paga']!==1) throw new InvalidArgumentException('A encomenda ainda não tem pagamento confirmado.');
                if ($before['paid_cents']>0) throw new InvalidArgumentException('Já existem recebimentos registados. Confirme os movimentos para evitar duplicação.');
                $amount=dotbright_repair_money_cents(number_format((float)$order['TotalDocComIva'],2,'.',''));
                $reference='encomenda:'.$before['order_id'];
            } else {
                if (($input['money_confirm'] ?? '')!=='1') throw new InvalidArgumentException('Confirme que o recebimento ou reembolso já foi efetuado.');
                $amount=dotbright_repair_money_cents($input['money_amount'] ?? '');
                $reference=$input['money_reference'] ?? '';
                if (!is_string($reference) || strlen(trim($reference))<2 || strlen($reference)>120) throw new InvalidArgumentException('Indique a referência do comprovativo, até 120 caracteres.');
                $reference=trim($reference);
            }
            if ($kind==='refund' && $amount>$before['net_cents']) throw new InvalidArgumentException('O reembolso excede o valor recebido ainda disponível.');
            $q=$db->prepare('INSERT INTO repair_order_money (repair_order_id,kind,amount_cents,reference,reason,actor_id,created_at) VALUES (?,?,?,?,?,?,?)');
            $q->execute(array($id,$kind,$amount,$reference,$reason,$actor,gmdate('Y-m-d H:i:s')));
        }
        $q=$db->prepare('UPDATE repair_orders SET version=version+1,updated_at=?,updated_by=? WHERE id=? AND version=?');$q->execute(array(gmdate('Y-m-d H:i:s'),$actor,$id,$version));
        if ($q->rowCount()!==1) throw new RuntimeException('O pedido foi alterado por outro operador.');
        $after=dotbright_repair_payment_summary($db,$row);
        unset($before['events'],$after['events']);$after['reason']=$reason;
        dotbright_repair_workflow_event($db,$id,$actor,'billing_'.$action,$before,$after);
        $db->commit();return $after;
    } catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($e instanceof PDOException && (string)$e->getCode()==='23000')throw new InvalidArgumentException('A encomenda ou referência do comprovativo já está associada a um registo.');throw $e;}
}
function dotbright_repair_payment_reconcile_order(PDO $db,$orderId)
{
    if (!dotbright_repair_payment_ready($db)) return false;
    $q=$db->prepare('SELECT repair_order_id FROM repair_order_billing WHERE order_id=?');$q->execute(array((int)$orderId));$id=(int)$q->fetchColumn();
    if (!$id) return false;
    $row=dotbright_repair_order_find($db,$id);
    $summary=dotbright_repair_payment_summary($db,$row);
    if ($summary['paid_cents']>0) return false; // Manual receipts or a prior callback must never be counted again.
    $order=dotbright_repair_payment_order($db,$orderId,$row);
    if ((int)$order['Encomenda_Paga']!==1) return false;
    dotbright_repair_payment_change($db,$id,$row['version'],'sync_payment',array('money_reason'=>'Pagamento confirmado pela encomenda #'.(int)$orderId),0,true);
    return true;
}
