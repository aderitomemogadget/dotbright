(function () {
    'use strict';
    function setup() {
        var form = document.getElementById('form_repara');
        if (!form) return;
        function field(id) { return document.getElementById(id); }
        var sending = false, submitted = false, originalData = '', token = '', recoverOnLoad = false;
        var storageKey = 'dotbright-repair-submission-' + field('prod_id').value;
        try {
            var previous = JSON.parse(sessionStorage.getItem(storageKey) || 'null');
            if (previous && /^[a-f0-9]{64}$/.test(previous.token)) { token = previous.token; recoverOnLoad = true; }
        } catch (error) { /* Storage can be unavailable. */ }
        var result = document.createElement('section');
        result.className = 'db-repair-result'; result.hidden = true; result.tabIndex = -1;
        result.setAttribute('aria-live', 'polite');
        result.innerHTML = '<div class="db-repair-result-icon" aria-hidden="true"></div><p class="db-repair-result-kicker">Pedido de reparação</p><h2></h2><p class="db-repair-result-message"></p><strong class="db-repair-result-reference"></strong><p class="db-repair-result-email"></p><div class="db-repair-result-actions"></div>';
        form.parentElement.appendChild(result);
        var title = result.querySelector('h2'), message = result.querySelector('.db-repair-result-message');
        var reference = result.querySelector('.db-repair-result-reference'), emailStatus = result.querySelector('.db-repair-result-email');
        var actions = result.querySelector('.db-repair-result-actions');
        function panel(state, heading, text) {
            if (field('reparacao-info')) field('reparacao-info').style.display = 'none';
            if (field('reparacao-formulario')) field('reparacao-formulario').style.display = 'block';
            document.querySelectorAll('.db-rre-suggestions').forEach(function (el) { el.hidden = true; });
            form.hidden = true; form.style.display = 'none'; result.hidden = false;
            result.dataset.state = state; result.setAttribute('aria-busy', state === 'loading' ? 'true' : 'false');
            title.textContent = heading; message.textContent = text; reference.textContent = ''; emailStatus.textContent = '';
            actions.replaceChildren(); result.focus({preventScroll: true});
            result.scrollIntoView({block: 'start', behavior: 'smooth'});
        }
        function button(label, callback) {
            var el = document.createElement('button'); el.type = 'button'; el.textContent = label;
            el.addEventListener('click', callback); actions.appendChild(el);
        }
        function backToForm() {
            result.hidden = true; form.hidden = false; form.style.display = '';
            if (typeof window.reparacaoEtapa === 'function') window.reparacaoEtapa(originalData ? 4 : 2);
            if (field('passo3')) field('passo3').scrollIntoView({block: 'start', behavior: 'smooth'});
        }
        function request(action, data) {
            return window.jQuery.ajax({type: 'POST', url: 'ajax/form_rapara.php',
                data: (data || '') + (data ? '&' : '') + window.jQuery.param({r_response: 'json', r_action: action, r_submission_token: token}),
                dataType: 'json', timeout: action === 'notify' ? 15000 : 20000});
        }
        function remember() {
            try { sessionStorage.setItem(storageKey, JSON.stringify({token: token})); } catch (error) { /* No personal data stored. */ }
        }
        function mailText(data) {
            var state = data.mail && data.mail.customer;
            emailStatus.textContent = state === 'accepted' ? 'A confirmação por email foi enviada. Verifique também a pasta de spam.' :
                state === 'failed' ? 'O pedido está confirmado, mas não foi possível enviar o email de confirmação. A equipa tem o seu pedido.' :
                'A confirmação por email está a ser processada. Não precisa de voltar a submeter o pedido.';
        }
        function pollMail(count) {
            if (!count) {
                emailStatus.textContent = 'O pedido está registado. Caso não receba a confirmação por email, contacte a equipa indicando a referência acima.';
                return;
            }
            window.setTimeout(function () {
                request('status').done(function (data) {
                    if (!data || !data.ok || !submitted) return;
                    mailText(data);
                    if (data.mail && ['pending', 'uncertain'].indexOf(data.mail.customer) !== -1) pollMail(count - 1);
                });
            }, 2000);
        }
        function registered(data) {
            submitted = true; sending = false;
            if (data.state === 'checkout_pending') {
                panel('loading', 'A abrir o checkout', 'Conclua o carrinho para confirmar o pedido. Ainda não foi enviado nenhum email de confirmação.');
                checkoutForm(true); return;
            }
            panel('success', 'Pedido recebido!', data.message); reference.textContent = data.reference; mailText(data);
            if (data.payment_choice === 'now') {
                var payForm = document.createElement('form');
                payForm.method = 'post'; payForm.action = 'ajax/repair_checkout.php';
                var recovery = document.createElement('input');
                recovery.type = 'hidden'; recovery.name = 'token'; recovery.value = token;
                var payButton = document.createElement('button');
                payButton.type = 'submit'; payButton.textContent = 'Continuar para pagamento';
                payForm.appendChild(recovery); payForm.appendChild(payButton); actions.appendChild(payForm);
                message.textContent = 'O pedido está confirmado. A confirmação do pagamento depende do método escolhido no checkout.';
            }
            var home = document.createElement('a');
            home.href = typeof window.SITE_HTTP_URL === 'string' ? window.SITE_HTTP_URL : './';
            home.textContent = 'Voltar à loja'; actions.appendChild(home);
            button('Iniciar outro pedido', function () {
                try { sessionStorage.removeItem(storageKey); } catch (error) { /* Optional storage. */ }
                window.location.reload();
            });
            // A timeout sending notifications cannot undo a confirmed registration.
            request('notify'); pollMail(30);
        }
        function checkoutForm(automatic) {
            var payForm = document.createElement('form');
            payForm.method = 'post'; payForm.action = 'ajax/repair_checkout.php';
            var recovery = document.createElement('input');
            recovery.type = 'hidden'; recovery.name = 'token'; recovery.value = token;
            var payButton = document.createElement('button');
            payButton.type = 'submit'; payButton.textContent = 'Continuar para pagamento';
            payForm.appendChild(recovery); payForm.appendChild(payButton); actions.appendChild(payForm);
            if (automatic) payForm.submit();
        }
        function unconfirmed() {
            sending = false;
            panel('unconfirmed', 'Estamos a confirmar o pedido', 'A ligação foi interrompida antes de recebermos a confirmação. Vamos verificar o registo existente para evitar pedidos duplicados.');
            button('Verificar pedido', function () { recover(3); });
            if (originalData) button('Repetir envio com segurança', submit);
            else button('Voltar ao pedido', backToForm);
        }
        function recover(attempts) {
            if (sending) return;
            sending = true;
            panel('loading', 'A confirmar o seu pedido', 'Estamos a verificar se o pedido já ficou registado. Aguarde um momento.');
            function check() {
                request('status').done(function (data) {
                    if (data && data.ok && ['registered','checkout_pending'].indexOf(data.state)!==-1) { registered(data); return; }
                    if (--attempts > 0) window.setTimeout(check, 1000); else unconfirmed();
                }).fail(function () {
                    if (--attempts > 0) window.setTimeout(check, 1000); else unconfirmed();
                });
            }
            check();
        }
        function submit() {
            if (sending || submitted) return;
            sending = true;
            panel('loading', 'A enviar o seu pedido', 'Estamos a registar os seus dados. A confirmação aparecerá aqui dentro de instantes.');
            request('submit', originalData).done(function (data) {
                if (data && data.ok && ['registered','checkout_pending'].indexOf(data.state)!==-1) { registered(data); return; }
                sending = false; recover(3);
            }).fail(function (xhr) {
                sending = false;
                if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.state === 'validation_error') {
                    panel('error', 'Verifique os dados do pedido', xhr.responseJSON.message); button('Voltar e corrigir', backToForm);
                } else recover(3);
            });
        }
        window.passo4 = window.reparacaoEnviarPedido = function () {
            if (sending || submitted) return false;
            if (!field('m_termos') || !field('m_termos').checked || !field('m_termos1') || !field('m_termos1').checked) {
                panel('error', 'Confirme as condições', 'Aceite os Termos e Condições e os Termos de Confidencialidade para concluir o pedido.');
                button('Voltar e confirmar', backToForm); return false;
            }
            if (!window.jQuery || typeof window.jQuery.ajax !== 'function' || !window.crypto || !window.crypto.getRandomValues) {
                panel('error', 'Não foi possível iniciar o envio', 'Atualize a página e volte a confirmar os dados.');
                button('Voltar ao pedido', backToForm); return false;
            }
            if (!token) token = Array.from(window.crypto.getRandomValues(new Uint8Array(32)), function (n) { return n.toString(16).padStart(2, '0'); }).join('');
            originalData = window.jQuery(form).serialize(); remember(); submit(); return false;
        };
        if (recoverOnLoad) window.setTimeout(function () { recover(3); }, 0);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', setup); else setup();
}());
