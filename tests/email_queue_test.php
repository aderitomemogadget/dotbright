<?php
// Check the real enqueue block without a database, SMTP, or a worker process.
function db_opendb_conection($host,$user,$password) { return 1; }
function Runquery($link,$db,$query) {
    $GLOBALS['query']=$query;
    return !$GLOBALS['queue_fails'];
}
function queue_check($condition,$message) {
    if (!$condition) throw new RuntimeException($message);
}
$DB_host=$DB_user=$DB_pass=$DB_name=$admin_id='';
$source=file_get_contents(dirname(__DIR__).'/core/email.php');
$start=strpos($source,'function send_phpmailer_v2(');
$end=strpos($source, '$path = dirname(', $start);
eval(substr($source,$start,$end-$start).'return true; }');
$to="o'connor@example.test";
$subject="Confirmação - Auricular d'Água";
$body='<p>Referência: A"B &amp; C</p>'."\nOlá d'Água";
$GLOBALS['queue_fails']=false;
queue_check(send_phpmailer_v2($to,$subject,$body,'',1)===true,'Enqueue success');
preg_match_all("/X'([0-9a-f]*)'/",$GLOBALS['query'],$values);
queue_check(count($values[1])===3,'Three safely encoded queue fields');
queue_check(array_map('hex2bin',$values[1])===array($to,$subject,$body),'Quoted UTF-8 content preserved exactly');
$GLOBALS['queue_fails']=true;
queue_check(send_phpmailer_v2($to,$subject,$body,'',1)===false,'Failed enqueue is reported');
echo "PASS: email queue preserves quotes/UTF-8 and propagates insert failures.\n";
