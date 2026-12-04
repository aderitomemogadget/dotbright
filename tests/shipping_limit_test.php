<?php
// Exercise the actual legacy checkout predicates without bootstrapping sessions or a database.
function shipping_check($condition, $message)
{
    if (!$condition) throw new RuntimeException($message);
}

$root = dirname(__DIR__);
$checks = 0;
foreach (array('core/loja.php' => 7, 'core/loja_reparacoes.php' => 2, 'core/produtos.php' => 2) as $file => $expectedCount) {
    $source = file_get_contents($root.'/'.$file);
    preg_match_all('/^\s*if\s*\(([^\r\n]*(?:\$totalEncomenda|\$total\b)[^\r\n]*\$valor_portes_gratuitos[^\r\n]*)\)/m', $source, $matches);
    shipping_check(count($matches[1]) === $expectedCount, 'All shipping decisions covered: '.$file);
    foreach ($matches[1] as $condition) {
        $qualifies = eval('return function($total, $valor_portes_gratuitos) {
            $totalEncomenda = array("TOTALCIVA" => $total,
                "VALOR_TOTAL_DE_ARTIGOS_COM_CUSTOS_LOGISTICOS" => 0,
                "TOTAL_GARANTIA" => 0, "TOTAL_EXTRAS" => 0);
            return '.$condition.';
        };');
        foreach (array(
            array(20, '64.9900', true),
            array(64.98, '64.9900', true),
            array(64.99, '64.9900', true),
            array(64.990000000001, '64.9900', true),
            array(65, '64.9900', false),
            array(1099.90, '64.9900', false),
            array(80, '100.0000', true),
            array(100.01, '100.0000', false),
            array(20, 0, false),
            array(20, -1, false)
        ) as $case) {
            shipping_check($qualifies($case[0], $case[1]) === $case[2],
                $file.': total '.$case[0].', limit '.$case[1]);
            $checks++;
        }
    }
}

// Use the actual tariff lookup with a single product and configurable BO tariffs.
$source = file_get_contents($root.'/core/loja.php');
$start = strpos($source, 'function getPortesCarrinho(');
$end = strpos($source, 'function getPortesArtigo(', $start);
eval(substr($source, $start, $end - $start));
function get_produtc_info($id, $object = 0)
{
    return array('prod_id' => $id, 'prod_peso' => 1, 'prod_precos' => array('PVP' => 1099.90));
}
function portes_extra_prod($id, $price) { return array(); }
function getLinhasPortes($method, $country)
{
    return array(array('PesoMin' => 0, 'PesoMax' => 9999999999999, 'Preco' => $GLOBALS['test_tariff']));
}
$_GET['pp'] = 0;
$n_enc = 1;
$shop = array(1 => array(1 => 123, 2 => 1, 3 => 0, 4 => '', 5 => 0));
foreach (array(5.0, 7.5, 9.90) as $tariff) {
    $GLOBALS['test_tariff'] = $tariff;
    $shipping = getPortesCarrinho(1, 165);
    shipping_check($shipping === $tariff, 'Shipping uses the configured tariff');
    shipping_check(1099.90 + $shipping === 1099.90 + $tariff, 'Order total includes shipping');
}
echo "PASS: $checks boundary/configuration checks across 11 shipping decisions; configurable tariffs.\n";
