<?php

function dotbright_product_hub_gallery(array $product): array
{
    $gallery = $product['prd_imgs'];
    if (empty($product['prod_carrinho']) || !empty($product['seminovo_reference_image'])) {
        return $gallery;
    }

    $local = array_filter(
        $gallery['img_med'],
        static fn ($image) => is_string($image) && $image !== '' && !str_contains($image, '/images/no_photo')
    );
    if (count($local) > 1) {
        return $gallery;
    }

    $root = dirname(__DIR__, 3);
    $manifest = basename($root) === 'dotbright2'
        ? dirname($root, 2).'/runtime/dotbright2/product-hub/gallery.json'
        : dirname($root).'/private/product-hub/gallery.json';
    if (!is_readable($manifest)) {
        return $gallery;
    }

    $data = json_decode((string) file_get_contents($manifest), true);
    $entry = $data[(int) $product['prod_id']] ?? null;
    if (!$entry || $entry['reference'] !== (string) ($product['Ref_Original'] ?? '')
        || (!empty($product['Ref_Ean']) && ltrim(trim($product['Ref_Ean']), '0') !== $entry['gtin'])) {
        return $gallery;
    }

    $urls = array();
    foreach ($entry['images'] as $image) {
        if (preg_match('~^products/[a-f0-9]{2}/[a-f0-9]{2}/[a-f0-9]{64}\.(?:jpg|png|webp)$~D', $image)) {
            $urls[] = 'https://assist.memogadget.com/files/product-hub/'.$image;
        }
    }
    if (!$urls) {
        return $gallery;
    }

    foreach (array('img', 'img_med', 'img_cart') as $key) {
        $gallery[$key] = array_merge(array_values(array_intersect_key($gallery[$key], $local)), $urls);
    }
    return $gallery;
}
