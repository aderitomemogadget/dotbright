<?php
if (!isset($ro_row,$ro_csrf) || !$ro_row) return;
$ro_status_fields=array('status'=>array('Pedido RRE','Receção e gestão do pedido.',$ro_labels));
if ($ro_workflow) $ro_status_fields+=array(
    'repair_status'=>array('Reparação e pagamento','Encaminhamento e situação da reparação.',dotbright_repair_workflow_statuses()),
    'product_status'=>array('Situação do equipamento','Receção, transporte e entrega ao cliente.',dotbright_repair_product_statuses()));
?>
<div class="ro-operations ro-operations-single">
<section class="ro-management" aria-label="Acompanhamento do pedido">
<div class="ro-section-title"><span class="ro-step-number">1</span><div><h3>Acompanhar o pedido</h3><p>Atualize a gestão do pedido e a situação do equipamento.</p></div></div>
<form method="post" action="pagina.php" class="ro-status-form">
<input type="hidden" name="_csrf" value="<?=$re($ro_csrf)?>"><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?=(int)$ro_row['id']?>"><input type="hidden" name="version" value="<?=(int)$ro_row['version']?>">
<?php foreach($ro_status_fields as $ro_field=>$ro_config) { ?>
<label for="ro-<?=$re($ro_field)?>"><strong><?=$re($ro_config[0])?></strong><select id="ro-<?=$re($ro_field)?>" name="<?=$re($ro_field)?>" aria-describedby="ro-help-<?=$re($ro_field)?>">
<?php foreach($ro_config[2] as $ro_value=>$ro_label) { ?><option value="<?=$re($ro_value)?>" <?=($ro_row[$ro_field] ?? '')===$ro_value?'selected':''?>><?=$re($ro_value==='not_recorded'?'Por definir':$ro_label)?></option><?php } ?>
</select><small id="ro-help-<?=$re($ro_field)?>"><?=$re($ro_config[1])?></small></label>
<?php } ?>
<div class="ro-save-row"><span>Última atualização: <?=$re($ro_row['updated_at'])?> UTC<?php if ($ro_row['updated_by']) { ?> · Operador #<?=(int)$ro_row['updated_by']?><?php } ?></span><button type="submit">Guardar estados do pedido</button></div>
</form>
</section>
</div>
