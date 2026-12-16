<?php
/** Internal RRE workflow. No schema changes, notifications or side effects on include. */
function dotbright_repair_workflow_statuses()
{
    return array('not_recorded'=>'Não registado (anterior)','received'=>'Recebido','awaiting_quote'=>'Aguarda orçamento',
        'awaiting_approval'=>'Aguarda aprovação','awaiting_payment'=>'Aguarda pagamento','paid'=>'Pago',
        'completed'=>'Terminado','cancelled'=>'Cancelado');
}
function dotbright_repair_product_statuses()
{
    return array('not_recorded'=>'Não registado (anterior)','awaiting_collection'=>'Aguarda recolha','in_transit'=>'Em transporte para assistência',
        'received'=>'Produto recebido','under_analysis'=>'Produto em análise','under_repair'=>'Em reparação',
        'ready_for_delivery'=>'Pronto para entrega','shipped'=>'Enviado ao cliente','delivered'=>'Entregue ao cliente');
}
function dotbright_repair_workflow_ready(PDO $db)
{
    try {
        $db->query('SELECT repair_status,product_status,rma_id,rma_sent_at,rma_sent_by FROM repair_orders WHERE 1=0');
        $db->query('SELECT id,repair_order_id,event_type,actor_id,before_json,after_json,created_at FROM repair_order_events WHERE 1=0');
        return true;
    } catch (PDOException $e) { return false; }
}
function dotbright_repair_rma_ready(PDO $db)
{
    return false; // The existing RMA system is outside this migration.
}
function dotbright_repair_workflow_event(PDO $db,$id,$actor,$type,$before,$after)
{
    $q=$db->prepare('INSERT INTO repair_order_events (repair_order_id,event_type,actor_id,before_json,after_json,created_at) VALUES (?,?,?,?,?,?)');
    $q->execute(array($id,$type,$actor,json_encode($before,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),json_encode($after,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),gmdate('Y-m-d H:i:s')));
}
function dotbright_repair_order_time($row)
{
    $details=json_decode($row['details_json'] ?? '{}',true) ?: array();
    $label=$details['quote']['service']['time'] ?? 'Sob consulta';
    if (isset($details['service_time_text'])) return array('label'=>$details['service_time_text'],'override'=>true);
    $time=$details['service_time'] ?? (isset($details['service_time_hours'])?array('value'=>$details['service_time_hours'],'unit'=>'hours'):null);
    $override=$time!==null;
    if ($override) $label=rtrim(rtrim(str_replace('.',',',$time['value']),'0'),',').' '.($time['unit']==='days'?((float)$time['value']===1.0?'dia':'dias'):((float)$time['value']===1.0?'hora':'horas'));
    return array('label'=>$label,'override'=>$override);
}
function dotbright_repair_order_time_update(PDO $db,$id,$version,$value,$actor)
{
    if ($actor<=0) throw new InvalidArgumentException('Operador inválido.');
    $value=dotbright_repair_time_text($value);
    $db->beginTransaction();
    try {
        $row=dotbright_repair_order_find($db,$id);
        if (!$row || (int)$row['version']!==$version) throw new RuntimeException('O pedido foi alterado. Recarregue antes de guardar o prazo.');
        if (dotbright_repair_checkout_pending($row)) throw new InvalidArgumentException('Conclua primeiro o checkout deste pedido.');
        $before=dotbright_repair_order_time($row);
        $details=json_decode($row['details_json'],true,512,JSON_THROW_ON_ERROR);
        unset($details['service_time_hours'],$details['service_time'],$details['service_time_text']);
        if ($value!=='') $details['service_time_text']=$value;
        $json=json_encode($details,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $q=$db->prepare('UPDATE repair_orders SET details_json=?,version=version+1,updated_at=?,updated_by=? WHERE id=? AND version=?');
        $q->execute(array($json,gmdate('Y-m-d H:i:s'),$actor,$id,$version));
        if ($q->rowCount()!==1) throw new RuntimeException('O pedido foi alterado. Recarregue antes de guardar o prazo.');
        $row['details_json']=$json;
        dotbright_repair_workflow_event($db,$id,$actor,'service_time',$before,dotbright_repair_order_time($row));
        $db->commit();
    } catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function dotbright_repair_workflow_update(PDO $db,$id,$version,$status,$repair,$product,$actor)
{
    if (!isset(dotbright_repair_order_statuses()[$status]) || !isset(dotbright_repair_workflow_statuses()[$repair]) || !isset(dotbright_repair_product_statuses()[$product])) throw new InvalidArgumentException('Estado inválido.');
    if ($actor<=0) throw new InvalidArgumentException('Operador inválido.');
    $db->beginTransaction();
    try {
        $before=dotbright_repair_order_find($db,$id);
        if (!$before || (int)$before['version']!==$version) throw new RuntimeException('O pedido foi alterado por outro utilizador. Recarregue antes de guardar.');
        $q=$db->prepare('UPDATE repair_orders SET status=?,repair_status=?,product_status=?,version=version+1,updated_at=?,updated_by=? WHERE id=? AND version=?');
        $q->execute(array($status,$repair,$product,gmdate('Y-m-d H:i:s'),$actor,$id,$version));
        if ($q->rowCount()!==1) throw new RuntimeException('O pedido foi alterado por outro utilizador. Recarregue antes de guardar.');
        dotbright_repair_workflow_event($db,$id,$actor,'status',array_intersect_key($before,array_flip(array('status','repair_status','product_status'))),array('status'=>$status,'repair_status'=>$repair,'product_status'=>$product));
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
}

// Fail closed even if an old caller attempts an RMA action directly.
function dotbright_repair_send_to_rma(PDO $db,$id,$version,$input,$actor)
{
    throw new RuntimeException('A transferência RMA está desativada nesta instalação.');
}
function dotbright_repair_rma_fix_origin(PDO $db,$id,$version,$origin,$expected,$actor)
{
    throw new RuntimeException('As alterações à RMA estão desativadas nesta instalação.');
}
