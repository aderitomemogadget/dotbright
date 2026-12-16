<?php
if (!isset($ro_row) || !$ro_row) return;
$ro_events=$ro_events ?? array();
?>
<section class="ro-workflow-history">
<header class="ro-history-heading"><strong>Histórico de alterações</strong><span><?=$ro_events?count($ro_events).' registo(s) recente(s)':'Sem alterações registadas'?></span></header>
<?php if (!$ro_events) { ?><p class="ro-rma-caption">Ainda não existem alterações registadas. As próximas alterações do pedido ficam guardadas com operador e data.</p>
<?php } else { ?><ol class="ro-history-list">
<?php foreach($ro_events as $ro_event) {
    $ro_after=json_decode($ro_event['after_json'],true) ?: array();
    $ro_before=json_decode($ro_event['before_json'] ?? '{}',true) ?: array();
    $ro_changes=array();
    foreach(array('status'=>array('Pedido RRE',dotbright_repair_order_statuses()),'repair_status'=>array('Reparação',dotbright_repair_workflow_statuses()),'product_status'=>array('Equipamento',dotbright_repair_product_statuses())) as $ro_key=>$ro_config) {
        if (!array_key_exists($ro_key,$ro_after) || (($ro_before[$ro_key] ?? null)===$ro_after[$ro_key])) continue;
        $ro_from=isset($ro_before[$ro_key])?($ro_config[1][$ro_before[$ro_key]] ?? $ro_before[$ro_key]):'Não registado';
        $ro_to=$ro_config[1][$ro_after[$ro_key]] ?? $ro_after[$ro_key];
        $ro_changes[]=$ro_config[0].': '.$ro_from.' → '.$ro_to;
    }
    if ($ro_event['event_type']==='rma_origin') {
        $ro_changes[]='Proveniência da RMA #'.(int)($ro_after['rma_id'] ?? 0).': código '.(int)($ro_before['rma_origin'] ?? 0).' → '.($ro_after['rma_origin_label'] ?? (string)($ro_after['rma_origin'] ?? ''));
    } elseif (isset($ro_after['rma_id'])) array_unshift($ro_changes,'Associação à RMA #'.(int)$ro_after['rma_id']);
    $ro_financial=strpos($ro_event['event_type'],'billing_')===0;
    if ($ro_event['event_type']==='service_time') $ro_changes[]='Prazo da reparação: '.($ro_before['label'] ?? 'Não definido').' → '.($ro_after['label'] ?? 'Não definido');
    if ($ro_financial) {
        foreach(array('expected_cents'=>'Valor a cobrar','paid_cents'=>'Recebido','refunded_cents'=>'Reembolsado','balance_cents'=>'Por receber','refund_due_cents'=>'Excesso a devolver') as $key=>$label) {
            if (($ro_before[$key] ?? null)!==($ro_after[$key] ?? null)) $ro_changes[]=$label.': '.number_format(($ro_before[$key] ?? 0)/100,2,',','.').' € → '.number_format(($ro_after[$key] ?? 0)/100,2,',','.').' €';
        }
        if (($ro_before['order_id'] ?? 0)!==($ro_after['order_id'] ?? 0)) $ro_changes[]='Encomenda associada: #'.(int)($ro_after['order_id'] ?? 0);
        if (!empty($ro_after['reason'])) $ro_changes[]='Motivo: '.$ro_after['reason'];
    }
?>
<li><div><strong><?=$ro_event['event_type']==='service_time'?'Prazo da reparação alterado':($ro_financial?'Registo financeiro':($ro_event['event_type']==='rma_origin'?'Proveniência da RMA corrigida':($ro_event['event_type']==='send_to_rma'?'Ficha RMA associada':'Estados do pedido guardados')))?></strong><span><?=$re($ro_event['created_at'])?> UTC · <?=$ro_event['actor_id']?'Operador #'.(int)$ro_event['actor_id']:'Sistema'?></span></div><ul><?php foreach($ro_changes ?: array('Gravação sem alteração dos estados.') as $ro_change) { ?><li><?=$re($ro_change)?></li><?php } ?></ul></li>
<?php } ?></ol><p class="ro-rma-caption">Até 20 registos mais recentes. O histórico anterior mantém-se guardado.</p><?php } ?>
</section>
