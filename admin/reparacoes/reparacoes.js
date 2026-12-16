(function () {
    'use strict';
    document.querySelectorAll('.ro-detail').forEach(function (root) {
        var bar = root.querySelector('.ro-detail-tabs');
        if (!bar) return;
        var tabs = Array.prototype.slice.call(bar.querySelectorAll('[data-tab]'));
        function activate(tab, focus) {
            tabs.forEach(function (button) {
                var selected = button === tab;
                button.setAttribute('aria-selected', selected ? 'true' : 'false');
                button.tabIndex = selected ? 0 : -1;
                var panel = root.querySelector('#' + button.getAttribute('aria-controls'));
                if (panel) panel.hidden = !selected;
            });
            if (focus) tab.focus();
        }
        tabs.forEach(function (tab, index) {
            tab.addEventListener('click', function () { activate(tab, false); });
            tab.addEventListener('keydown', function (event) {
                var next;
                if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
                else if (event.key === 'ArrowLeft') next = (index + tabs.length - 1) % tabs.length;
                else if (event.key === 'Home') next = 0;
                else if (event.key === 'End') next = tabs.length - 1;
                else return;
                event.preventDefault();
                activate(tabs[next], true);
            });
        });
        function hashTab() {
            var hash = window.location.hash;
            if (hash === '#ro-payments') return 'payment';
            if (hash === '#ro-panel-history') return 'history';
            return hash.indexOf('#ro-panel-') === 0 ? hash.slice(10) : '';
        }
        function activateHash() {
            var target = tabs.filter(function (tab) { return tab.dataset.tab === hashTab(); })[0];
            if (target) activate(target, false);
        }
        var initial = tabs.filter(function (tab) { return tab.dataset.tab === (hashTab() || root.dataset.startTab); })[0] || tabs[0];
        if (initial) activate(initial, false);
        window.addEventListener('hashchange', activateHash);
        bar.hidden = false;
    });
    document.querySelectorAll('.ro-payment-form').forEach(function (form) {
        var operation = form.querySelector('[name="action"]');
        function refresh() {
            var fields = operation.value === 'link_order' ? ['order'] :
                operation.value === 'sync_payment' ? [] :
                operation.value === 'revise_total' ? ['amount'] :
                operation.value === '' ? [] : ['amount', 'reference', 'confirm'];
            form.querySelectorAll('[data-money-field]').forEach(function (label) {
                var active = fields.indexOf(label.dataset.moneyField) !== -1;
                label.hidden = !active;
                label.querySelectorAll('input').forEach(function (input) {input.disabled = !active; input.required = active;});
            });
        }
        operation.addEventListener('change', refresh); refresh();
    });
}());
