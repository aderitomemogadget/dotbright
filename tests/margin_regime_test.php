<?php
// Run the actual legacy calculation and persistence blocks without a database.
error_reporting(E_ALL & ~E_NOTICE & ~E_STRICT);
function margin_check($condition, $message)
{
    if (!$condition) throw new RuntimeException($message);
}
function margin_close($actual, $expected, $message)
{
    margin_check(abs($actual - $expected) < 0.00001, $message);
}
$root = dirname(__DIR__);
$products = file_get_contents($root.'/core/produtos.php');
$shopSource = file_get_contents($root.'/core/loja.php');
$start = strpos($products, 'function dotbright_margin_regime_sql(');
$end = strpos($products, 'function get_produtc_price_combo(', $start);
eval(substr($products, $start, $end - $start));
$start = strpos($shopSource, 'function calcularTotalEncomenda(');
$end = strpos($shopSource, 'function shopShowFormNovoEndereco(', $start);
eval(substr($shopSource, $start, $end - $start));

// Every standard/promotion/market-price and combination return must carry the regime.
preg_match_all('/\x27IVA\x27\s*=> ([^\r\n]+),\s*\x27REGIME_MARGEM\x27\s*=> ([^\r\n]+)/', $products, $returns);
margin_check(count($returns[1]) === 6, 'All price return paths covered');
foreach ($returns[1] as $i => $expression) {
    $expression = rtrim($expression, ',');
    foreach (array(0, 1) as $regime) {
        foreach (array(0, 23) as $rate) {
            $rs = new stdClass;
            $rs->db_data = array('regime_margem'=>$regime, 'obj_iva'=>$rate);
            $obj_iva = $rate;
            $GLOBALS['iva_default'] = 23;
            $actual = eval('return '.$expression.';');
            margin_check($actual == ($regime ? 0 : ($i < 2 ? $rate : 23)), 'Price tax treatment');
        }
    }
}
function get_produtc_info($id)
{
    return array('prod_id'=>$id, 'prod_ref'=>'PHONE'.$id,
        'prod_precos'=>$GLOBALS['fixture_prices'][$id]);
}
function get_produtc_price_combo($id, $option) { return $GLOBALS['fixture_prices'][$id]; }
function showSalesPromotions($proms, $id, $amount)
{
    return array('p_valor'=>empty($GLOBALS['fixture_promo']) ? 0 : $amount * 0.9);
}
$GLOBALS += array('n_voucher'=>0, 'voucher'=>array(), 'proms'=>array(),
    'carrinho_conf'=>array('tem_extensao_garantia'=>0, 'tem_servicos_extra'=>0, 'tem_custos_logisticos'=>0));
$GLOBALS['fixture_prices'] = array(
    1=>array('PVP'=>2399.90, 'IVA'=>0, 'REGIME_MARGEM'=>true),
    2=>array('PVP'=>123, 'IVA'=>23, 'REGIME_MARGEM'=>false)
);
$cases = 0;
foreach (array(array(), array(1), array(2), array(1,2), array(2,1)) as $ids) {
    foreach (array(1,2) as $qty) {
        foreach (array(0,1) as $combo) {
            foreach (array(0,1) as $promo) {
                foreach (array(0,1) as $netPrices) {
                    $GLOBALS['shop'] = array();
                    $GLOBALS['fixture_promo'] = $promo;
                    $GLOBALS['produtos_com_iva'] = $netPrices;
                    $gross = $net = 0;
                    foreach ($ids as $i=>$id) {
                        $row = array_fill(1, 18, 0);
                        $row[1]=$id; $row[2]=$qty; $row[7]=$combo; $row[12]='';
                        $GLOBALS['shop'][$i+1]=$row;
                        $amount = $GLOBALS['fixture_prices'][$id]['PVP'] * $qty * ($promo && !$combo ? 0.9 : 1);
                        $factor = $id === 1 ? 1 : 1.23;
                        $gross += $netPrices ? $amount * $factor : $amount;
                        $net += $netPrices ? $amount : $amount / $factor;
                    }
                    $GLOBALS['n_enc']=count($ids);
                    $totals=calcularTotalEncomenda();
                    margin_close($totals['TOTALCIVA'], $gross, 'Gross total');
                    margin_close($totals['TOTALSIVA'], $net, 'Subtotal');
                    margin_close($totals['TOTALIVA'], $gross-$net, 'Only new products itemise VAT');
                    margin_check($totals['TEM_REGIME_MARGEM'] === in_array(1,$ids), 'Cart notice condition');
                    $cases++;
                }
            }
        }
    }
}

// Check the values that are persisted, including multiple units and promotions.
$start = strpos($shopSource, "$".'iva=$info[\'prod_precos\'][\'IVA\'];');
$end = strpos($shopSource, '$totalsiva += $psiva;', $start);
$save = eval('return function($price,$quantity,$promotion) {
    $info=array("prod_precos"=>$price); $iva_default=23;
    $valorqtd=$price["PVP"]*$quantity; $arr_prom=array("p_valor"=>$promotion);'.
    substr($shopSource,$start,$end-$start).'return array($psiva,$pciva); };');
foreach (array(1,2) as $quantity) {
    foreach (array(0,2000) as $promotion) {
        list($net,$gross)=$save($GLOBALS['fixture_prices'][1],$quantity,$promotion);
        margin_close($gross,$promotion ? $promotion : 2399.90*$quantity,'Saved final price');
        margin_close($gross-$net,0,'No itemised VAT persisted for used products');
    }
}
$productSource=file_get_contents($root.'/layout/dotbright/code/produto.php');
$start=strpos($productSource, 'function ficha_p1_final(');
$end=strpos($productSource, 'function mostra_fotos_familia(', $start);
$activeProduct=substr($productSource,$start,$end-$start);
preg_match_all('/if\(!empty\(\$prods\[\x27prod_precos\x27\]\[\x27REGIME_MARGEM\x27\]\)\)\s*\{[^}]+dotbright_margin_regime_notice\(\)[^}]+\}/', $activeProduct, $noticeBlocks);
margin_check(count($noticeBlocks[0]) === 2, 'Both active product layout variants include the notice');
foreach ($noticeBlocks[0] as $block) {
    foreach (array(false,true) as $used) {
        $prods=array('prod_precos'=>array('REGIME_MARGEM'=>$used));
        $return='';
        eval($block);
        margin_check($used ? strpos($return,dotbright_margin_regime_notice()) !== false : $return === '', 'Notice renders only for used products');
    }
}
margin_check(substr_count($shopSource, 'dotbright_margin_regime_notice()') === 2, 'Cart row and summary notices');
echo "PASS: $cases cart scenarios; all price paths; saved quantities/promotions; notices.\n";
