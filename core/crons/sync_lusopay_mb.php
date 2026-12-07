<?php
// CLI only. Default is read-only. --apply reconciles confirmed Lusopay Multibanco movements.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$lusopayMbRoot = dirname(__DIR__,2);
if (realpath($lusopayMbRoot) !== '/home/www/dotbright.pt/public_html') {
    fwrite(STDERR,"Instalação de produção obrigatória.\n"); exit(1);
}
$lusopayMbArguments=$argv;
$_SERVER['HTTPS']='on'; $_SERVER['HTTP_HOST']='www.dotbright.pt';
$_SERVER['SERVER_NAME']='www.dotbright.pt'; $_SERVER['SCRIPT_NAME']='/index.php';
$_SERVER['SCRIPT_FILENAME']=$lusopayMbRoot.'/index.php'; $_SERVER['REQUEST_URI']='/'; $_SERVER['REQUEST_METHOD']='GET';
$path=$lusopayMbRoot.'/core/'; chdir($lusopayMbRoot);
ob_start(); require $path.'core_files.php'; ob_end_clean();
require_once $lusopayMbRoot.'/core/lusopay_mb_sync.php';

// Keep job options out of the legacy bootstrap's shared global variable scope.
function dotbright_lusopay_mb_run($arguments)
{
$apply=in_array('--apply',$arguments,true); $orderId=0; $days=7;
foreach (array_slice($arguments,1) as $argument) {
    if (preg_match('/^--order=([1-9][0-9]*)$/',$argument,$match)) $orderId=(int)$match[1];
    elseif (preg_match('/^--days=([1-9][0-9]?)$/',$argument,$match) && (int)$match[1]<=31) $days=(int)$match[1];
    elseif (!in_array($argument,array('--apply','--dry-run'),true)) {
        fwrite(STDERR,"Argumento desconhecido.\n"); return 1;
    }
}
if (in_array('--dry-run',$arguments,true)) $apply=false;
$runtime='/home/www/dotbright.pt/private/lusopay-sync-runtime';
try {
    $db=dotbright_lusopay_mb_db(); $failed=false;
    $profiles=$db->query('SELECT ID,Tipo,Sandbox,chavebo,entidade,subentidade FROM metodos_pagamento WHERE Tipo=9 AND Sandbox=0')->fetchAll();
    foreach ($profiles as $profile) {
        try {
            $response=dotbright_lusopay_mb_fetch($profile,$days);
            if ($apply) {
                $file=$runtime.'/last-response-'.(int)$profile['ID'].'.xml';
                $tmp=tempnam($runtime,'response-');
                if ($tmp===false || file_put_contents($tmp,$response['raw'])===false) throw new RuntimeException('audit_write_failed');
                chmod($tmp,0600);
                if (!rename($tmp,$file)) throw new RuntimeException('audit_write_failed');
            }
            $counts=array('provider'=>(int)$profile['ID'],'lookback_days'=>$days,'movements'=>count($response['movements']),'updated'=>0,'confirmed'=>0,'skipped'=>0,'errors'=>0);
            foreach ($response['movements'] as $movement) {
                if ($orderId && $movement['description']!==(string)$orderId) continue;
                try { $result=dotbright_lusopay_mb_sync($db,$profile,$movement,$apply); }
                catch (Throwable $e) { $result=array('result'=>'error','reason'=>get_class($e)); }
                $kind=$result['result'];
                if ($kind==='error' || isset($result['followup_error'])) { $failed=true; $counts['errors']++; }
                elseif (isset($counts[$kind])) $counts[$kind]++;
                else $counts['skipped']++;
                echo gmdate('c').' '.($apply?'apply':'dry-run').' '.json_encode($result).PHP_EOL;
            }
            echo gmdate('c').' summary '.json_encode($counts).PHP_EOL;
        } catch (Throwable $e) {
            $failed=true;
            // Only our own normalised errors are printed, never SOAP/credentials or customer details.
            $reason=$e instanceof RuntimeException && preg_match('/\A[a-z0-9_]+\z/',$e->getMessage()) ? $e->getMessage() : get_class($e);
            echo gmdate('c').' error '.json_encode(array('provider'=>(int)$profile['ID'],'reason'=>$reason)).PHP_EOL;
        }
    }
    return $failed?1:0;
} catch (Throwable $e) {
    fwrite(STDERR,'Lusopay Multibanco: '.get_class($e).PHP_EOL); return 1;
}
}
exit(dotbright_lusopay_mb_run($lusopayMbArguments));
