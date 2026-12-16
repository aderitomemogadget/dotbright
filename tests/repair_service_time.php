<?php
require __DIR__.'/repair_payments.php';
foreach(array('1 hora','7 dias úteis','24 a 48 horas','Prazo a confirmar após diagnóstico') as $label) {
    $articleQuote=$quote;$articleQuote['service']['time']=$label;
    $inherited=dotbright_repair_submission_create($submission_db,$p,$articleQuote,$submission_input,bin2hex(random_bytes(32)));
    ro_assert(dotbright_repair_order_time($inherited)===array('label'=>$label,'override'=>false),'New request did not inherit free-text article duration.');
    $articleQuote['service']['time']='Alterado depois';
    $reloaded=dotbright_repair_order_find($submission_db,$inherited['id']);
    ro_assert(dotbright_repair_order_time($reloaded)['label']===$label,'Saved request duration changed after catalogue changes.');
}
$timeRow=dotbright_repair_order_find($submission_db,$other['id']);
$original=json_decode($timeRow['details_json'],true);
$originalLabel=dotbright_repair_order_time($timeRow)['label'];
$eventCount=(int)$submission_db->query('SELECT COUNT(*) FROM repair_order_events')->fetchColumn();
$label='24 a 48 horas úteis — sujeito à disponibilidade de peças';
dotbright_repair_order_time_update($submission_db,$timeRow['id'],(int)$timeRow['version'],$label,16);
$edited=dotbright_repair_order_find($submission_db,$timeRow['id']);
ro_assert(dotbright_repair_order_time($edited)===array('label'=>$label,'override'=>true),'Free-text override did not persist.');
$saved=json_decode($edited['details_json'],true);unset($saved['service_time_text']);
ro_assert($saved===$original && $edited['total_cents']===$timeRow['total_cents'],'Time edit changed original snapshot, token or price.');
$event=$submission_db->query("SELECT * FROM repair_order_events WHERE event_type='service_time' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
ro_assert((int)$event['actor_id']===16 && json_decode($event['before_json'],true)['label']===$originalLabel && json_decode($event['after_json'],true)['label']===$label,'History lost operator or before/after text.');
ro_throws(function()use($submission_db,$timeRow){dotbright_repair_order_time_update($submission_db,$timeRow['id'],(int)$timeRow['version'],'Outro prazo',16);},'Stale time edit accepted.');
foreach(array('<script>',array('2'),str_repeat('á',121),"duas\nlinhas","teste\x00", "\xC3\x28") as $bad) ro_throws(function()use($submission_db,$edited,$bad){dotbright_repair_order_time_update($submission_db,$edited['id'],(int)$edited['version'],$bad,16);},'Invalid duration text accepted.');
ro_assert((int)$submission_db->query('SELECT COUNT(*) FROM repair_order_events')->fetchColumn()===$eventCount+1,'Failed edits leaked audit events.');
foreach(array(array('service_time_hours'=>'1.00','expected'=>'1 hora'),array('service_time'=>array('value'=>'7.00','unit'=>'days'),'expected'=>'7 dias')) as $old) {
    $legacy=$timeRow;$legacyDetails=$original;$expected=$old['expected'];unset($old['expected']);
    $legacy['details_json']=json_encode(array_merge($legacyDetails,$old));
    ro_assert(dotbright_repair_order_time($legacy)['label']===$expected,'Legacy numeric duration lost.');
}
dotbright_repair_order_time_update($submission_db,$edited['id'],(int)$edited['version'],'',16);
$restored=dotbright_repair_order_find($submission_db,$edited['id']);
ro_assert(dotbright_repair_order_time($restored)===array('label'=>$originalLabel,'override'=>false),'Clearing text failed to restore original duration.');
echo "PASS: free-text article inheritance, individual edits, unchanged snapshots and money, audit, length/HTML/UTF-8 validation, concurrency, legacy hours/days and reset. SQLite only.\n";
