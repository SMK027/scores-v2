// Recherche globale (palette de commandes) : Ctrl+K / Cmd+K ou bouton de la barre.
//
// - Sans saisie : éléments récents, actions et pages de l'espace courant, navigation.
// - Avec saisie : pages et actions filtrées localement, puis données de tous les
//   espaces de l'utilisateur via data-search-url (comptes utilisateurs pour le personnel).
// - Clavier : ↑ ↓ (ou Ctrl+N / Ctrl+P), Entrée, Ctrl/Cmd+Entrée (nouvel onglet), Échap.
// Tous les libellés sont insérés comme du texte.

import { normalize } from './data-table.js';

const RECENT_KEY = 'scores.cmdk.recent';
const RECENT_MAX = 5;
const DELAY = 150;

const root = document.getElementById('commandPalette');
const trigger = document.getElementById('cmdkTrigger');

function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
}

function highlight(label, terms) {
    const frag = document.createDocumentFragment();
    const plain = label.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    if (!terms.length || plain.length !== label.length) { frag.append(label); return frag; }
    const marks = new Array(label.length).fill(false);
    for (const t of terms) {
        let at = -1;
        while ((at = plain.indexOf(t, at + 1)) !== -1) for (let i = at; i < at + t.length; i++) marks[i] = true;
    }
    let i = 0;
    while (i < label.length) {
        let j = i;
        while (j < label.length && marks[j] === marks[i]) j++;
        const chunk = label.slice(i, j);
        frag.append(marks[i] ? el('mark', '', chunk) : chunk);
        i = j;
    }
    return frag;
}

function readRecent() {
    try { return JSON.parse(localStorage.getItem(RECENT_KEY) || '[]').filter((r) => r && r.url && r.label); } catch { return []; }
}

function pushRecent(item) {
    const entry = { label: item.label, hint: item.hint || '', url: item.url, icon: item.icon || '' };
    const list = [entry, ...readRecent().filter((r) => r.url !== entry.url)].slice(0, RECENT_MAX);
    try { localStorage.setItem(RECENT_KEY, JSON.stringify(list)); } catch { /* stockage indisponible */ }
}

if (root) {
    const input = root.querySelector('.cmdk-input');
    const list = root.querySelector('.cmdk-list');
    const status = root.querySelector('#cmdkStatus');
    const searchUrl = root.dataset.searchUrl;
    let commands = [];
    try { commands = JSON.parse(root.dataset.commands || '[]'); } catch { commands = []; }
    for (const c of commands) c.search = normalize(`${c.label} ${c.keywords || ''} ${c.group}`);

    const isMac = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);
    document.querySelectorAll('[data-cmdk-shortcut]').forEach((k) => { k.textContent = isMac ? '⌘ K' : 'Ctrl K'; });

    let items = [];       // éléments sélectionnables affichés, dans l'ordre
    let active = -1;
    let remoteGroups = [];
    let remoteQuery = '';
    let loading = false;
    let timer = 0;
    let controller = null;
    let returnFocus = null;

    const terms = () => normalize(input.value).split(' ').filter(Boolean);

    function localMatches(ts) {
        if (!ts.length) return [];
        return commands
            .map((c, i) => ({ c, i, s: ts.every((t) => c.search.includes(t)) ? (normalize(c.label).startsWith(ts[0]) ? 2 : 1) : 0 }))
            .filter((r) => r.s > 0)
            .sort((a, b) => b.s - a.s || a.i - b.i)
            .slice(0, 8)
            .map((r) => ({ ...r.c, hint: r.c.group }));
    }

    function groupsForEmpty() {
        const groups = [];
        const recent = readRecent();
        if (recent.length) groups.push({ label: 'Récents', items: recent });
        const byGroup = new Map();
        for (const c of commands) {
            if (!byGroup.has(c.group)) byGroup.set(c.group, []);
            byGroup.get(c.group).push(c);
        }
        for (const [label, groupItems] of byGroup) groups.push({ label, items: groupItems });
        return groups;
    }

    function render() {
        const ts = terms();
        let groups;
        if (!ts.length) {
            groups = groupsForEmpty();
        } else {
            groups = [];
            const local = localMatches(ts);
            if (local.length) groups.push({ label: 'Pages et actions', items: local });
            if (remoteQuery === input.value.trim()) for (const g of remoteGroups) groups.push(g);
        }

        list.replaceChildren();
        items = [];
        groups.forEach((g, gi) => {
            const section = el('div', 'cmdk-group');
            section.setAttribute('role', 'group');
            const headId = `cmdk-g-${gi}`;
            const head = el('div', 'cmdk-group-label', g.label);
            head.id = headId;
            section.setAttribute('aria-labelledby', headId);
            section.append(head);
            for (const item of g.items) {
                const index = items.length;
                const option = el('a', 'cmdk-item');
                option.id = `cmdk-opt-${index}`;
                option.href = item.url;
                option.tabIndex = -1;
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');
                option.dataset.index = String(index);
                if (item.icon) option.append(el('span', 'cmdk-item-icon', item.icon));
                const label = el('span', 'cmdk-item-label');
                label.append(highlight(String(item.label), ts));
                option.append(label);
                if (item.hint) option.append(el('span', 'cmdk-item-hint', String(item.hint)));
                section.append(option);
                items.push({ ...item, node: option });
            }
            list.append(section);
        });

        if (!items.length) {
            let text = 'Aucun résultat.';
            if (ts.length && input.value.trim().length < 2) text = 'Tapez au moins 2 caractères pour chercher dans vos espaces.';
            else if (loading) text = 'Recherche…';
            list.append(el('p', 'cmdk-empty', text));
        } else if (loading) {
            list.append(el('p', 'cmdk-loading', 'Recherche dans vos espaces…'));
        }

        setActive(items.length ? 0 : -1);
        if (ts.length && !loading) status.textContent = `${items.length} résultat${items.length > 1 ? 's' : ''}`;
    }

    function setActive(index) {
        if (items[active]) items[active].node.setAttribute('aria-selected', 'false');
        active = index;
        if (index < 0 || !items[index]) { input.removeAttribute('aria-activedescendant'); return; }
        const node = items[index].node;
        node.setAttribute('aria-selected', 'true');
        input.setAttribute('aria-activedescendant', node.id);
        node.scrollIntoView({ block: 'nearest' });
    }

    function move(step) {
        if (!items.length) return;
        setActive((active + step + items.length) % items.length);
    }

    function go(index, newTab) {
        const item = items[index];
        if (!item) return;
        pushRecent(item);
        if (newTab) { window.open(item.url, '_blank', 'noopener'); return; }
        close(false);
        window.location.assign(item.url);
    }

    function fetchRemote() {
        clearTimeout(timer);
        const q = input.value.trim();
        if (q.length < 2 || !searchUrl) {
            if (controller) controller.abort();
            loading = false; remoteGroups = []; remoteQuery = q;
            return;
        }
        loading = true;
        timer = setTimeout(async () => {
            if (controller) controller.abort();
            controller = new AbortController();
            try {
                const url = new URL(searchUrl, window.location.origin);
                url.searchParams.set('q', q);
                const res = await fetch(url, { signal: controller.signal, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                const data = res.ok ? await res.json() : { groups: [] };
                if (input.value.trim() !== q) return;
                remoteGroups = (data.groups || []).map((g) => ({ label: String(g.label), items: (g.items || []).filter((i) => i && typeof i.url === 'string' && i.url.startsWith('/')) }));
                remoteQuery = q;
                loading = false;
                render();
            } catch (e) {
                if (e.name === 'AbortError') return;
                loading = false;
                remoteGroups = [];
                remoteQuery = q;
                render();
            }
        }, DELAY);
    }

    function open() {
        if (!root.hidden) return;
        returnFocus = document.activeElement;
        root.hidden = false;
        document.documentElement.classList.add('cmdk-open');
        if (trigger) trigger.setAttribute('aria-expanded', 'true');
        input.value = '';
        remoteGroups = [];
        remoteQuery = '';
        render();
        input.focus();
    }

    function close(restore = true) {
        if (root.hidden) return;
        root.hidden = true;
        document.documentElement.classList.remove('cmdk-open');
        if (trigger) trigger.setAttribute('aria-expanded', 'false');
        clearTimeout(timer);
        if (controller) controller.abort();
        if (restore && returnFocus && typeof returnFocus.focus === 'function') returnFocus.focus();
    }

    input.addEventListener('input', () => { fetchRemote(); render(); });

    input.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowDown' || (e.ctrlKey && e.key === 'n')) { e.preventDefault(); move(1); }
        else if (e.key === 'ArrowUp' || (e.ctrlKey && e.key === 'p')) { e.preventDefault(); move(-1); }
        else if (e.key === 'PageDown') { e.preventDefault(); setActive(Math.min(items.length - 1, active + 5)); }
        else if (e.key === 'PageUp') { e.preventDefault(); setActive(Math.max(0, active - 5)); }
        else if (e.key === 'Enter') { e.preventDefault(); go(active, e.ctrlKey || e.metaKey); }
        else if (e.key === 'Tab') { e.preventDefault(); move(e.shiftKey ? -1 : 1); }
    });

    list.addEventListener('mousemove', (e) => {
        const option = e.target.closest('.cmdk-item');
        if (option && +option.dataset.index !== active) setActive(+option.dataset.index);
    });
    list.addEventListener('click', (e) => {
        const option = e.target.closest('.cmdk-item');
        if (!option) return;
        // Clic molette / Ctrl+clic : comportement natif du lien (nouvel onglet).
        if (e.ctrlKey || e.metaKey || e.shiftKey || e.button === 1) { pushRecent(items[+option.dataset.index]); return; }
        e.preventDefault();
        go(+option.dataset.index, false);
    });
    list.addEventListener('mousedown', (e) => { if (e.target.closest('.cmdk-item')) e.preventDefault(); });

    root.addEventListener('click', (e) => { if (e.target.closest('[data-cmdk-close]')) close(); });
    root.addEventListener('keydown', (e) => { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); } });

    if (trigger) {
        trigger.setAttribute('aria-expanded', 'false');
        trigger.addEventListener('click', () => (root.hidden ? open() : close()));
    }

    // Raccourci global, y compris depuis un champ de saisie.
    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey && (e.key === 'k' || e.key === 'K')) {
            e.preventDefault();
            if (root.hidden) open(); else close();
        }
    });

    // Retour arrière du navigateur (bfcache) : la palette ne doit pas rester ouverte.
    window.addEventListener('pageshow', () => close(false));
}
