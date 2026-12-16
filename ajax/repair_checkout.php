<?php
$rreCheckoutInput=array_intersect_key($_POST,array_flip(array('token','action')));
$_GET=$_POST=$_REQUEST=$_FILES=array();
$_COOKIE=array_intersect_key($_COOKIE,array_flip(array(session_name())));
$path=__DIR__.'/../core/';require $path.'core_files.php';
require_once $path.'repair_checkout.php';
header('Cache-Control: no-store, private');header('Referrer-Policy: no-referrer');
try {
    if ($_SERVER['REQUEST_METHOD']!=='POST') throw new InvalidArgumentException('Abra o pagamento a partir da confirmação do pedido.');
    $token=$rreCheckoutInput['token'] ?? '';
    dotbright_repair_submission_token($token);
    if (($rreCheckoutInput['action'] ?? '')==='detach') {
        if (empty($_SESSION['rre_checkout']['token']) || !hash_equals($_SESSION['rre_checkout']['token'],$token)) throw new InvalidArgumentException('Sessão do carrinho inválida.');
        unset($_SESSION['rre_checkout']);
        header('Location: '.dotbright_repair_checkout_url(),true,303);exit;
    }
    $db=dotbright_repair_orders_db();$row=dotbright_repair_checkout_row($db,$token);
    if (!empty($_SESSION['rre_checkout']['completed_order_id']) && (int)$_SESSION['rre_checkout']['id']!==(int)$row['id']) unset($_SESSION['rre_checkout']);
    if (!empty($_SESSION['rre_checkout']) && (int)$_SESSION['rre_checkout']['id']!==(int)$row['id']) throw new InvalidArgumentException('Existe outro pedido de reparação no checkout. Conclua esse pagamento primeiro.');
    $hasItem=dotbright_repair_checkout_cart($GLOBALS['shop'] ?? $_SESSION['ss_shop'] ?? array(),$row);
    $billing=dotbright_repair_payment_summary($db,$row);
    if ($billing['order_id']) throw new InvalidArgumentException('Este pedido já tem uma encomenda associada. Consulte-a no backoffice ou na área de cliente.');
    $_SESSION['rre_checkout']=array('id'=>(int)$row['id'],'token'=>$token);
    $url=dotbright_repair_checkout_url();
    if (!$hasItem) $url.='&prod_add='.(int)$row['product_id'].'&prod_add_obj='.(int)$row['product_id'].'&prod_add_qtd=1';
    header('Location: '.$url,true,303);exit;
} catch(Throwable $e) {
    http_response_code(409);
    $message=($e instanceof InvalidArgumentException || $e instanceof RuntimeException) && !($e instanceof PDOException)?$e->getMessage():'Não foi possível abrir o pagamento. O pedido continua registado.';
    echo '<!doctype html><meta charset="utf-8"><title>Pagamento da reparação</title><p>'.htmlspecialchars($message,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p><p><a href="'.htmlspecialchars(dotbright_repair_checkout_url(),ENT_QUOTES,'UTF-8').'">Abrir carrinho</a></p>';
}
