/**
 * Options d'expédition d'une offre : devise, repère de délai, préremplissage de la
 * description et du délai. Les valeurs viennent des attributs data-* de l'option
 * choisie (modes gérés dans le backoffice).
 */
(function () {
    function selectedData(select) {
        var option = select.options[select.selectedIndex];
        return option && option.value ? option.dataset : {};
    }

    function updatePricePrefix(select) {
        var card = select.closest('.shipping-option-card');
        var prefix = card && card.querySelector('.shipping-option-price-prefix');
        var currency = selectedData(select).currency;
        if (prefix && currency) {
            prefix.textContent = currency;
        }
    }

    function updateBadge(select) {
        var card = select.closest('.shipping-option-card');
        var badge = card && card.querySelector('[data-shipping-badge]');
        if (!badge) {
            return;
        }
        var data = selectedData(select);
        if (!data.delay) {
            badge.classList.add('d-none');
            return;
        }
        badge.textContent = data.delay;
        badge.className = 'shipping-option-badge shipping-option-badge--' + (data.express === '1' ? 'express' : 'neutral');
    }

    function fillDefaults(select) {
        var card = select.closest('.shipping-option-card');
        var data = selectedData(select);
        if (!card || !data.days) {
            return;
        }
        var desc = card.querySelector('.shipping-option-desc-input, textarea[id$="_description"], textarea[name$="[description]"]');
        var days = card.querySelector('input[id$="_estimatedDeliveryDays"], input[name$="[estimatedDeliveryDays]"]');
        if (desc) {
            desc.value = data.description || '';
        }
        if (days) {
            days.value = data.days;
        }
    }

    function refreshShippingAddButton() {
        var container = document.querySelector('.shipping-options-container');
        var btn = document.getElementById('add-shipping-option');
        if (!container || !btn) {
            return;
        }
        var hide = container.querySelectorAll('.shipping-option-item').length >= +container.dataset.max;
        btn.style.display = hide ? 'none' : '';
        btn.setAttribute('aria-disabled', hide ? 'true' : 'false');
        btn.toggleAttribute('disabled', hide);
    }

    function syncRow(select, options) {
        updatePricePrefix(select);
        updateBadge(select);
        if (options && options.fillDefaults) {
            fillDefaults(select);
        }
    }

    document.addEventListener('change', function (e) {
        var t = e.target;
        if (!t.classList || !t.classList.contains('shipping-option-name-input')) {
            return;
        }
        syncRow(t, { fillDefaults: true });
    });

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.shipping-option-name-input').forEach(function (select) {
            // Préremplir si mode déjà choisi mais champs vides (rechargement / prototype)
            var card = select.closest('.shipping-option-card');
            if (select.value && card) {
                var desc = card.querySelector('.shipping-option-desc-input, textarea[id$="_description"]');
                var days = card.querySelector('input[id$="_estimatedDeliveryDays"]');
                var needsFill = (desc && !desc.value.trim()) || (days && !days.value);
                syncRow(select, { fillDefaults: !!needsFill });
            } else {
                syncRow(select, { fillDefaults: false });
            }
        });
        refreshShippingAddButton();
    });

    window.refreshShippingAddButton = refreshShippingAddButton;
})();
