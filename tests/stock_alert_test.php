<?php
// Exercise the real page, notification and form code with no database or mail delivery.
error_reporting(E_ALL);
function stock_check($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
function db_opendb_conection($host, $user, $password) { return 1; }
class Dataobj {
    function db_open($link, $name, $query) {}
    function db_close() {}
    function EOF() { return empty($GLOBALS['duplicate']); }
}
function Runquery($link, $name, $query) {
    $GLOBALS['queries'][]=$query;
    return empty($GLOBALS['insert_fails']);
}
function get_produtc_info($id) { return $id === 42 ? $GLOBALS['fixture'] : null; }
function cliente_logado() { return empty($GLOBALS['logged_in']) ? false : array('cli_id'=>1); }
function getDadosCliente($id) { return array('Email'=>'customer@example.test'); }
function inserirProdutoVisita($user, $product) {}
function produto_google_rich_snippets($product) { return ''; }
function ficha_produto($product) {
    $GLOBALS['rendered_product']=$product;
    return 'DESCRIPTION';
}
function show_alerta2($message) { return $message; }
function seo($query, $id, $type) { return 'pages.php?page_id=3&prod_id='.$id; }
function send_email($recipient, $subject, $body) {
    $GLOBALS['sent'][]=array($recipient,$subject,$body);
    return empty($GLOBALS['mail_fails']);
}
function send_stock_alert_confirmation($to, $subject, $body) { return send_email($to, $subject, $body); }
function clean_var($value) { return $value; }
define('SITE_HTTP_URL','https://www.example.test/');
define('PROJETO','dotbright');
define('dumpcache',1);
$GLOBALS += array('DB_host'=>'', 'DB_user'=>'', 'DB_pass'=>'', 'DB_name'=>'test',
    'products_page_id'=>3, 'Default_notifications_email'=>'store@example.test');
$GLOBALS['fixture']=array('prod_id'=>42, 'fam_id'=>163, 'prod_nome'=>'Seminovo "Phone" <Pro> & Case',
    'prod_ref'=>'USA42', 'prd_imgm'=>'files/products/42.jpg',
    'prod_precos'=>array('STOCK'=>0, 'PODE_ENCOMENDAR'=>1));
$root=dirname(__DIR__);
$source=file_get_contents($root.'/core/produtos.php');
$start=strpos($source,'function produto()');
$end=strpos($source,'function produto_novidade(', $start);
eval(substr($source,$start,$end-$start));
$source=file_get_contents($root.'/core/logins.php');
$start=strpos($source,'function inserirProdutosNotificacao(');
$end=strpos($source,'function inserirProdutosNotificacaoImgs(', $start);
eval(substr($source,$start,$end-$start));

foreach (array(0,-1,1) as $stock) {
    $GLOBALS['fixture']['prod_precos']['STOCK']=$stock;
    $_GET=array('prod_id'=>42);
    stock_check(produto() === 'DESCRIPTION','Published used product description remains accessible');
    stock_check($GLOBALS['rendered_product']['prod_precos']['PODE_ENCOMENDAR'] === ($stock>0 ? 1 : 0), 'Sold-out used product cannot offer purchase');
}
$_GET=array('prod_id'=>99);
ob_start(); $missing=produto(); $notice=ob_get_clean();
stock_check($missing === '' && strpos($notice,'indisponível')!==false,'Missing product remains unavailable');

$GLOBALS['queries']=$GLOBALS['sent']=array();
stock_check(inserirProdutosNotificacao('customer@example.test',42) === true,'Alert recorded');
stock_check(count($GLOBALS['sent'])===2,'Store notification and customer confirmation');
stock_check($GLOBALS['sent'][1][0]==='customer@example.test','Confirmation goes to submitted email');
stock_check(strpos($GLOBALS['sent'][1][1],'Confirmação do alerta de stock - USA42')!==false,'Confirmation subject identifies product');
stock_check(strpos($GLOBALS['sent'][1][2],'Seminovo &quot;Phone&quot; &lt;Pro&gt; &amp; Case')!==false,'Confirmation body identifies product');
$confirmation=$GLOBALS['sent'][1][2];
stock_check(strpos($confirmation,'https://www.example.test/layout/dotbright/logos/logo_top_white.png')!==false,'Email uses absolute branded logo URL');
stock_check(strpos($confirmation,'https://www.example.test/files/products/42.jpg')!==false,'Email uses absolute product image URL');
stock_check(strpos($confirmation,'https://www.example.test/pages.php?page_id=3&amp;prod_id=42')!==false,'Product button targets correct detail page');
stock_check(strpos($confirmation,'role="presentation"')!==false && strpos($confirmation,'<script')===false && strpos($confirmation,'rel="stylesheet"')===false,'Email layout is self contained with no scripts/external CSS');
stock_check(strpos($GLOBALS['queries'][count($GLOBALS['queries'])-1],',0)')!==false,'New alert is pending stock notification');
list($recipient,$subject,$body)=$GLOBALS['sent'][0];
stock_check(strpos($subject,'USA42')!==false,'Reference in subject');
foreach (array('Seminovo &quot;Phone&quot; &lt;Pro&gt; &amp; Case','Referência: USA42','ID do produto: 42',
    'customer@example.test','https://www.example.test/pages.php?page_id=3&amp;prod_id=42') as $text) {
    stock_check(strpos($body,$text)!==false,'Email identification: '.$text);
}
$GLOBALS['duplicate']=true;
stock_check(inserirProdutosNotificacao('customer@example.test',42,$result) === true && count($GLOBALS['sent'])===3,'Duplicate requests resend customer confirmation only');
stock_check($result['status']==='existing' && $result['confirmation_sent'],'Duplicate status');
stock_check(strpos($GLOBALS['queries'][count($GLOBALS['queries'])-1],'SET ENVIADO=0')!==false,'Existing alert reactivated');
$GLOBALS['duplicate']=false;
foreach (array(array('bad-email',42),array('customer@example.test',-1),array('customer@example.test',99)) as $case) {
    stock_check(inserirProdutosNotificacao($case[0],$case[1])===false,'Invalid requests rejected');
}
$GLOBALS['insert_fails']=true;
stock_check(inserirProdutosNotificacao('customer@example.test',42)===false && count($GLOBALS['sent'])===3,'Database failure sends no email');
$GLOBALS['insert_fails']=false;
$GLOBALS['fixture']['prod_ref']='';
inserirProdutosNotificacao('other@example.test',42);
stock_check(strpos($GLOBALS['sent'][3][1],'ID 42')!==false,'ID fallback in subject');
$GLOBALS['fixture']['prod_ref']='USA42';

// Render both real popup branches; replace only the application bootstrap.
$popup=file_get_contents($root.'/ajax/setNotificacaoProduto.php');
$popup=str_replace("include \$path.'core_files.php';", '', $popup);
$popup=preg_replace('/<\?(?!php|=)/', '<?php ', $popup);
foreach (array(false,true) as $loggedIn) {
    $GLOBALS['logged_in']=$loggedIn;
    $_GET=array('idprod'=>42); $_POST=array();
    ob_start(); eval('?>'.$popup); $html=ob_get_clean();
    stock_check(strpos($html,'<strong>Seminovo &quot;Phone&quot; &lt;Pro&gt; &amp; Case</strong>')!==false,'Product name visible in popup');
    stock_check(strpos($html,'Referência: USA42')!==false,'Reference visible in popup');
    stock_check(strpos($html,'src="https://www.example.test/files/products/42.jpg"')!==false,'Image resolves from AJAX form');
    stock_check(substr_count($html,'name="notificacao_email"')===1 && strpos($html,'Avisar-me quando houver stock')!==false,'Email and send controls retained');
    stock_check(strpos($html,'type="hidden" name="Submeter" value="1"')!==false,'Submission marker survives disabling the button');
    stock_check(strpos($html,'onSubmit="return submitStockAlert(this);"')!==false && strpos($html,'id="stock-alert-progress"')!==false,'Progress feedback in both form variants');
}
$_POST=array('Submeter'=>'Enviar','idprod'=>42,'notificacao_email'=>'bad-email');
ob_start(); eval('?>'.$popup); $html=ob_get_clean();
stock_check(strpos($html,'Não foi possível registar')!==false && strpos($html,'<script>parent.jQuery.fancybox.close()')===false,'Failed request stays visible');
$_POST['notificacao_email']='customer@example.test';
ob_start(); eval('?>'.$popup); $html=ob_get_clean();
stock_check(strpos($html,'Pedido de alerta registado')!==false && strpos($html,'Email de confirmação enviado para')!==false,'Success message remains visible');
stock_check(strpos($html,'<script>parent.jQuery.fancybox.close()')===false,'Success does not automatically close popup');
$GLOBALS['duplicate']=true;
ob_start(); eval('?>'.$popup); $html=ob_get_clean();
stock_check(strpos($html,'Já existia um pedido')!==false,'Repeat request explained');
$GLOBALS['mail_fails']=true;
ob_start(); eval('?>'.$popup); $html=ob_get_clean();
stock_check(strpos($html,'O pedido ficou guardado, mas não foi possível enviar')!==false,'Mail queue failure explained without losing saved alert');
stock_check(strpos($html,'Email de confirmação enviado para')===false,'No false confirmation claim on mail failure');
stock_check(strpos($html,'Voltar ao formulário')!==false,'Failed confirmation can be retried');
echo "PASS: sold-out product access; mail identification and escaping; duplicate/invalid/failed requests; guest and signed-in forms.\n";
