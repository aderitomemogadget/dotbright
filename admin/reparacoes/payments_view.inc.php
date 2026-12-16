<?php
if (!isset($ro_row,$ro_csrf) || !$ro_row) return;
$ro_money_choice=($ro_details['payment_choice'] ?? 'later')==='now'?'Pagar agora':'Pagar após a reparação';
$ro_money_ready=isset($ro_db) && dotbright_repair_payment_ready($ro_db);
$ro_money=$ro_money_ready?dotbright_repair_payment_summary($ro_db,$ro_row):null;
$ro_euros=function($cents){return number_format($cents/100,2,',','.').' €';};
$ro_payment_state='Sem pagamento registado';
if ($ro_money) {
    if ($ro_money['paid_cents']===0) $ro_payment_state=$ro_money['order_id']?'Encomenda criada · Aguarda pagamento':'Aguarda pagamento';
    elseif ($ro_money['net_cents']===0 && $ro_money['refunded_cents']>0) $ro_payment_state='Recebimento totalmente reembolsado';
    elseif ($ro_money['balance_cents']>0) $ro_payment_state='Pagamento parcial · Saldo por receber';
    elseif ($ro_money['refund_due_cents']>0) $ro_payment_state='Valor a devolver';
    else $ro_payment_state='Valor a cobrar recebido';
}
?>
<section class="ro-payments" id="ro-payments" aria-labelledby="ro-payments-heading">
<header class="ro-payments-heading"><div><h3 id="ro-payments-heading">Pagamento e reembolsos</h3><p>Opção escolhida: <?=($ro_details['payment_choice'] ?? 'later')==='now'?'pagamento no checkout':'pagamento após a reparação'?>.</p></div></header>
<?php if (!$ro_money_ready) { ?><p>Para ativar a associação à encomenda e os movimentos financeiros, aplique o SQL de pagamentos enviado no chat.</p>
<?php } else { ?>
<div class="ro-payment-status"><div><span>Estado do pagamento</span><strong><?=$re($ro_payment_state)?></strong><?php if ($ro_money['paid_cents']===0) { ?><p>Finalizar a encomenda não confirma o pagamento. Ainda não existe nenhum recebimento registado.</p><?php } ?></div><div class="ro-payment-order"><span>Encomenda associada</span><?php if ($ro_money['order_id']) { ?><a href="../encomendas/pagina.php?ID=<?=(int)$ro_money['order_id']?>">#<?=(int)$ro_money['order_id']?> · Ver encomenda →</a><?php } else { ?><strong>Sem encomenda associada</strong><?php } ?></div></div>
<dl class="ro-payment-summary">
<?php foreach(array('expected_cents'=>'Valor a cobrar','paid_cents'=>'Recebido','refunded_cents'=>'Reembolsado','balance_cents'=>'Por receber','refund_due_cents'=>'Excesso a devolver') as $key=>$label){$ro_show($label,$ro_euros($ro_money[$key]));} ?>
</dl>
<?php if (!empty($ro_can_reveal) && !empty($ro_workflow)) { ?>
<details class="ro-payment-actions"><summary>Gerir movimentos financeiros <span>▾</span></summary>
<p>Use esta área para atualizar o controlo financeiro. Estes registos não executam cobranças nem transferências bancárias.</p>
<form method="post" action="pagina.php#ro-payments" class="ro-payment-form">
<input type="hidden" name="_csrf" value="<?=$re($ro_csrf)?>"><input type="hidden" name="id" value="<?=(int)$ro_row['id']?>"><input type="hidden" name="version" value="<?=(int)$ro_row['version']?>">
<label>Operação<select name="action" required><option value="">Escolher operação…</option><?php if (!$ro_money['order_id']) { ?><option value="link_order">Associar encomenda existente</option><?php } else { ?><option value="sync_payment">Consultar pagamento confirmado na encomenda</option><?php } ?><option value="record_payment">Registar recebimento já efetuado</option><option value="revise_total">Alterar valor a cobrar</option><option value="record_refund">Registar reembolso já efetuado</option></select></label>
<label data-money-field="order">Número da encomenda<input name="money_order_id" type="number" min="1" inputmode="numeric"></label>
<label data-money-field="amount">Valor em euros<input name="money_amount" inputmode="decimal" placeholder="Ex.: 139,90"></label>
<label data-money-field="reference">Referência do comprovativo<input name="money_reference" maxlength="120" placeholder="Obrigatória em recebimentos e reembolsos manuais"></label>
<label class="ro-payment-reason">Motivo / descrição<textarea name="money_reason" required minlength="3" maxlength="1000" rows="3" placeholder="Descreva o motivo da operação escolhida"></textarea></label>
<label class="ro-payment-confirm" data-money-field="confirm"><input type="checkbox" name="money_confirm" value="1"> Em registos manuais de recebimento ou reembolso, confirmo que o movimento já foi efetuado e tenho o comprovativo.</label>
<div class="ro-payment-save"><button type="submit">Guardar registo financeiro</button></div>
</form>
<p>Para reembolsar: confirme o recebimento, ajuste o valor a cobrar (0 € se a reparação for impossível), efetue a devolução pelo meio de pagamento original e registe aqui o valor e o comprovativo. O total reembolsado não pode exceder os recebimentos.</p>
</details>
<?php } ?>
<?php if ($ro_money['events']) { ?><div class="ro-table"><table><thead><tr><th>Data UTC</th><th>Movimento</th><th>Valor</th><th>Comprovativo</th><th>Motivo</th><th>Operador</th></tr></thead><tbody>
<?php foreach($ro_money['events'] as $entry){ ?><tr><td><?=$re($entry['created_at'])?></td><td><?=$entry['kind']==='payment'?'Recebimento':'Reembolso'?></td><td><?=$re($ro_euros($entry['amount_cents']))?></td><td><?=$re($entry['reference'])?></td><td><?=$re($entry['reason'])?></td><td>#<?=(int)$entry['actor_id']?></td></tr><?php } ?>
</tbody></table></div><?php } ?>
<?php } ?></section>
