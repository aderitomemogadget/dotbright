<?php
require __DIR__.'/repair_payments.php';
$GLOBALS['site_lang']='pt';
$submission_db->exec('CREATE TABLE metodos_expedicao (ID INTEGER PRIMARY KEY,Visivel INTEGER,Tipo INTEGER,m_pais INTEGER,Ordem INTEGER)');
$submission_db->exec('CREATE TABLE metodos_expedicao_lang (ID_PAI INTEGER,Lang TEXT,Cabecalho TEXT)');
$submission_db->exec("INSERT INTO metodos_expedicao VALUES (1,1,1,165,1),(2,1,1,165,2),(7,1,1,165,3)");
$submission_db->exec("INSERT INTO metodos_expedicao_lang VALUES (1,'pt','Entregue em morada'),(2,'pt','Levantamento na loja'),(7,'pt','Agendar recolha')");
ro_assert((int)dotbright_repair_checkout_collection(165,$submission_db)['ID']===7,'RRE selected ordinary delivery or hard-coded a method ID.');
ro_throws(function()use($submission_db){dotbright_repair_checkout_collection(999,$submission_db);},'Missing collection method silently selected ordinary delivery.');
foreach(array('129.90'=>0,'65.00'=>0,'64.99'=>10,'29.90'=>10) as $price=>$shipping) {
    $product=$p;$product['prod_precos']['PVP']=(float)$price;
    // Keep the secret token only in this test variable and the simulated session.
    $testToken=bin2hex(random_bytes(32));
    $request=dotbright_repair_submission_create($submission_db,$product,dotbright_repair_quote($product),$paymentInput,$testToken);
    $requestDetails=json_decode($request['details_json'],true);
    $_SESSION['rre_checkout']=array('id'=>$request['id'],'token'=>$testToken);
    $GLOBALS['shop']=$cart=array(1=>array(1=>$request['product_id'],2=>1,4=>'shipping-cart',5=>$request['product_id']));
    $parts=dotbright_repair_checkout_shipping($submission_db,$cart);
    ro_assert(abs($parts['gross']-$shipping)<0.00001 && abs($parts['net']+$parts['vat']-$parts['gross'])<0.00001,'RRE shipping or VAT disagrees with the saved request.');
    ro_assert(abs((float)$price+$parts['gross']-$requestDetails['quote']['total'])<0.00001,'Checkout total differs from the RRE estimate.');
    $defaults=dotbright_repair_checkout_prefill($request,array());
    ro_assert($defaults['m_email']===$request['customer_email'] && $defaults['m_morada']===$requestDetails['customer']['r_recolha'],'Guest checkout did not receive saved contact/address.');
    ro_assert(!isset($defaults['r_unlock']) && !isset($defaults['m_padrao']) && !isset($defaults['m_criarconta']),'Access secrets or account consent copied into checkout.');
    ro_assert(dotbright_repair_checkout_prefill($request,array('m_nome'=>'Editado'))['m_nome']==='Editado','Explicit customer edit overwritten.');
    $_SESSION['rre_checkout']['completed_order_id']=100;
    ro_assert(dotbright_repair_checkout_shipping($submission_db,$cart)===null,'RRE shipping leaked into a completed checkout.');
}
unset($_SESSION['rre_checkout']);
ro_assert(dotbright_repair_checkout_shipping()===null,'Normal checkout received RRE shipping.');
$source=file_get_contents(__DIR__.'/../core/loja.php');
function db_real_escape_string($value){return addslashes((string)$value);}
function getLinguas($key,$lang=''){return $key;}
$start=strpos($source,'function shopShowFormNovoEndereco(');$end=strpos($source,'function numberformat(',$start);
class ShippingAddressDataObj {
    function db_open(...$args) {}
    function EOF(){return true;}
    function db_close() {}
}
eval(str_ireplace('new Dataobj','new ShippingAddressDataObj',substr($source,$start,$end-$start)));
$_SESSION['rre_checkout']=array('id'=>$request['id'],'token'=>$testToken);
$_POST=$defaults;$_POST['m_nome']='Cliente " onfocus="alert(1)';$_POST['m_morada']='<script>alert(1)</script>';
ob_start();shopShowFormNovoEndereco('#test',1);$addressHtml=ob_get_clean();
ro_assert(strpos($addressHtml,'<script>alert(1)</script>')===false && strpos($addressHtml,'&lt;script&gt;')!==false && strpos($addressHtml,'value="Cliente " onfocus=')===false,'Prefilled address introduced an HTML injection.');
unset($_SESSION['rre_checkout']);
$emailSource=file_get_contents(__DIR__.'/../core/repair_request.php');$emailSource=substr($emailSource,strpos($emailSource,'function dotbright_repair_email_summary('));
$emailSource=str_replace(array('function dotbright_repair_email_summary(','numberformat('),array('function shipping_test_email_summary(','shipping_test_numberformat('),$emailSource);
function shipping_test_numberformat($value){return '&euro; '.number_format($value,2,',','.');}
eval($emailSource);
$body=shipping_test_email_summary($product,$requestDetails['customer'],$requestDetails['quote'],'now');
ro_assert(strpos($body,'&amp;euro;')===false && strpos($body,'&euro;')===false && strpos($body,'€')!==false,'Email escaped the euro entity twice.');
echo "PASS: 129.90/65/64.99/29.90 shipping, saved net/VAT, normal-cart isolation, existing collection method, address prefill/escaping and email euro formatting. Offline only.\n";
