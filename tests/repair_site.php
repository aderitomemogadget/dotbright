<?php
// Actual product renderer, isolated catalogue fixture. No configuration, network or database.
error_reporting(E_ALL & ~E_WARNING & ~E_DEPRECATED);
require_once __DIR__.'/../core/repair_request.php';
function db_opendb_conection(...$args){return true;}
class DataObj {
 public $db_data=false;
 function db_open($link,$db,$sql){$this->db_data=false;if(strpos($sql,'brands_lang')!==false)$this->db_data=array('ID_PAI'=>1,'Nome'=>'Apple');elseif(preg_match('/FROM products_families WHERE ID=(\d+)/',$sql,$m))$this->db_data=array('ID'=>(int)$m[1],'ID_ORG'=>(int)$m[1]===85?0:85);return true;}
 function EOF(){return !$this->db_data;} function db_close(){}
}
function cliente_logado(){return false;}
function limpa_special($v){return $v;}
function geraCatalogoRecursivo($id){return array(85,$id);}
function get_family_info($id){return array('reparacoes'=>1,'fam_nome'=>'iPhone 17 Pro Max');}
function seo($url,...$args){return 'product';}
function numberformat($v,$side=0){return number_format($v,2,',','.').' €';}
function db_memory_storage_for_product($id){return null;}
function getLinguas($v,...$args){return $v;}
function isProductInWishList(...$args){return false;}
foreach(array('DB_host','DB_user','DB_pass','DB_name') as $key)$GLOBALS[$key]='fixture';
$GLOBALS['site_lang']='pt';$GLOBALS['site_http_url']='https://repair.example.test/';$GLOBALS['site_shell_url']=dirname(__DIR__).'/';$GLOBALS['products_page_id']=3;
define('PROJETO','dotbright');$_SESSION=array('CLIENTE_ID_TEMP'=>'');$_GET=array();
$source=file_get_contents(__DIR__.'/../layout/dotbright/code/produto.php');$start=strpos($source,'function ficha_p1_final(');$end=strpos($source,'function mostra_fotos_familia(',$start);
$body=substr($source,$start,$end-$start);$body=str_replace('__DIR__',var_export(dirname(__DIR__).'/layout/dotbright/code',true),$body);eval($body);
$p=array('prod_id'=>115852,'fam_id'=>100,'prod_nome'=>'Reparação Ecrã (Display+Touch) iPhone 17 Pro Max','prod_ref'=>'REPTEST','Ref_Ean'=>'','prod_descricao'=>'Descrição da reparação de demonstração.','prod_texto'=>'Detalhes da reparação.','store_icons'=>'','prod_marca'=>1,'prod_precos'=>array('PVP'=>129.90,'IVA'=>23,'PODE_ENCOMENDAR'=>1,'PROMOCAO'=>0,'TEM_IVA'=>1),'prd_imgs'=>array('img_cart'=>array(),'img_med'=>array(),'img_prod'=>array()));
$html=ficha_p1_final($p);
foreach(array('reparacao-info','form_repara','r_form_version','repair-access-code','repair-delivery-fields','resumo_avaria','r_payment_choice') as $id)if(strpos($html,$id)===false)throw new RuntimeException('Missing actual form markup: '.$id);
if(!empty($argv[1]))file_put_contents($argv[1],'<!doctype html><html lang="pt"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{font:14px Arial;margin:0;padding:16px;box-sizing:border-box}*{box-sizing:border-box}.product{max-width:1280px;margin:auto}.db-rre-suggestions{display:none}.form-control{display:block;width:100%;padding:10px}svg{max-width:100%}</style><main class="db-rre-page">'.$html.'</main></html>');
echo "PASS: actual production product renderer contains four-stage form and conditional controls; catalogue fixture only.\n";
