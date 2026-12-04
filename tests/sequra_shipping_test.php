<?php
require_once dirname(__DIR__).'/external_api/pagamentos/pgm_sequra/sequra_lib.php';
define('MP_TP_SEQURA', 31);
function check_shipping($condition, $message)
{
    if (!$condition) throw new RuntimeException($message);
}
function getNomeMetodoPagamentoByTipo_ID($id) { return $id === 7 ? MP_TP_SEQURA : 1; }
function seo($path) { return $path; }
function getLinguas($key, $lang = '') { return $key; }
function numberformat($amount, $format = 0) { return number_format($amount, 2, '.', ''); }
function getPortesGratuitos() { return 64.99; }
function showSalesPromotions_offer($proms) { return array('p_html_offers' => ''); }

// Load the real legacy functions without running the cart/session/database bootstrap.
$source = file_get_contents(dirname(__DIR__).'/core/loja.php');
foreach (array('getPortesPagamento'=>'getPortesCarrinho', 'linhas_encomenda'=>'calcularTotalEncomenda') as $name=>$next) {
    $start = strpos($source, 'function '.$name.'(');
    $end = strpos($source, 'function '.$next.'(', $start);
    eval(substr($source, $start, $end - $start));
}
$start = strpos($source, '$PortesCarrinho=getPortesPagamento(');
$end = strpos($source, 'if(!$GLOBALS[\'portes_tem_iva\']', $start);
$save = eval('return function($totalEncomenda, $PortesCarrinho, $taxas, $m_metodopagamento) {
    $taxas_incluidas_portes = 0;
    if ($GLOBALS["juntar_taxas_aos_portes"] == 1) {
        $taxas_incluidas_portes = $taxas;
        $PortesCarrinho += $taxas;
        $taxas = 0;
    }'.
    substr($source, $start, $end - $start).'return array($PortesCarrinho, $tot); };');

$GLOBALS += array('site_lang'=>'pt', 'cart_page_id'=>26, 'cart_purchage_id'=>27,
    'proms'=>array(), 'portes_por_produto'=>0, 'mostrar_portes_gratuitos_falta_msg'=>1,
    'mostrar_portes_sem_iva'=>0, 'portes_tem_iva'=>1, 'juntar_taxas_aos_portes'=>0);
$n_voucher = 0;
$voucher = $saldo_cartao = array();
$n_saldo_cartao = 0;
$cases = array(
    array(50.01,5), array(64.99,5), array(100,5), array(100.01,10),
    array(250,10), array(250.01,15), array(500,15), array(500.01,20),
    array(750,20), array(750.01,25), array(1000,25), array(1000.01,35),
    array(1500,35), array(1500.01,45), array(2000,45), array(2000.01,55),
    array(2500,55), array(2500.01,65), array(3000,65), array(1099.90,35)
);
$checks = 0;
foreach ($cases as $case) {
    list($purchase, $expected) = $case;
    $totals = array('TOTALCIVA'=>$purchase, 'TOTAL_GARANTIA'=>0, 'TOTAL_EXTRAS'=>0,
        'DESCONTOS'=>0, 'TOTALIVA'=>0, 'TOTALSIVA'=>$purchase,
        'VALOR_TOTAL_DE_ARTIGOS_COM_CUSTOS_LOGISTICOS'=>0, 'TEM_PORTES'=>1);
    check_shipping(sequra_shipping_amount($purchase) === (float) $expected, 'Band '.$purchase);
    foreach (array(0,5,9.90,80) as $ordinary) {
        foreach (array(0,7,8) as $method) {
            $_SESSION['METODO_PAGAMENTO'] = $method;
            $normal = $purchase <= 64.99 ? 0 : $ordinary;
            $wanted = $method === 7 ? $expected : $normal;
            check_shipping(getPortesPagamento($normal, $totals, $method) == $wanted, 'Method isolation');
            check_shipping(getPortesPagamento($normal, $totals) == $wanted, 'Session selection');
            foreach (array(0,1) as $netDisplay) {
                $GLOBALS['mostrar_portes_sem_iva'] = $netDisplay;
                foreach (array(0,1) as $combineFees) {
                    $GLOBALS['juntar_taxas_aos_portes'] = $combineFees;
                    $total = $shipping = null;
                    ob_start();
                    linhas_encomenda($totals, 0, array(), $ordinary, 2, $total, $shipping, $method);
                    $html = ob_get_clean();
                    check_shipping(abs($shipping - $wanted) < 0.00001, 'Rendered gross shipping');
                    check_shipping(abs($total - ($purchase + $wanted + 2)) < 0.00001, 'Rendered total');
                    if ($method === 7) check_shipping(strpos($html, 'Portes gratuitos em compras') === false, 'No ordinary shipping message');
                    list($savedShipping, $savedTotal) = $save($totals, $normal, 2, $method);
                    check_shipping(abs($savedShipping - ($wanted + ($combineFees ? 2 : 0))) < 0.00001, 'Saved shipping');
                    check_shipping(abs($savedTotal - $total) < 0.00001, 'Saved and displayed totals agree');
                    $context = array('total_without_payment_fee'=>$total-2, 'fee_base'=>$purchase,
                        'shipping'=>$shipping, 'purchase_total'=>$purchase);
                    $candidate = array('Tipo'=>MP_TP_SEQURA, 'metodo_taxa_tipo'=>0, 'Taxa'=>2);
                    check_shipping(abs(sequra_checkout_total($context, $candidate) - ($purchase+$expected+2)) < 0.00001,
                        'Candidate eligibility replaces current shipping');
                    check_shipping(sequra_checkout_eligible(sequra_checkout_total($context, $candidate), 165, 165,
                        $context['purchase_total']), 'Purchase up to 3000 remains eligible including shipping and fees');
                    $checks++;
                }
            }
        }
    }
}
foreach (array(0,50,3000.01) as $outside) check_shipping(sequra_shipping_amount($outside) === null, 'Outside bands');
check_shipping(sequra_shipping_amount(100.00000000001) === 5.0, 'Cent rounding');
check_shipping(sequra_purchase_total(array('TOTALCIVA'=>260, 'TOTAL_GARANTIA'=>5,
    'TOTAL_EXTRAS'=>5, 'DESCONTOS'=>20)) === 250.0, 'Purchase includes extras and discounts, excludes shipping');
$_SESSION['METODO_PAGAMENTO'] = 7;
check_shipping(getPortesPagamento(9.90, $totals, 0) === 9.90, 'Explicit deselection ignores stale session');
check_shipping(sequra_checkout_eligible(3065, 165, 165, 3000), '3000 purchase plus 65 shipping is allowed');
check_shipping(!sequra_checkout_eligible(3065.01, 165, 165, 3000.01), 'Purchase above 3000 is rejected');
check_shipping(!sequra_checkout_eligible(3065, 164, 165, 3000), 'Billing country restriction preserved');
check_shipping(!sequra_checkout_eligible(3065, 165, 164, 3000), 'Delivery country restriction preserved');
check_shipping(!sequra_checkout_eligible(49.99, 165, 165, 49.99), 'Minimum total preserved');
check_shipping(!sequra_checkout_eligible(INF, 165, 165, 3000), 'Invalid total rejected');
check_shipping(!sequra_checkout_eligible(3065, 165, 165, NAN), 'Invalid purchase rejected');

// Exercise the persisted-order gate used by the payment page and AJAX endpoint.
function db_opendb_conection($host, $user, $pass) { return true; }
class DataObj
{
    public $db_data = array();
    private $empty = true;
    public function db_open($link, $database, $sql)
    {
        $this->empty = strpos($sql, 'SELECT e.TotalDocComIva, e.Portes, e.Taxas,') !== 0;
        $this->db_data = $this->empty ? array() : $GLOBALS['test_saved_order'];
    }
    public function EOF() { return $this->empty; }
    public function db_close() {}
}
$GLOBALS += array('DB_host'=>'', 'DB_user'=>'', 'DB_pass'=>'', 'DB_name'=>'');
foreach (array(
    array(3065,65,0,true), array(3067,65,2,true), array(3067,67,0,true),
    array(3065.01,65,0,false), array(3000.01,0,0,false)
) as $orderCase) {
    $GLOBALS['test_saved_order'] = array('TotalDocComIva'=>$orderCase[0], 'Portes'=>$orderCase[1],
        'Taxas'=>$orderCase[2], 'enc_Pais'=>165, 'enc_Pais_ent'=>165, 'Tipo'=>MP_TP_SEQURA);
    check_shipping(sequra_order_eligible(123) === $orderCase[3], 'Persisted purchase maximum excludes shipping/fees');
}
$GLOBALS['test_saved_order']['Tipo'] = 1;
check_shipping(!sequra_order_eligible(123), 'Persisted order must use seQura');
echo "PASS: $checks checkout/save/eligibility scenarios, all bands, payment switching, VAT display and fees.\n";
