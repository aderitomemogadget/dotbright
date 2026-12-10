<?php
// HTTP fixture: real multipart uploads and filesystem, simulated database only.
if (PHP_SAPI !== 'cli-server' || !in_array($_SERVER['REMOTE_ADDR'] ?? '', array('127.0.0.1', '::1'), true) || !getenv('CATALOG_UPLOAD_STATE')) {
    http_response_code(404); exit;
}
require dirname(__DIR__).'/core/catalog_header.php';
$GLOBALS['DB_host']='fixture'; $GLOBALS['DB_user']='fixture'; $GLOBALS['DB_pass']=''; $GLOBALS['DB_name']='fixture';
function db_opendb_conection($host,$user,$password) { return true; }
function str2SQLstr($value) { return "'".addslashes($value)."'"; }
function fixture_state() {
    return is_file(getenv('CATALOG_UPLOAD_STATE')) ? json_decode(file_get_contents(getenv('CATALOG_UPLOAD_STATE')), true) : array('catalogo_banner'=>'');
}
class DataObj {
    public $db_data;
    function db_open($db,$name,$sql) { $this->db_data=fixture_state(); return true; }
    function EOF() { return false; }
    function db_close() {}
}
function Runquery($db,$name,$sql) {
    if (!empty($_GET['fail'])) return false;
    if (!preg_match("/catalogo_banner='([^']*)'/", $sql, $match)) return false;
    file_put_contents(getenv('CATALOG_UPLOAD_STATE'), json_encode(array('catalogo_banner'=>$match[1])));
    return true;
}
header('Content-Type: application/json');
try {
    $ok=dotbright_save_catalog_header(999999999,'pt',$_POST,$_FILES);
    echo json_encode(array('ok'=>$ok,'state'=>fixture_state()));
} catch (InvalidArgumentException $error) {
    http_response_code(400);
    echo json_encode(array('ok'=>false,'error'=>$error->getMessage()));
}
