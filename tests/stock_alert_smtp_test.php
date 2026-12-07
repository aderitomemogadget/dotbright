<?php
// Run the actual confirmation sender with a transport double; never contact SMTP.
error_reporting(E_ALL);
class PHPMailer {
    static $last;
    static $mode='success';
    public $ErrorInfo='Simulated transport rejection';
    function __construct($exceptions=true) { self::$last=$this; }
    function isSMTP() { $this->transport='smtp'; }
    function setFrom($email,$name) { $this->from=$email; }
    function addAddress($email) { $this->recipient=$email; }
    function isHTML($html) { $this->html=$html; }
    function send() {
        if (self::$mode==='exception') throw new RuntimeException('Simulated connection failure');
        return self::$mode==='success';
    }
}
function smtp_check($condition,$message) {
    if (!$condition) throw new RuntimeException($message);
}
$root=dirname(__DIR__);
$source=file_get_contents($root.'/core/email.php');
$start=strpos($source,'function send_stock_alert_confirmation(');
$end=strpos($source,'function send_email_rma(', $start);
eval(substr($source,$start,$end-$start));
$GLOBALS += array('Default_SMTP'=>'smtp.example.test', 'Default_SMTP_login'=>'test',
    'Default_SMTP_pass'=>'fixture-not-a-secret', 'Default_SMTP_Email'=>'store@example.test', 'FromName'=>'Store');
if (in_array('constants',$argv,true)) {
    define('SMTP_PORTA',465);
    define('SMTP_HOST','configured.example.test');
    define('SMTP_EMAIL','configured@example.test');
}
foreach (array(465,587,2525) as $port) {
    $GLOBALS['Default_SMTP_Porta']=$port;
    $GLOBALS['Default_SMTP_porta']=25;
    smtp_check(send_stock_alert_confirmation('customer@example.test','Confirmation','<p>Phone &amp; Case</p>')===true,'SMTP acceptance');
    $mail=PHPMailer::$last;
    $expected=defined('SMTP_PORTA') ? SMTP_PORTA : $port;
    smtp_check($mail->Port===$expected,'Configured SMTP port takes precedence');
    smtp_check($mail->SMTPSecure===($expected===465 ? 'ssl' : 'tls'),'Transport security matches port');
    smtp_check($mail->recipient==='customer@example.test' && $mail->transport==='smtp','Direct delivery to requester');
    smtp_check($mail->Timeout===15 && $mail->SMTPDebug===0,'Bounded timeout and no public SMTP debug');
    smtp_check(strpos($mail->AltBody,'Phone & Case')!==false,'Readable text alternative');
    if (defined('SMTP_HOST')) smtp_check($mail->Host===SMTP_HOST && $mail->from===SMTP_EMAIL,'Configured sender and host');
}
foreach (array('failure','exception') as $mode) {
    PHPMailer::$mode=$mode;
    smtp_check(send_stock_alert_confirmation('customer@example.test','Confirmation','Body')===false,'Failure propagates to popup');
}
smtp_check(send_stock_alert_confirmation('bad-email','Confirmation','Body')===false,'Invalid address rejected');

// Exercise the queue worker's real port/security assignments as well.
$worker=file_get_contents($root.'/core/crons/process_email_queue.php');
$start=strpos($worker,'$mail->Port=');
$end=strpos($worker,'$mail->Timeout', $start);
foreach (array(465,587) as $port) {
    $GLOBALS['Default_SMTP_Porta']=$port;
    $mail=new stdClass;
    eval(substr($worker,$start,$end-$start));
    smtp_check($mail->Port===$port && $mail->SMTPSecure===($port===465?'ssl':'tls'),'Queue worker honours configured port/security');
}
echo "PASS: direct confirmation acceptance/failures; SMTP settings and constants; queue port/security.\n";
