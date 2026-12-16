<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// In-memory database double only: never contacts a server or transmits email.
require_once __DIR__.'/../core/repair_request.php';
function check($ok, $message) { if (!$ok) throw new Exception($message); }
function numberformat($v) { return number_format($v, 2, ',', '.').' €'; }
$GLOBALS['DB_host'] = $GLOBALS['DB_user'] = $GLOBALS['DB_pass'] = $GLOBALS['DB_name'] = 'test';
$GLOBALS['settings_queries'] = $GLOBALS['settings_writes'] = array();
$GLOBALS['settings_rows'] = array();
$GLOBALS['settings_missing'] = in_array('--missing-table', $argv, true);
function db_opendb_conection($h, $u, $p) { return true; }
class DataObj {
    public $db_data;
    function db_open($link, $db, $sql) {
        $GLOBALS['settings_queries'][] = $sql;
        $this->db_data = false;
        if (preg_match('/FROM products_families WHERE ID=(\d+)/', $sql, $m)) {
            $parents = array(85 => 0, 86 => 85, 3665 => 86, 10 => 0, 11 => 10, 90 => 91, 91 => 90);
            if (isset($parents[$m[1]])) $this->db_data = array('ID' => (int)$m[1], 'ID_ORG' => $parents[$m[1]]);
        } elseif (strpos($sql, 'SHOW TABLES') === 0 && !$GLOBALS['settings_missing']) {
            $this->db_data = array('table' => 'repair_product_settings');
        } elseif (preg_match('/FROM repair_product_settings WHERE product_id=(\d+)/', $sql, $m)) {
            $this->db_data = isset($GLOBALS['settings_rows'][$m[1]]) ? $GLOBALS['settings_rows'][$m[1]] : false;
        }
        return true;
    }
    function db_close() {}
}
function Runquery($link, $db, $sql) { $GLOBALS['settings_writes'][] = $sql; return empty($GLOBALS['settings_fail']); }
function product($id, $family = 3665) {
    return array('prod_id' => $id, 'fam_id' => $family, 'prod_nome' => 'Reparação ecrã original', 'prod_ref' => 'REPTEST', 'prod_precos' => array('PVP' => 199.90, 'IVA' => 23));
}
check(dotbright_is_repair_family(85) && dotbright_is_repair_family(3665), 'Repair root/descendants not recognized.');
check(!dotbright_is_repair_family(11) && !dotbright_is_repair_family(90) && !dotbright_is_repair_family(999), 'Normal, cyclic or missing family accepted.');
if ($GLOBALS['settings_missing']) {
    check(!dotbright_repair_settings_ready(), 'Missing migration not detected.');
    check(dotbright_repair_quote(product(1))['warranty'] === '36 meses', 'Missing table must preserve original warranty.');
    check(dotbright_repair_quote(product(1))['service']['time'] === 'Sob consulta', 'Missing table must preserve original time.');
    check(!dotbright_repair_settings_save(1, 3665, array()), 'Save without migration accepted.');
    echo "PASS: missing migration safely preserves existing repair information.\n";
    exit;
}
$base = dotbright_repair_settings_validate(array('time_code' => '1h', 'part_type' => 'apple', 'part_icon' => 'tools', 'warranty_months' => '24'));
check(dotbright_repair_settings_validate($base) === $base, 'Validated values must survive saving/loading, including nullable warranty.');
$blank = dotbright_repair_settings_validate(array());
check(dotbright_repair_settings_validate($blank) === $blank, 'Nullable default warranty cannot be saved twice.');
foreach (array('1h' => '1 hora', '3h' => '3 horas', '1d' => '1 dia', '3d' => '3 dias', '1-2w' => '1 a 2 semanas', 'custom' => 'Após diagnóstico') as $code => $label) {
    $id = 100 + count($GLOBALS['settings_rows']);
    $GLOBALS['settings_rows'][$id] = array_merge($base, array('time_code' => $code, 'time_custom' => 'Após diagnóstico'));
    $q = dotbright_repair_quote(product($id));
    check($q['service']['time'] === $label && $q['service']['part'] === 'Peça oficial Apple' && $q['service']['part_icon'] === 'tools' && $q['warranty'] === '24 meses', 'Configured values not used consistently.');
    check($q['total'] === 199.90 && $q['shipping_gross'] === 0, 'Settings must not alter price or free RRE eligibility.');
}
foreach (array('apple', 'original', 'take-out', 'premium', 'compatible', 'custom') as $type) {
    $id = 200 + count($GLOBALS['settings_rows']);
    $GLOBALS['settings_rows'][$id] = array_merge($base, array('part_type' => $type, 'part_label' => 'Peça personalizada & testada', 'part_detail' => 'Descrição com acentos: ecrã.', 'warranty_months' => 0));
    $q = dotbright_repair_quote(product($id));
    check($q['service']['part'] === 'Peça personalizada & testada' && $q['warranty'] === '0 meses', 'Custom label or zero-month warranty lost.');
}
// Even if the ID has settings and its reference looks like a repair, a normal family cannot use them.
$GLOBALS['settings_rows'][300] = $base;
$before = count($GLOBALS['settings_queries']);
$q = dotbright_repair_quote(product(300, 11));
check($q['warranty'] === '36 meses' && $q['service']['time'] === 'Sob consulta', 'Settings leaked into ordinary product.');
check(count($GLOBALS['settings_queries']) === $before, 'Normal product queried repair settings table.');
check(!dotbright_repair_settings_save(300, 11, $base) && count($GLOBALS['settings_writes']) === 0, 'Normal product settings were written.');
check(dotbright_repair_settings_save(301, 3665, $base), 'Repair settings not saved.');
check(strpos($GLOBALS['settings_writes'][0], 'ON DUPLICATE KEY UPDATE') !== false && strpos($GLOBALS['settings_writes'][0], 'products SET') === false, 'Save must be isolated to settings upsert.');
$GLOBALS['settings_fail'] = true;
check(!dotbright_repair_settings_save(301, 3665, $base), 'Write failure not reported.');
foreach (array(array('time_code' => 'invalid'), array('part_icon' => '<svg>'), array('warranty_months' => -1), array('warranty_months' => 121), array('warranty_months' => '12.5'), array('part_label' => array()), array('part_label' => '<script>'), array('part_label' => str_repeat('ç', 121)), array('time_code' => 'custom'), array('part_type' => 'custom')) as $bad) {
    $thrown = false;
    try { dotbright_repair_settings_validate($bad); } catch (InvalidArgumentException $e) { $thrown = true; }
    check($thrown, 'Invalid configuration accepted.');
}
$GLOBALS['settings_rows'][400] = array_merge($base, array('part_detail' => 'Descrição curta & confirmação'));
$q = dotbright_repair_quote(product(400));
$email = dotbright_repair_email_summary(product(400), dotbright_repair_request_data(array()), $q);
check(strpos($email, '24 meses') !== false && strpos($email, '1 hora') !== false && strpos($email, 'Peça oficial Apple') !== false, 'Emails do not use configured repair details.');
check(strpos($email, 'Descrição curta &amp; confirmação') !== false, 'Email must include and escape the configured short description.');

$ID=400;$ID_Fam=3665;$C='Reparação de demonstração';$repair_settings_tab=true;
ob_start();include __DIR__.'/../admin/products/tabs/tab_reparacao.php';$bo_tab=ob_get_clean();
check(strpos($bo_tab,'name="repair_settings_present"')!==false && strpos($bo_tab,'repair_settings[warranty_months]')!==false,'Eligible repair product lost settings fields.');
check(strpos($bo_tab,'../reparacoes/prazos.php?q=400')!==false,'Article time-rule link points to a different product.');
$repair_settings_tab=false;ob_start();include __DIR__.'/../admin/products/tabs/tab_reparacao.php';$normal_tab=ob_get_clean();check($normal_tab==='','Ordinary product exposes repair fields.');
if(($argv[1]??'')==='--render'&&!empty($argv[2]))file_put_contents($argv[2],'<html lang="pt"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>body{font:14px Arial;margin:20px}.form-control{display:block;width:100%;padding:10px;box-sizing:border-box}.form-group{margin:18px 0}label{font-weight:bold}p{line-height:1.5}</style><div id="content">'.$bo_tab.'</div></html>');
echo "PASS: repair family isolation, configuration validation/save/failures, warranty fallback, time/part data and actual BO product tab. No external effects.\n";
