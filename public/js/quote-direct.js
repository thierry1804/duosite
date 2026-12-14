/**
 * Commande directe : variantes, capture conditionnelle, estimation CNY→MGA.
 */
document.addEventListener('DOMContentLoaded', function() {
    const form = document.querySelector('#quoteForm');
    if (!form || form.dataset.requestMode !== 'direct') {
        return;
    }

    const estimateEl = document.querySelector('#quoteDirectEstimate');
    const estimateMga = document.querySelector('#quoteEstimateMga');
    const estimateMeta = document.querySelector('#quoteEstimateMeta');
    let rate = estimateEl && estimateEl.dataset.initialRate
        ? parseFloat(estimateEl.dataset.initialRate)
        : NaN;

    function isShortOrCode(value) {
        const v = (value || '').trim();
        if (!v) return false;
        if (!/^https?:\/\//i.test(v)) return true;
        try {
            const host = new URL(v).hostname.toLowerCase();
            const shorts = ['m.tb.cn', 's.tb.cn', 'e.tb.cn', 'a.tb.cn', 'qr.1688.com', 'qr.taobao.com'];
            if (shorts.some(function(h) { return host === h || host.endsWith('.' + h); })) {
                return true;
            }
        } catch (e) {
            return true;
        }
        if (/\/(s|share|qr)\//i.test(v)) return true;
        return v.length < 40;
    }

    function isKnownPlatform(value) {
        const v = (value || '').toLowerCase();
        return ['1688.com', 'taobao.com', 'tmall.com', 'pinduoduo.com', 'yangkeduo.com']
            .some(function(f) { return v.indexOf(f) !== -1; });
    }

    function refreshScreenshotRules(item) {
        const urlInput = item.querySelector('.quote-direct-url');
        const fileInput = item.querySelector('.quote-direct-screenshot, .form-control-file');
        const label = item.querySelector('.quote-screenshot-req-label');
        const hint = item.querySelector('.quote-direct-url-hint');
        if (!urlInput) return;
        const raw = urlInput.value;
        const needShot = isShortOrCode(raw);
        if (fileInput) {
            fileInput.required = needShot;
        }
        if (label) {
            label.textContent = __t(needShot ? '(obligatoire)' : '(recommandée)');
        }
        if (hint) {
            hint.hidden = !raw.trim() || isKnownPlatform(raw);
        }
    }

    function bindItem(item) {
        if (item.dataset.directHandlers === '1') {
            refreshScreenshotRules(item);
            return;
        }
        item.dataset.directHandlers = '1';

        const urlInput = item.querySelector('.quote-direct-url');
        if (urlInput) {
            urlInput.addEventListener('input', function() {
                refreshScreenshotRules(item);
                updateEstimate();
                if (typeof window.updateQuoteRecap === 'function') {
                    window.updateQuoteRecap();
                }
            });
            refreshScreenshotRules(item);
        }
        item.querySelectorAll('.quote-direct-price-cny, .quote-variant-qty').forEach(function(el) {
            el.addEventListener('input', updateEstimate);
        });
        const block = item.querySelector('.quote-direct-variants-block');
        if (block) {
            block.dataset.bound = '';
        }
        bindVariantsBlock(block);
    }

    window.initDirectQuoteItem = bindItem;

    function bindVariantsBlock(block) {
        if (!block || block.dataset.bound === '1') return;
        block.dataset.bound = '1';
        const addBtn = block.querySelector('.add-variant');
        if (addBtn) {
            addBtn.addEventListener('click', function() {
                const rows = block.querySelectorAll('.quote-variant-row');
                if (!rows.length) return;
                const index = parseInt(block.dataset.index, 10) || rows.length;
                const clone = rows[0].cloneNode(true);
                clone.querySelectorAll('input, select, textarea').forEach(function(input) {
                    if (input.name) {
                        input.name = input.name.replace(/\[variants\]\[\d+\]/, '[variants][' + index + ']');
                    }
                    if (input.id) {
                        const newId = input.id.replace(/_variants_\d+_/, '_variants_' + index + '_');
                        const labels = clone.querySelectorAll('label[for="' + input.id + '"]');
                        input.id = newId;
                        labels.forEach(function(l) { l.setAttribute('for', newId); });
                    }
                    if (input.classList.contains('quote-variant-qty')) {
                        input.value = '1';
                    } else {
                        input.value = '';
                    }
                });
                block.insertBefore(clone, addBtn);
                block.dataset.index = String(index + 1);
                clone.querySelectorAll('.quote-variant-qty').forEach(function(el) {
                    el.addEventListener('input', updateEstimate);
                });
                updateEstimate();
            });
        }
        block.addEventListener('click', function(e) {
            const btn = e.target.closest('.remove-variant');
            if (!btn) return;
            const rows = block.querySelectorAll('.quote-variant-row');
            if (rows.length <= 1) {
                alert(__t('Au moins une variante est requise.'));
                return;
            }
            const row = btn.closest('.quote-variant-row');
            if (row) row.remove();
            updateEstimate();
        });
    }

    function fmtMga(n) {
        return Math.max(0, Math.round(n)).toLocaleString('fr-FR') + ' Ar';
    }

    function computeGoodsCny() {
        let total = 0;
        document.querySelectorAll('.quote-item-direct').forEach(function(item) {
            const priceInput = item.querySelector('.quote-direct-price-cny');
            const unit = priceInput ? parseFloat(priceInput.value) : NaN;
            if (!unit || unit <= 0) return;
            let qty = 0;
            item.querySelectorAll('.quote-variant-qty').forEach(function(q) {
                qty += parseInt(q.value, 10) || 0;
            });
            total += unit * qty;
        });
        return total;
    }

    function updateEstimate() {
        if (!estimateMga) return;
        const goods = computeGoodsCny();
        if (!rate || isNaN(rate)) {
            estimateMga.textContent = __t('Estimation indisponible');
            if (estimateMeta) {
                estimateMeta.textContent = __t('Taux de change temporairement indisponible. Vous pouvez quand même envoyer la demande.');
            }
            return;
        }
        if (goods <= 0) {
            estimateMga.textContent = '—';
            if (estimateMeta) {
                estimateMeta.textContent = __t('Saisissez un prix en yuans et des quantités pour estimer. Commission et transport à valider.');
            }
            return;
        }
        estimateMga.textContent = '≈ ' + fmtMga(goods * rate) + ' (marchandises)';
        if (estimateMeta) {
            estimateMeta.textContent = __t('Taux indicatif ¥→Ar : {1}. Commission et transport exclus.').replace('{1}', rate.toLocaleString('fr-FR', { maximumFractionDigits: 2 }));
        }
    }

    function loadRate() {
        const url = form.dataset.rateUrl;
        if (!url) {
            updateEstimate();
            return;
        }
        fetch(url, { headers: { Accept: 'application/json' } })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data && data.rate) {
                    rate = parseFloat(data.rate);
                }
                updateEstimate();
            })
            .catch(function() {
                updateEstimate();
            });
    }

    document.querySelectorAll('.quote-item-direct').forEach(bindItem);

    const itemsWrapper = document.querySelector('.quote-items-wrapper');
    if (itemsWrapper) {
        const observer = new MutationObserver(function(mutations) {
            mutations.forEach(function(mutation) {
                mutation.addedNodes.forEach(function(node) {
                    if (node.nodeType !== 1) return;
                    const items = node.classList && node.classList.contains('quote-item-direct')
                        ? [node]
                        : node.querySelectorAll ? node.querySelectorAll('.quote-item-direct') : [];
                    items.forEach(bindItem);
                });
            });
        });
        observer.observe(itemsWrapper, { childList: true, subtree: false });
    }

    loadRate();
});
