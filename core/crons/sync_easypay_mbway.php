<?php
// Default: read-only provider/DB comparison. --apply enables reconciliation.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
if (realpath($root) !== '/home/www/dotbright.pt/public_html') {
    fwrite(STDERR, "Instalação de produção obrigatória.\n"); exit(1);
}
$apply = in_array('--apply', $argv, true);
$orderId = 0;
foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--order=([1-9][0-9]*)$/', $argument, $match)) $orderId = (int)$match[1];
    elseif (!in_array($argument, array('--apply','--dry-run'), true)) {
        fwrite(STDERR, "Argumento desconhecido.\n"); exit(1);
    }
}
if (in_array('--dry-run', $argv, true)) $apply = false;
$_SERVER['HTTPS']='on'; $_SERVER['HTTP_HOST']='www.dotbright.pt';
$_SERVER['SERVER_NAME']='www.dotbright.pt'; $_SERVER['SCRIPT_NAME']='/index.php';
$_SERVER['SCRIPT_FILENAME']=$root.'/index.php'; $_SERVER['REQUEST_URI']='/';
$_SERVER['REQUEST_METHOD']='GET';
$path=$root.'/core/'; chdir($root);
ob_start(); require $path.'core_files.php'; ob_end_clean();
require_once $path.'easypay_mbway_sync.php';
try {
    $db=dotbright_mbw_db();
    $failed=false;
    foreach (dotbright_mbw_rows($db,$orderId) as $row) {
        try {
            $result=dotbright_mbw_sync($db,(int)$row['ID_Encomenda'],$apply);
        } catch (Throwable $e) {
            $result=array('order'=>(int)$row['ID_Encomenda'],'result'=>'error','reason'=>get_class($e));
        }
        if ($result['result']==='error') $failed=true;
        echo gmdate('c').' '.($apply?'apply':'dry-run').' '.json_encode($result).PHP_EOL;
    }
    exit($failed?1:0);
} catch (Throwable $e) {
    fwrite(STDERR,'Easypay MB WAY: '.get_class($e).PHP_EOL); exit(1);
}
