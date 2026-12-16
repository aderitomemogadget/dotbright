<?php
// Loads classes and builds MIME only. No send(), SMTP connection or site config.
$library=$argv[1] ?? 'external_api/PHPMailer-master/src/PHPMailer.php';
require_once __DIR__.'/../'.$library;
$class=class_exists('PHPMailer\\PHPMailer\\PHPMailer',false)?'PHPMailer\\PHPMailer\\PHPMailer':'PHPMailer';
foreach(array('smtp.example.test','mail.dotbright.pt','localhost','127.0.0.1','[::1]') as $host) {
    if (!$class::isValidHost($host)) throw new RuntimeException('Valid hostname rejected: '.$host);
}
foreach(array('','999.999.999.999','bad host',"smtp.example.test\r\nOTHER") as $host) {
    if ($class::isValidHost($host)) throw new RuntimeException('Invalid hostname accepted.');
}
$mail=new $class(true);$mail->CharSet='UTF-8';$mail->isSMTP();
$mail->setFrom('sender@example.test','DotBright');$mail->addAddress('recipient@example.test');
$mail->Subject='Teste offline — reparação';$mail->Body='Conteúdo de teste, sem envio.';
if (!$mail->preSend()) throw new RuntimeException('Offline MIME preparation failed.');
echo 'PASS: '.$library.' — hostname validation and MIME preparation on PHP '.PHP_VERSION.'. No SMTP connection or email sent.'.PHP_EOL;
