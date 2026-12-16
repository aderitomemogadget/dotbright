<?php
require_once __DIR__.'/repair_product_settings.php';

/** Shared values for repair product pages, request summaries and emails. */
function dotbright_repair_quote($product, $now = null)
{
    $prices = isset($product['prod_precos']) ? $product['prod_precos'] : array();
    // PVP is the catalogue's final customer price, already adjusted for valid promotions/margins.
    $gross = (int)round(max(0, isset($prices['PVP']) ? (float)$prices['PVP'] : 0) * 100);
    $rate = max(0, isset($prices['IVA']) ? (float)$prices['IVA'] : 0);
    $net = (int)round($gross / (1 + $rate / 100));
    // RRE collection + return: threshold uses the final repair price including VAT, in cents.
    $shipping_gross = $gross >= 6500 ? 0 : 1000;
    $shipping_rate = max(0, isset($GLOBALS['iva_default']) ? (float)$GLOBALS['iva_default'] : 23);
    $shipping_net = (int)round($shipping_gross / (1 + $shipping_rate / 100));
    $now = $now === null ? time() : $now;
    $start = !empty($prices['Promo_data_ini']) ? strtotime($prices['Promo_data_ini']) : false;
    $end = !empty($prices['Promo_data_fim']) ? strtotime($prices['Promo_data_fim']) : false;
    $old = isset($prices['PRECO_ANTIGO']) ? (float)$prices['PRECO_ANTIGO'] : 0;
    $promotion = isset($prices['PROMOCAO']) && (int)$prices['PROMOCAO'] === 1
        && $start !== false && $end !== false && $start <= $now && $now <= $end
        && $old > $gross / 100;
    $reference = explode('_', isset($product['prod_ref']) ? $product['prod_ref'] : '');
    $months = substr($reference[0], 0, 3) === 'REP' && strpos($reference[0], 'BAT') !== false
        ? 12 : (isset($product['fam_id']) && (string)$product['fam_id'] === '163' ? 24 : 36);

    $service = dotbright_repair_service_info($product);
    if ($service['warranty_months'] !== null) $months = $service['warranty_months'];

    return array(
        'service' => $service,
        'repair_gross' => $gross / 100,
        'repair_net' => $net / 100,
        'shipping_gross' => $shipping_gross / 100,
        'shipping_net' => $shipping_net / 100,
        'shipping_rate' => $shipping_rate,
        'vat' => ($gross - $net + $shipping_gross - $shipping_net) / 100,
        'total' => ($gross + $shipping_gross) / 100,
        'old_price' => $old,
        'promotion' => $promotion,
        'warranty_months' => $months,
        'warranty' => $months.' meses'
    );
}

function dotbright_repair_fault_required($product)
{
    return (bool)preg_match('/diagn[oó]stic|or[cç]amento/iu', $product['prod_nome'] ?? '');
}

function dotbright_repair_access_labels()
{
    return array('remove'=>'Vou remover temporariamente o código de desbloqueio.', 'code'=>'Vou indicar o código de desbloqueio.', 'pattern'=>'Vou desenhar o padrão de desbloqueio.', 'refuse'=>'Não pretendo facultar o acesso.', 'code_and_pattern'=>'Código e padrão indicados (registo anterior)', 'not_provided'=>'Não indicado (registo anterior)');
}

function dotbright_repair_request_data($input)
{
    $data = array();
    foreach (array('r_avaria', 'r_nome', 'r_recolha', 'r_entrega', 'r_cp', 'r_cidade', 'r_tel', 'r_email', 'r_nif', 'r_nome2', 'r_morada2', 'r_cp2', 'r_nif2') as $key) {
        $data[$key] = isset($input[$key]) && is_scalar($input[$key]) ? trim((string)$input[$key]) : '';
    }
    foreach (array('r_entrega' => 'r_recolha', 'r_nome2' => 'r_nome', 'r_morada2' => 'r_recolha', 'r_cp2' => 'r_cp', 'r_nif2' => 'r_nif') as $key => $fallback) {
        if ($data[$key] === '') $data[$key] = $data[$fallback];
    }
    $period = isset($input['r_periodo']) && is_scalar($input['r_periodo']) ? (string)$input['r_periodo'] : '';
    $data['period'] = $period === '1' ? 'Manhã' : ($period === '2' ? 'Tarde' : 'Não especificado');
    if (in_array($input['r_form_version'] ?? '', array('2','3'), true)) {
        $data['r_form_version'] = $input['r_form_version'];
        unset($data['r_morada2'], $data['r_cp2']);
        foreach (array('r_recolha_obs','r_entrega_tipo','r_entrega_cp','r_entrega_cidade','r_entrega_obs','r_acesso') as $key) {
            $data[$key] = isset($input[$key]) && is_scalar($input[$key]) ? trim((string)$input[$key]) : '';
        }
        if ($data['r_entrega_tipo'] === 'same') {
            $data['r_entrega'] = $data['r_recolha'];
            $data['r_entrega_cp'] = $data['r_cp'];
            $data['r_entrega_cidade'] = $data['r_cidade'];
            $data['r_entrega_obs'] = '';
        }
    }
    if (($data['r_form_version'] ?? '') === '3') {
        unset($data['r_nif']);
        $data['r_nif2'] = isset($input['r_nif2']) && is_scalar($input['r_nif2']) ? trim((string)$input['r_nif2']) : '';
    }
    return $data;
}

function dotbright_repair_email_summary($product, $data, $quote, $paymentChoice='later')
{
    $escape = function ($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); };
    $section = function ($title, $rows) use ($escape) {
        $html = '<div style="border:1px solid #ddd;border-radius:10px;margin:15px 0;padding:15px"><h3>'.$escape($title).'</h3>';
        foreach ($rows as $label => $value) {
            $text = $escape($value === '' ? '—' : $value);
            $text = nl2br($text);
            $html .= '<p><strong>'.$escape($label).':</strong> '.$text.'</p>';
        }
        return $html.'</div>';
    };
    $modern = in_array($data['r_form_version'] ?? '', array('2','3'), true);
    $current = ($data['r_form_version'] ?? '') === '3';
    $rows = array(
        'Nome completo' => $data['r_nome'], 'Telemóvel' => $data['r_tel'], 'Email' => $data['r_email'],
        'Morada para recolha' => $data['r_recolha'], 'Código Postal' => $data['r_cp'], 'Cidade' => $data['r_cidade']
    );
    if (!$current) $rows['NIF'] = $data['r_nif'];
    if ($modern) $rows['Observações para a recolha'] = $data['r_recolha_obs'];
    $rows['Morada para entrega'] = $data['r_entrega'];
    if ($modern) {
        $rows['Opção de entrega'] = $data['r_entrega_tipo'] === 'same' ? 'Igual à morada de recolha' : 'Morada diferente';
        $rows['Código postal de entrega'] = $data['r_entrega_cp'];
        $rows['Localidade de entrega'] = $data['r_entrega_cidade'];
        $rows['Observações para a entrega'] = $data['r_entrega_obs'];
        $labels = dotbright_repair_access_labels();
        $rows['Acesso ao equipamento'] = $labels[$data['r_acesso']] ?? 'Não indicado';
    }
    $rows['Período de recolha'] = $data['period'];
    $html = $section('Dados do cliente e recolha', $rows);
    $billing = array('Nome / empresa' => $data['r_nome2']);
    if (!$modern) $billing += array('Morada' => $data['r_morada2'], 'Código Postal' => $data['r_cp2']);
    $billing['NIF'] = $data['r_nif2'];
    $html .= $section('Dados de faturação', $billing);
    $reference = explode('_', $product['prod_ref']);
    $rows = array('Reparação' => rtrim($product['prod_nome'], '- '), 'Referência' => $reference[0], 'Garantia' => $quote['warranty']);
    $rows[$current ? 'Informações adicionais sobre a avaria' : 'Descrição da avaria'] = isset($data['r_avaria']) ? $data['r_avaria'] : '';
    $rows['Prazo estimado'] = $quote['service']['time'];
    $rows['Peça'] = $quote['service']['part'];
    $rows['Descrição da peça'] = $quote['service']['part_detail'];
    if (!empty($product['Ref_Ean'])) $rows['EAN'] = $product['Ref_Ean'];
    $html .= $section('Resumo da avaria', $rows);
    $money=function($value){return html_entity_decode(numberformat($value),ENT_QUOTES|ENT_HTML5,'UTF-8');};
    $html .= $section('Valor estimado', array('Avaria' => $money($quote['repair_net']), 'Portes' => $money($quote['shipping_net']), 'IVA' => $money($quote['vat']), 'Total' => $money($quote['total'])));
    return $html.'<p>Valor estimado, sujeito a confirmação pela equipa. '.($paymentChoice==='now'?'O pagamento será efetuado no checkout, onde será apresentado o total final.':'O pagamento será combinado posteriormente.').'</p>';
}
