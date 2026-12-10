<?php
if (isset($_SERVER['SCRIPT_FILENAME']) && $_SERVER['SCRIPT_FILENAME'] === __FILE__) {
    exit;
}

$paymentAssets = rtrim(SITE_HTTP_URL, '/') . '/layout/dotbright/';
?>
<link rel="stylesheet" href="<?= htmlspecialchars($paymentAssets, ENT_QUOTES, 'UTF-8') ?>css/footer-payment-methods.css?v=3">
<section class="db-footer-payments" aria-labelledby="db-footer-payments-title">
    <h2 id="db-footer-payments-title">Formas de pagamento</h2>
    <ul class="db-footer-payments__list" role="list">
        <li class="db-footer-payments__card db-footer-payments__card--logo">
            <span class="db-footer-payments__mark db-footer-payments__mark--mb-way">
                <img src="<?= htmlspecialchars($paymentAssets, ENT_QUOTES, 'UTF-8') ?>images/payment-marks/mb-way.svg" alt="" width="112" height="40">
            </span>
            <span class="db-footer-payments__name db-footer-payments__sr-only">MB WAY</span>
        </li>
        <li class="db-footer-payments__card db-footer-payments__card--logo">
            <span class="db-footer-payments__mark">
                <img src="<?= htmlspecialchars($paymentAssets, ENT_QUOTES, 'UTF-8') ?>images/payment-marks/multibanco.svg" alt="" width="112" height="40">
            </span>
            <span class="db-footer-payments__name">Referências <span class="db-footer-payments__sr-only">Multibanco</span></span>
        </li>
        <li class="db-footer-payments__card db-footer-payments__card--icon">
            <span class="db-footer-payments__mark" aria-hidden="true">
                <svg viewBox="0 0 32 32" width="32" height="32" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 12h24L16 5 4 12Zm2 14h20M9 15v7m7-7v7m7-7v7M4 29h24"/>
                </svg>
            </span>
            <span class="db-footer-payments__name">Transferência bancária</span>
        </li>
        <li class="db-footer-payments__card db-footer-payments__card--logo">
            <span class="db-footer-payments__mark">
                <img src="<?= htmlspecialchars($paymentAssets, ENT_QUOTES, 'UTF-8') ?>images/payment-marks/sequra.svg" alt="" width="112" height="40">
            </span>
            <span class="db-footer-payments__name db-footer-payments__sr-only">seQura</span>
            <span class="db-footer-payments__detail">Pague em prestações</span>
        </li>
        <li class="db-footer-payments__card db-footer-payments__card--icon">
            <span class="db-footer-payments__mark" aria-hidden="true">
                <svg viewBox="0 0 32 32" width="32" height="32" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="10" y="5" width="12" height="22" rx="2.5"/>
                    <path d="M15 23h2M4 10l-2 2 2 2m-2-2h6m20 6 2 2-2 2m2-2h-6"/>
                </svg>
            </span>
            <span class="db-footer-payments__copy db-footer-payments__trade-in">
                <span class="db-footer-payments__name">Pague com retoma</span>
                <span class="db-footer-payments__detail">Entregue o seu equipamento</span>
            </span>
        </li>
    </ul>
    <p class="db-footer-payments__note">Use o valor do seu equipamento na compra de outro, mediante avaliação.</p>
</section>
