<?php
if (empty($_GET['idprod']) || (int)$_GET['idprod'] <= 0) die();
$path=dirname(__FILE__).'/../core/';
include $path.'core_files.php';

$idprod=(int)$_GET['idprod'];
$info2=get_produtc_info($idprod);
$view=empty($info2['prod_id']) ? 'unavailable' : 'form';
$email='';
if ($dados=cliente_logado()) {
    $cliente=getDadosCliente($dados['cli_id']);
    $email=$cliente['Email'];
}
$resultado=array();
if (isset($_POST['Submeter']) && $view !== 'unavailable') {
    $email=clean_var(isset($_POST['notificacao_email']) ? $_POST['notificacao_email'] : '');
    if ((int)(isset($_POST['idprod']) ? $_POST['idprod'] : 0) === $idprod && inserirProdutosNotificacao($email,$idprod,$resultado)) {
        $view=$resultado['confirmation_sent'] ? 'success' : 'warning';
    } else {
        $view='error';
    }
}
$produto_nome_html=htmlspecialchars(isset($info2['prod_nome']) ? $info2['prod_nome'] : '',ENT_QUOTES,'UTF-8');
$produto_ref_html=htmlspecialchars(isset($info2['prod_ref']) ? $info2['prod_ref'] : '',ENT_QUOTES,'UTF-8');
$produto_imagem=isset($info2['prd_imgm']) ? $info2['prd_imgm'] : '';
if ($produto_imagem !== '' && !preg_match('~^(?:https?:)?//~i',$produto_imagem)) $produto_imagem=rtrim(SITE_HTTP_URL,'/').'/'.ltrim($produto_imagem,'/');
$produto_imagem_html=htmlspecialchars($produto_imagem,ENT_QUOTES,'UTF-8');
$produto_url=empty($info2['prod_id']) ? SITE_HTTP_URL : SITE_HTTP_URL.seo('pages.php?page_id='.$GLOBALS['products_page_id'].'&prod_id='.$idprod,$idprod,2);
?>
<!doctype html>
<html lang="pt">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Alerta de stock · Dotbright</title>
    <link rel="stylesheet" href="../layout/<?php echo PROJETO; ?>/css/stock-alert.css?v=20261207a">
</head>
<body>
    <header class="alert-header">
        <img class="brand-logo" src="../layout/<?php echo PROJETO; ?>/logos/logo_top_white.png" alt="Dotbright" width="139" height="46">
        <button class="close-button" type="button" aria-label="Fechar janela" onclick="closeStockAlert()"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button>
    </header>
    <main class="alert-content">
    <?php if ($view === 'form') { ?>
        <div class="eyebrow"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg> ALERTA DE STOCK</div>
        <h1>Avisamos quando voltar.</h1>
        <p class="intro">Deixe o seu email e seja avisado quando este produto estiver disponível.</p>
    <?php } else { ?>
        <section class="result-heading" role="<?php echo $view === 'error' || $view === 'unavailable' ? 'alert' : 'status'; ?>">
            <div class="result-icon <?php echo $view === 'success' ? 'result-icon-success' : ''; ?>">
                <svg viewBox="0 0 24 24" aria-hidden="true"><?php if ($view === 'success') { ?><path d="m5 12 4 4L19 6"/><?php } else { ?><path d="M12 7v6m0 4h.01"/><circle cx="12" cy="12" r="9"/><?php } ?></svg>
            </div>
            <div class="eyebrow">ALERTA DE STOCK</div>
            <h1><?php echo $view === 'success' || $view === 'warning' ? 'Pedido de alerta registado' : ($view === 'unavailable' ? 'Produto indisponível' : 'Não foi possível registar o alerta'); ?></h1>
            <p class="intro"><?php
                if ($view === 'success' || $view === 'warning') echo isset($resultado['status']) && $resultado['status'] === 'existing' ? 'Já existia um pedido para este produto e email. O alerta continua ativo.' : 'Vamos avisá-lo por email quando o produto voltar a estar disponível.';
                elseif ($view === 'error') echo 'Verifique o email e tente novamente.';
                else echo 'Este produto já não está disponível para pedidos de alerta.';
            ?></p>
        </section>
    <?php } ?>

    <?php if ($view !== 'unavailable') { ?>
        <div class="product-card">
            <div class="product-image"><img src="<?php echo $produto_imagem_html; ?>" alt="<?php echo $produto_nome_html; ?>" width="76" height="86"></div>
            <div class="stock-alert-product"><strong><?php echo $produto_nome_html; ?></strong><small>Referência: <?php echo $produto_ref_html; ?></small></div>
        </div>
    <?php } ?>

    <?php if ($view === 'form') { ?>
        <form method="POST" name="comentario" id="comentario" onSubmit="return submitStockAlert(this);">
            <input type="hidden" name="Submeter" value="1">
            <input type="hidden" name="idprod" value="<?php echo $idprod; ?>">
            <label for="notificacao_email">O seu email</label>
            <input class="email-input" type="email" autocomplete="email" inputmode="email" required name="notificacao_email" id="notificacao_email" placeholder="nome@exemplo.pt" value="<?php echo htmlspecialchars($email,ENT_QUOTES,'UTF-8'); ?>">
            <button class="primary-button" type="submit" id="Submeter"><span class="submit-label">Avisar-me quando houver stock</span><svg class="submit-arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-5-5 5 5-5 5"/></svg><span class="spinner" aria-hidden="true"></span></button>
            <div id="stock-alert-progress" class="progress-message" role="status" aria-live="polite" hidden></div>
            <p class="privacy-note">Recebe uma confirmação por email e um aviso quando o produto estiver disponível.</p>
        </form>
    <?php } elseif ($view === 'success') { ?>
        <div class="confirmation-card"><span class="confirmation-label">Email de confirmação enviado para</span><strong><?php echo htmlspecialchars($email,ENT_QUOTES,'UTF-8'); ?></strong><p>Se não o encontrar, verifique a pasta de spam.</p></div>
        <button class="primary-button" type="button" onclick="closeStockAlert()">Concluir</button>
    <?php } elseif ($view === 'warning') { ?>
        <div class="warning-card" role="alert">O pedido ficou guardado, mas não foi possível enviar o email de confirmação. Pode tentar novamente.</div>
        <a class="primary-button" href="?idprod=<?php echo $idprod; ?>">Tentar novamente</a>
    <?php } elseif ($view === 'error') { ?>
        <a class="primary-button" href="?idprod=<?php echo $idprod; ?>">Tentar novamente</a>
    <?php } else { ?>
        <button class="primary-button" type="button" onclick="closeStockAlert()">Fechar</button>
    <?php } ?>
    <?php if ($view === 'success' || $view === 'warning' || $view === 'error') { ?><a class="secondary-link" href="?idprod=<?php echo $idprod; ?>">Voltar ao formulário</a><?php } ?>
    </main>
    <footer class="alert-footer"><span class="brand-dot"></span> Dotbright · telecomunicações</footer>
    <script>
    function closeStockAlert() {
        if (window.parent !== window && window.parent.jQuery && window.parent.jQuery.fancybox) window.parent.jQuery.fancybox.close();
        else window.location.href = <?php echo json_encode($produto_url,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
    }
    function submitStockAlert(form) {
        if (form.getAttribute('aria-busy') === 'true') return false;
        if (!form.checkValidity()) { form.reportValidity(); return false; }
        form.setAttribute('aria-busy','true');
        var button=form.querySelector('button[type="submit"]');
        button.querySelector('.submit-label').textContent='A enviar…';
        button.disabled=true;
        var progress=document.getElementById('stock-alert-progress');
        progress.hidden=false;
        progress.textContent='A registar o pedido e a enviar a confirmação. Aguarde, por favor.';
        return true;
    }
    </script>
</body>
</html>