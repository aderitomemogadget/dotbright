<?php
require_once __DIR__.'/repair_submission.php';
function dotbright_repair_checkout_url()
{
    $page=(int)($GLOBALS['cart_purchage_id'] ?? 6);
    return ($GLOBALS['site_http_url'] ?? '../').'pages.php?page_id='.($page>0?$page:6);
}
function dotbright_repair_checkout_shipping(PDO $db=null,$cart=null)
{
    if (empty($_SESSION['rre_checkout']) || !empty($_SESSION['rre_checkout']['completed_order_id'])) return null;
    static $cache=array();
    $context=$_SESSION['rre_checkout'];$cart=$cart ?? ($GLOBALS['shop'] ?? $_SESSION['ss_shop'] ?? array());
    $key=hash('sha256',json_encode(array($context,$cart)));
    if (!$db && array_key_exists($key,$cache)) return $cache[$key];
    $cacheResult=$db===null;$db=$db ?: dotbright_repair_orders_db();
    $row=dotbright_repair_checkout_row($db,$context['token'] ?? '');
    if ((int)$context['id']!==(int)$row['id'] || !dotbright_repair_checkout_cart($cart,$row)) return null;
    $details=json_decode($row['details_json'],true,512,JSON_THROW_ON_ERROR);$quote=$details['quote'];
    $gross=(int)round($quote['shipping_gross']*100);$net=(int)round($quote['shipping_net']*100);
    if ($gross<0 || $net<0 || $net>$gross) throw new RuntimeException('Não foi possível validar os portes do pedido RRE.');
    $rate=$quote['shipping_rate'] ?? ($net>0?round(($gross-$net)/$net*100):($GLOBALS['iva_default'] ?? 23));
    $parts=array('gross'=>$gross/100,'net'=>$net/100,'vat'=>($gross-$net)/100,'rate'=>(float)$rate,'id'=>(int)$row['id']);
    if ($cacheResult) $cache[$key]=$parts;
    return $parts;
}
function dotbright_repair_checkout_prefill($row,$post,$country=165)
{
    $country=(int)$country>0?(int)$country:165;
    $details=json_decode($row['details_json'],true,512,JSON_THROW_ON_ERROR);$c=$details['customer'];
    $defaults=array('m_nome'=>$c['r_nome2'] ?: $c['r_nome'],'m_apelido'=>'','m_email'=>$c['r_email'],'m_telefone'=>$c['r_tel'],'m_contribuinte'=>$c['r_nif2'] ?? '',
        'm_morada'=>$c['r_recolha'],'m_cidade'=>$c['r_cidade'],'m_codigo_postal'=>$c['r_cp'],'m_pais'=>(string)$country,
        'm2_nome'=>$c['r_nome'],'m2_apelido'=>'','m2_telefone'=>$c['r_tel'],'m2_morada'=>$c['r_entrega'],'m2_cidade'=>$c['r_entrega_cidade'] ?? $c['r_cidade'],'m2_codigo_postal'=>$c['r_entrega_cp'] ?? $c['r_cp'],'m2_pais'=>(string)$country);
    if (($c['r_entrega_tipo'] ?? 'same')==='different') $defaults['m_dadosdiferentes']='1';
    foreach($defaults as $key=>$value) if (!array_key_exists($key,$post)) $post[$key]=$value;
    return $post;
}
function dotbright_repair_checkout_collection($country=165,PDO $db=null)
{
    $country=(int)$country>0?(int)$country:165;
    $db=$db ?: dotbright_repair_orders_db();
    $q=$db->prepare('SELECT e.ID,l.Cabecalho FROM metodos_expedicao e INNER JOIN metodos_expedicao_lang l ON l.ID_PAI=e.ID WHERE e.Visivel=1 AND e.Tipo=1 AND e.m_pais=? AND l.Lang=? ORDER BY e.Ordem,e.ID');
    $q->execute(array((int)$country,$GLOBALS['site_lang'] ?? 'pt'));
    $matches=array();$exact=array();
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $method) if(preg_match('/\brecolha\b/ui',$method['Cabecalho'])) {
        $matches[$method['ID']]=$method;
        if (strtolower(trim($method['Cabecalho']))==='agendar recolha') $exact[$method['ID']]=$method;
    }
    if (count($exact)===1) return reset($exact);
    if (count($matches)===1) return reset($matches);
    throw new RuntimeException('A equipa precisa de confirmar o método de recolha RRE no checkout. O pedido continua registado.');
}
function dotbright_repair_checkout_service($productId,PDO $db=null)
{
    if (empty($_SESSION['rre_checkout']) || !empty($_SESSION['rre_checkout']['completed_order_id'])) return false;
    static $cache=array();
    $context=$_SESSION['rre_checkout'];$key=(int)$productId.':'.hash('sha256',(string)($context['token'] ?? ''));
    if (!$db && array_key_exists($key,$cache)) return $cache[$key];
    $cacheResult=$db===null;
    try {
        $db=$db ?: dotbright_repair_orders_db();
        $row=dotbright_repair_checkout_row($db,$context['token'] ?? '');
        $ok=(int)$context['id']===(int)$row['id'] && (int)$row['product_id']===(int)$productId;
        $q=$db->prepare('SELECT ID_ORG FROM products WHERE ID=? AND Aproved=1');$q->execute(array((int)$productId));$family=$q->fetchColumn();
        $ok=$ok && $family!==false && dotbright_is_repair_family($family);
    } catch(Throwable $e){$ok=false;}
    if ($cacheResult) $cache[$key]=$ok;
    return $ok;
}
function dotbright_repair_checkout_cart($shop,$row)
{
    $lines=array_values(array_filter(is_array($shop)?$shop:array(),function($line){return is_array($line) && (int)($line[2] ?? 0)>0;}));
    if (!$lines) return false;
    if (count($lines)!==1 || (int)$lines[0][1]!== (int)$row['product_id'] || !is_numeric($lines[0][2]) || (float)$lines[0][2]!==1.0 || !empty($lines[0][6]) || !empty($lines[0][7]) || !empty($lines[0][8]) || !empty($lines[0][10])) throw new InvalidArgumentException('Conclua ou retire os outros artigos do carrinho antes de pagar esta reparação. O carrinho não foi alterado.');
    return true;
}
function dotbright_repair_checkout_row(PDO $db,$token)
{
    $row=dotbright_repair_submission_find($db,$token);
    if (!$row || in_array($row['status'],array('cancelled','closed'),true)) throw new InvalidArgumentException('Pedido indisponível para pagamento.');
    $details=json_decode($row['details_json'],true);
    if (($details['payment_choice'] ?? 'later')!=='now') throw new InvalidArgumentException('Este pedido foi registado para pagamento após a reparação.');
    if (!dotbright_repair_payment_ready($db)) throw new RuntimeException('O pagamento desta reparação está temporariamente indisponível. O pedido continua registado.');
    return $row;
}
function dotbright_repair_checkout_error($message)
{
    echo '<div role="alert" class="alert alert-warning">'.htmlspecialchars($message,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</div>';
    if (!empty($_SESSION['rre_checkout']['token'])) {
        echo '<form method="post" action="'.htmlspecialchars(($GLOBALS['site_http_url'] ?? '').'ajax/repair_checkout.php',ENT_QUOTES,'UTF-8').'"><input type="hidden" name="action" value="detach"><input type="hidden" name="token" value="'.htmlspecialchars($_SESSION['rre_checkout']['token'],ENT_QUOTES,'UTF-8').'"><button type="submit">Voltar ao carrinho habitual</button></form>';
    }
}
function dotbright_repair_checkout_guard($shop,$finalizing=false,$email='')
{
    if (empty($_SESSION['rre_checkout'])) return null;
    if (!empty($_SESSION['rre_checkout']['completed_order_id'])) {
        if (($_SERVER['REQUEST_METHOD'] ?? '')==='POST' && (string)($_POST['finalizar'] ?? '')==='1') throw new InvalidArgumentException('A encomenda deste pedido já foi criada. Não repita o pagamento.');
        unset($_SESSION['rre_checkout']);return null;
    }
    $context=$_SESSION['rre_checkout'];$db=dotbright_repair_orders_db();
    $row=dotbright_repair_checkout_row($db,$context['token'] ?? '');
    if ((int)$context['id']!==(int)$row['id'] || !dotbright_repair_checkout_cart($shop,$row)) throw new InvalidArgumentException('Mantenha apenas a reparação, com quantidade 1, neste carrinho.');
    if ($email!=='' && strcasecmp(trim($email),trim($row['customer_email']))!==0) throw new InvalidArgumentException('Utilize no checkout o mesmo email indicado no pedido de reparação.');
    if ($finalizing && $db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql') {
        $name='rre-checkout-'.substr(hash('sha256',($GLOBALS['DB_name'] ?? '').$row['id']),0,44);
        $q=$db->prepare('SELECT GET_LOCK(?,5)');$q->execute(array($name));
        if ((int)$q->fetchColumn()!==1) throw new RuntimeException('O pagamento deste pedido já está a ser preparado. Aguarde antes de repetir.');
        // Keep this connection alive until request shutdown, including provider redirects.
        $GLOBALS['rre_checkout_lock_db']=$db;
        register_shutdown_function(function()use($db,$name){try{$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute(array($name));}catch(Throwable $e){}});
    }
    $billing=dotbright_repair_payment_summary($db,$row);
    if ($billing['order_id']) throw new InvalidArgumentException('O pedido REP-'.$row['id'].' já tem a encomenda #'.$billing['order_id'].' associada. Consulte o pagamento dessa encomenda; não crie outra.');
    return $row;
}
function dotbright_repair_checkout_link($orderId,PDO $db=null)
{
    if (empty($_SESSION['rre_checkout'])) return;
    $dispatch=$db===null;
    $db=$db ?: dotbright_repair_orders_db();$row=dotbright_repair_checkout_row($db,$_SESSION['rre_checkout']['token']);
    dotbright_repair_payment_change($db,$row['id'],$row['version'],'link_order',array('money_order_id'=>(string)$orderId,'money_reason'=>'Encomenda criada através do checkout existente para o pedido REP-'.$row['id']),0,true);
    $_SESSION['rre_checkout']['completed_order_id']=(int)$orderId;
    // This verified cart contains only the repair. Preserve a completion marker
    // for a repeated finalization POST, and do not leave a payable copy in the cart.
    $_SESSION['ss_shop']=array();$_SESSION['ss_n_enc']=0;
    if ($dispatch) register_shutdown_function(function()use($db,$row){
        // Release the checkout response before SMTP; dispatch claims are idempotent.
        if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
        ignore_user_abort(true);
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        try {dotbright_repair_submission_notify($db,$row);} catch(Throwable $e){error_log('RRE checkout notification failed: order='.(int)$row['id']);}
    });
}
