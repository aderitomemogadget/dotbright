<?php
// Reuse the in-memory repair fixtures and exercise the real submission helpers.
require __DIR__.'/repair_orders.php';
require_once __DIR__.'/../core/repair_submission.php';
$submission_db=new PDO('sqlite::memory:',null,null,array(PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION));
$submission_db->exec($schema);
$token=bin2hex(random_bytes(32));
$submission_input=array_merge($current,array('r_acesso'=>'refuse','r_entrega_tipo'=>'same'));
$quote=dotbright_repair_quote($p);
$one=dotbright_repair_submission_create($submission_db,$p,$quote,$submission_input,$token);
$two=dotbright_repair_submission_create($submission_db,$p,$quote,$submission_input,$token);
ro_assert($one['id']===$two['id'] && (int)$submission_db->query('SELECT COUNT(*) FROM repair_orders')->fetchColumn()===1,'Repeated submission created a duplicate.');
ro_assert($one['staff_mail']==='pending' && $one['customer_mail']==='pending','Registration must not send or claim any email.');
ro_assert(strpos($one['details_json'],$token)===false,'Raw recovery token stored.');
ro_assert(dotbright_repair_submission_find($submission_db,$token)['id']===$one['id'],'Lost response recovery failed.');
ro_assert(dotbright_repair_submission_find($submission_db,bin2hex(random_bytes(32)))===false,'Another token exposed an order.');
ro_throws(function()use($submission_db,$p,$quote,$submission_input,$token){dotbright_repair_submission_create($submission_db,$p,$quote,array_merge($submission_input,array('r_nome'=>'Outro cliente')),$token);},'Token reuse with different data accepted.');
ro_throws(function(){dotbright_repair_submission_token(array('invalid'));},'Invalid token accepted.');
$sent=array();
$sender=function($id,$role,$to,$subject,$html)use(&$sent,$submission_db,$one){
    $sent[]=$role;
    // Re-entrant notification dispatch must not claim the same role again.
    if ($role==='staff') {
        dotbright_repair_submission_notify($submission_db,$one,function($id,$next)use(&$sent){$sent[]=$next;return true;});
        return false;
    }
    return true;
};
dotbright_repair_submission_notify($submission_db,$one,$sender);
dotbright_repair_submission_notify($submission_db,$one,$sender);
ro_assert(count($sent)===3 && count(array_unique($sent))===3,'Concurrent/repeated notifications resent a role.');
$after=dotbright_repair_submission_find($submission_db,$token);
ro_assert($after['staff_mail']==='failed' && $after['customer_mail']==='accepted' && $after['copy_mail']==='accepted','Staff failure skipped another recipient or lost mail results.');
$result=dotbright_repair_submission_result($after);
ro_assert($result['ok'] && $result['state']==='registered' && $result['reference']==='REP-'.$one['id'],'Mail failure turned a registered order into a submission error.');
$messages=dotbright_repair_submission_messages($after);
ro_assert(strpos($messages['customer'][1],'Pedido: REP-'.$one['id'])!==false && strpos($messages['customer'][1],'TEST-CODE')===false,'Snapshot email lost reference or leaked credentials.');
echo "PASS: duplicate prevention, token recovery/privacy, payload conflict, no SMTP during registration, atomic per-recipient claims and independent notification outcomes. SQLite and fake mail only.\n";

