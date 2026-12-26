// Tableaux de données : filtre rapide, bascule de densité, colonnes numériques.
//
// - Tout .table-responsive > table.table d'au moins MIN_ROWS lignes reçoit une
//   barre d'outils (champ de filtre, compteur, densité). data-table-toolbar="on"
//   la force sur un petit tableau, data-table-toolbar="off" la retire.
//   data-table-filter-placeholder / data-table-filter-label personnalisent le champ,
//   data-table-filter-from="q" le préremplit depuis ce paramètre d'URL.
// - Les tableaux de saisie (champs dans le corps) ne sont pas filtrés.
// - Les colonnes dont toutes les cellules sont des nombres sont alignées à droite.
// - La densité (confortable / compacte) est globale et mémorisée dans le navigateur.

const MIN_ROWS = 10;
const DENSITY_KEY = 'scores.density';

export function normalize(text) {
    return (text || '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/\s+/g, ' ')
        .trim();
}

function readDensity() {
    try { return localStorage.getItem(DENSITY_KEY) === 'compact' ? 'compact' : 'comfortable'; } catch { return 'comfortable'; }
}

function applyDensity(value) {
    if (value === 'compact') document.documentElement.dataset.density = 'compact';
    else delete document.documentElement.dataset.density;
    try { localStorage.setItem(DENSITY_KEY, value); } catch { /* stockage indisponible */ }
    document.querySelectorAll('.density-toggle button').forEach((b) => {
        b.setAttribute('aria-pressed', String(b.dataset.density === value));
    });
}

const NUMERIC = /^[-+−]?\s?\d[\d\s.,]*\s?(%|pts?|points?)?$/i;

function markNumericColumns(table) {
    const head = table.tHead && table.tHead.rows[0];
    const body = table.tBodies[0];
    if (!head || !body || !body.rows.length) return;
    const cols = head.cells.length;
    for (let c = 0; c < cols; c++) {
        let seen = 0;
        let numeric = true;
        for (const row of body.rows) {
            const cell = row.cells[c];
            if (!cell || cell.colSpan > 1) continue;
            const text = cell.textContent.trim();
            if (text === '' || text === '-' || text === '—') continue;
            seen++;
            if (!NUMERIC.test(text) || cell.querySelector('input, select, textarea, button')) { numeric = false; break; }
        }
        if (numeric && seen > 0) {
            head.cells[c].classList.add('num');
            for (const row of body.rows) if (row.cells[c] && row.cells[c].colSpan === 1) row.cells[c].classList.add('num');
        }
    }
}

let uid = 0;

function buildToolbar(wrapper, table) {
    const body = table.tBodies[0];
    const rows = Array.from(body.rows).filter((r) => !(r.cells.length === 1 && r.cells[0].colSpan > 1));
    const index = rows.map((r) => normalize(r.textContent));
    const id = 'table-filter-' + (++uid);

    const bar = document.createElement('div');
    bar.className = 'table-toolbar';

    const label = document.createElement('label');
    label.className = 'sr-only';
    label.htmlFor = id;
    label.textContent = wrapper.dataset.tableFilterLabel || 'Filtrer le tableau';

    const input = document.createElement('input');
    input.type = 'search';
    input.id = id;
    input.className = 'form-control input-search table-filter';
    input.placeholder = wrapper.dataset.tableFilterPlaceholder || ('Filtrer ' + rows.length + ' lignes…');
    input.autocomplete = 'off';

    const count = document.createElement('span');
    count.className = 'table-count';
    count.setAttribute('aria-live', 'polite');

    const empty = document.createElement('div');
    empty.className = 'table-empty-filter';
    empty.textContent = 'Aucune ligne ne correspond au filtre.';
    empty.hidden = true;

    const density = document.createElement('div');
    density.className = 'density-toggle table-density';
    density.setAttribute('role', 'group');
    density.setAttribute('aria-label', 'Densité des tableaux');
    for (const [value, text] of [['comfortable', 'Confortable'], ['compact', 'Compact']]) {
        const b = document.createElement('button');
        b.type = 'button';
        b.dataset.density = value;
        b.textContent = text;
        b.setAttribute('aria-pressed', String(readDensity() === value));
        b.addEventListener('click', () => applyDensity(value));
        density.appendChild(b);
    }

    const update = () => {
        const terms = normalize(input.value).split(' ').filter(Boolean);
        let shown = 0;
        rows.forEach((row, i) => {
            const match = terms.every((t) => index[i].includes(t));
            row.hidden = !match;
            if (match) shown++;
        });
        count.textContent = terms.length ? shown + ' / ' + rows.length : '';
        empty.hidden = shown !== 0;
    };

    let timer;
    input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(update, 80); });
    input.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && input.value) { e.preventDefault(); input.value = ''; update(); }
    });

    bar.append(label, input, count, density);

    // Filtre prérempli depuis l'URL (ex. ?q=Alice, lien de la recherche globale).
    const param = wrapper.dataset.tableFilterFrom;
    const initial = param ? new URLSearchParams(window.location.search).get(param) : null;
    if (initial) { input.value = initial; setTimeout(update); }
    wrapper.before(bar);
    wrapper.after(empty);
}

export function enhanceTables(root = document) {
    root.querySelectorAll('.table-responsive').forEach((wrapper) => {
        if (wrapper.dataset.enhanced) return;
        const table = wrapper.querySelector('table.table');
        if (!table || !table.tBodies[0]) return;
        wrapper.dataset.enhanced = '1';
        markNumericColumns(table);

        const mode = wrapper.dataset.tableToolbar || table.dataset.tableToolbar;
        if (mode === 'off') return;
        if (table.tBodies[0].querySelector('input:not([type="hidden"]), select, textarea')) return;
        if (mode !== 'on' && table.tBodies[0].rows.length < MIN_ROWS) return;
        buildToolbar(wrapper, table);
    });
}

// Raccourci « / » : place le curseur dans le premier filtre de la page.
document.addEventListener('keydown', (e) => {
    if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
    const t = e.target;
    if (t.closest('input, textarea, select, [contenteditable="true"]')) return;
    const filter = document.querySelector('.table-filter');
    if (filter) { e.preventDefault(); filter.focus(); }
});

if (typeof document !== 'undefined') {
    applyDensity(readDensity());
    enhanceTables();
}
