document.addEventListener('DOMContentLoaded', function () {
    if (window.lucide) {
        lucide.createIcons();
    }

    const sidebar = document.querySelector('.admin-sidebar');
    const content = document.querySelector('.admin-content');
    const toggle = document.getElementById('sidebarCollapse');
    const backdrop = document.getElementById('adminSidebarBackdrop');
    const isMobile = function () {
        return window.matchMedia('(max-width: 768px)').matches;
    };

    function setMobileMenu(open) {
        sidebar.classList.toggle('active', open);
        document.body.classList.toggle('admin-sidebar-open', open);
        backdrop.setAttribute('aria-hidden', open ? 'false' : 'true');
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    if (sidebar && content && toggle && backdrop) {
        toggle.setAttribute('aria-controls', 'admin-sidebar');
        if (localStorage.getItem('admin_sidebar_collapsed_v2') === 'true') {
            sidebar.classList.add('collapsed');
            content.classList.add('expanded');
        }
        toggle.addEventListener('click', function () {
            if (isMobile()) {
                setMobileMenu(!sidebar.classList.contains('active'));
                return;
            }
            const collapsed = sidebar.classList.toggle('collapsed');
            content.classList.toggle('expanded', collapsed);
            localStorage.setItem('admin_sidebar_collapsed_v2', collapsed ? 'true' : 'false');
        });
        backdrop.addEventListener('click', function () {
            setMobileMenu(false);
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && sidebar.classList.contains('active')) {
                setMobileMenu(false);
            }
        });
        window.addEventListener('resize', function () {
            if (!isMobile() && sidebar.classList.contains('active')) {
                setMobileMenu(false);
            }
        });
    }

    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
        bootstrap.Tooltip.getOrCreateInstance(el);
    });

    /* Listes empilées sur mobile : chaque cellule reprend le titre de sa colonne. */
    document.querySelectorAll('table.stack').forEach(function (table) {
        const heads = Array.from(table.querySelectorAll('thead th'), function (th) {
            return th.textContent.trim();
        });
        table.querySelectorAll('tbody tr').forEach(function (row) {
            Array.from(row.cells).forEach(function (cell, index) {
                if (cell.colSpan > 1) {
                    return;
                }
                const text = cell.textContent.trim();
                if ((text === '' || text === '-' || text === '—') && !cell.querySelector('img, input, a, button')) {
                    cell.classList.add('m-hide');
                } else if (heads[index]) {
                    cell.dataset.label = heads[index];
                }
            });
        });
    });

    /* Thème */
    const themeToggle = document.getElementById('themeToggle');
    function paintThemeLabel() {
        const label = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'Mode clair' : 'Mode sombre';
        themeToggle.setAttribute('aria-label', label);
        themeToggle.title = label;
    }
    if (themeToggle) {
        paintThemeLabel();
        themeToggle.addEventListener('click', function () {
            const dark = document.documentElement.getAttribute('data-bs-theme') !== 'dark';
            document.documentElement.setAttribute('data-bs-theme', dark ? 'dark' : 'light');
            localStorage.setItem('admin_theme', dark ? 'dark' : 'light');
            paintThemeLabel();
        });
    }

    /* Recherche Ctrl K */
    const palette = document.getElementById('palette');
    const input = document.getElementById('paletteInput');
    const searchLink = palette && palette.querySelector('[data-search-quotes]');
    let picked = 0;

    const plain = function (text) {
        return text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    };

    function visibleResults() {
        return Array.from(palette.querySelectorAll('#paletteResults a:not([hidden])'));
    }

    function paintPick() {
        const results = visibleResults();
        picked = Math.max(0, Math.min(picked, results.length - 1));
        palette.querySelectorAll('#paletteResults a').forEach(function (a) {
            a.classList.remove('is-picked');
        });
        if (results[picked]) {
            results[picked].classList.add('is-picked');
            results[picked].scrollIntoView({ block: 'nearest' });
        }
    }

    function filterPalette() {
        const query = input.value.trim();
        palette.querySelectorAll('[data-screen]').forEach(function (a) {
            a.hidden = !plain(a.textContent).includes(plain(query));
        });
        searchLink.hidden = query === '';
        searchLink.href = searchLink.dataset.searchQuotes + '?q=' + encodeURIComponent(query);
        searchLink.querySelector('em').textContent = 'Chercher « ' + query + ' » dans les devis';
        picked = 0;
        paintPick();
    }

    function openPalette() {
        if (!palette.open) {
            input.value = '';
            filterPalette();
            palette.showModal();
        }
    }

    if (palette && input) {
        document.querySelectorAll('[data-palette-open]').forEach(function (button) {
            button.addEventListener('click', openPalette);
        });
        input.addEventListener('input', filterPalette);
        palette.addEventListener('click', function (e) {
            if (e.target === palette) {
                palette.close();
            }
        });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                picked += e.key === 'ArrowDown' ? 1 : -1;
                paintPick();
            } else if (e.key === 'Enter') {
                e.preventDefault();
                const results = visibleResults();
                if (results[picked]) {
                    results[picked].click();
                }
            }
        });
        document.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                openPalette();
            }
        });
    }

    /* Filtre instantané des listes */
    document.querySelectorAll('[data-filter-table]').forEach(function (field) {
        const table = document.getElementById(field.dataset.filterTable);
        field.addEventListener('input', function () {
            const query = plain(field.value.trim());
            table.querySelectorAll('tbody tr').forEach(function (row) {
                row.hidden = !plain(row.textContent).includes(query);
            });
        });
    });

    /* Tableau de bord : sélection, aperçu, filtres (étape, type, texte), groupes repliables */
    const board = document.querySelector('.board');
    if (!board) {
        return;
    }
    const rows = Array.from(board.querySelectorAll('tr[data-dossier]'));
    const stageButtons = Array.from(board.querySelectorAll('button[data-stage]'));
    const typeButtons = Array.from(board.querySelectorAll('button[data-type-filter]'));
    const search = document.getElementById('boardSearch');
    const empty = document.getElementById('boardEmpty');
    const wide = window.matchMedia('(min-width: 1151px)');
    let selected = null;
    let stage = null;
    let type = '';

    const shownRows = function () {
        return rows.filter(function (row) {
            return !row.hidden && !row.closest('tbody').classList.contains('is-folded');
        });
    };

    function select(row) {
        selected = row;
        rows.forEach(function (other) {
            other.classList.toggle('is-selected', other === row);
        });
        board.querySelectorAll('[data-peek]').forEach(function (panel) {
            panel.hidden = !row || panel.dataset.peek !== row.dataset.dossier;
        });
    }

    function keepSelection() {
        const list = shownRows();
        select(list.includes(selected) ? selected : list[0] || null);
    }

    function applyFilters() {
        const query = plain(search ? search.value.trim() : '');
        rows.forEach(function (row) {
            row.hidden = (stage !== null && row.dataset.stage !== stage)
                || (type !== '' && row.dataset.type !== type)
                || (query !== '' && !plain(row.textContent).includes(query));
        });
        board.querySelectorAll('tbody').forEach(function (body) {
            const count = body.querySelectorAll('tr[data-dossier]:not([hidden])').length;
            body.hidden = count === 0;
            body.querySelector('.grp__count').textContent = count;
        });
        empty.hidden = rows.some(function (row) {
            return !row.hidden;
        });
        keepSelection();
    }

    stageButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            stage = stage === button.dataset.stage ? null : button.dataset.stage;
            stageButtons.forEach(function (other) {
                other.setAttribute('aria-pressed', other.dataset.stage === stage ? 'true' : 'false');
            });
            applyFilters();
        });
    });

    typeButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            type = button.dataset.typeFilter;
            typeButtons.forEach(function (other) {
                other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
            });
            applyFilters();
        });
    });

    if (search) {
        search.addEventListener('input', applyFilters);
    }

    board.querySelectorAll('.grp button').forEach(function (button) {
        button.addEventListener('click', function () {
            const folded = button.closest('tbody').classList.toggle('is-folded');
            button.setAttribute('aria-expanded', folded ? 'false' : 'true');
            keepSelection();
        });
    });

    rows.forEach(function (row) {
        row.addEventListener('click', function (e) {
            if (e.target.closest('a')) {
                return;
            }
            if (wide.matches) {
                select(row);
            } else {
                window.location.href = row.dataset.url;
            }
        });
        row.addEventListener('dblclick', function () {
            window.location.href = row.dataset.url;
        });
    });

    document.addEventListener('keydown', function (e) {
        if (e.ctrlKey || e.metaKey || e.altKey || (palette && palette.open)
            || e.target.closest('input, textarea, select, button, a')) {
            return;
        }
        const list = shownRows();
        if ((e.key === 'j' || e.key === 'k') && list.length) {
            const next = list.indexOf(selected) + (e.key === 'j' ? 1 : -1);
            select(list[Math.max(0, Math.min(list.length - 1, next))]);
            selected.scrollIntoView({ block: 'nearest' });
        } else if (e.key === 'Enter' && selected) {
            window.location.href = selected.dataset.url;
        }
    });

    select(shownRows()[0] || null);
});
