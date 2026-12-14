/* Correction des textes au clic. Chargé pour les admins seulement. */
(function () {
    const bar = document.getElementById('i18nBar');
    if (!bar) return;

    const editing = document.cookie.split('; ').includes('i18n_edit=1');
    const dataNode = document.getElementById('i18nData');
    const data = dataNode ? JSON.parse(dataNode.textContent) : {};

    const el = (tag, attrs, ...children) => {
        const node = document.createElement(tag);
        Object.entries(attrs || {}).forEach(([k, v]) => k.startsWith('on') ? node.addEventListener(k.slice(2), v) : node.setAttribute(k, v));
        node.append(...children);
        return node;
    };

    bar.append(el('button', {
        type: 'button', class: 'i18n-btn', 'aria-pressed': editing,
        onclick: () => {
            document.cookie = 'i18n_edit=' + (editing ? '0' : '1') + '; path=/; max-age=' + (editing ? 0 : 28800) + '; SameSite=Lax';
            location.reload();
        }
    }, editing ? 'Terminer la correction' : 'Modifier les textes'));

    if (!editing) return;

    document.body.classList.add('i18n-on');

    const panel = el('aside', { class: 'i18n-panel', translate: 'no', hidden: '', 'aria-label': 'Correction des textes' });
    document.body.append(panel);

    const open = (title, hashes) => {
        const list = el('div', { class: 'i18n-list' });
        hashes.filter(h => data[h]).forEach(h => list.append(form(data[h])));
        panel.replaceChildren(el('header', {}, el('strong', {}, title),
            el('button', { type: 'button', 'aria-label': 'Fermer', onclick: () => panel.hidden = true }, '×')), list);
        panel.hidden = false;
    };

    const form = entry => {
        const status = el('p', { role: 'status' });
        const fields = {};
        ['fr', 'mg'].forEach(locale => {
            fields[locale] = el('textarea', { rows: 3 });
            fields[locale].value = entry[locale];
        });

        const send = async body => {
            status.textContent = 'Enregistrement…';
            try {
                const response = await fetch(bar.dataset.save, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': bar.dataset.token },
                    body: JSON.stringify(Object.assign({ source: entry.source }, body))
                });
                const result = await response.json();
                if (!response.ok) throw new Error(result.error);
                location.reload();
            } catch (error) {
                status.textContent = error.message || 'Enregistrement impossible.';
            }
        };

        return el('form', { onsubmit: e => { e.preventDefault(); send({ fr: fields.fr.value, mg: fields.mg.value }); } },
            el('p', { class: 'i18n-source' }, entry.source),
            el('label', {}, 'Français', fields.fr),
            el('label', {}, 'Malagasy', fields.mg),
            el('div', {},
                el('button', { type: 'submit', class: 'i18n-btn' }, 'Enregistrer'),
                el('button', { type: 'button', class: 'i18n-link', onclick: () => send({ revert: true }) }, "Revenir à l'original")),
            status);
    };

    // Textes sans élément cliquable : onglet, description, listes déroulantes, JavaScript
    const shown = new Set();
    document.querySelectorAll('body [data-i18n]:not(option)').forEach(n => n.dataset.i18n.split(' ').forEach(h => shown.add(h)));
    const others = Object.keys(data).filter(h => !shown.has(h) || data[h].script);

    bar.append(
        el('button', { type: 'button', class: 'i18n-btn i18n-alt', onclick: () => open('Autres textes de cette page', others) }, 'Autres textes (' + others.length + ')'),
        el('a', { class: 'i18n-btn i18n-alt', href: bar.dataset.list }, 'Tous les textes'),
        el('span', { class: 'i18n-help' }, 'Cliquez un texte souligné. Alt + clic pour suivre un lien.'));

    // Phase de capture : passe avant les liens, boutons et menus de la page
    document.addEventListener('click', e => {
        if (e.altKey || e.target.closest('#i18nBar, .i18n-panel')) return;
        const target = e.target.closest('[data-i18n]');
        if (!target) return;
        e.preventDefault();
        e.stopPropagation();
        open('Corriger ce texte', target.dataset.i18n.split(' '));
    }, true);
})();
