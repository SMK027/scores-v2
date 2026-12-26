// Auto-complétion accessible (motif ARIA « combobox » avec liste filtrable).
//
// Deux usages :
//
// 1. <select data-combobox> (simple ou multiple)
//    Le <select> reste dans le formulaire : c'est lui qui est envoyé et validé
//    (required compris). Il est masqué visuellement et remplacé par un champ
//    de recherche. Une <option value=""> sert de texte indicatif et, si le
//    champ n'est pas obligatoire, de choix « aucun » proposé en tête de liste.
//    Sur une option : disabled, data-hint (texte secondaire), data-badge.
//    Sur le <select> : data-autosubmit (envoie le formulaire au choix),
//    data-combobox-url (complète les options par une recherche serveur).
//    En mode multiple, les choix s'affichent en étiquettes retirables.
//
// 2. <input type="text" data-suggest-url="/url">
//    Champ libre avec suggestions venues du serveur (réponse JSON :
//    [{ "value": "...", "label": "...", "hint": "..." }]).
//
// Les libellés sont toujours insérés comme du texte (jamais en HTML).

import { normalize } from './data-table.js';

const RENDER_LIMIT = 80;
const REMOTE_DELAY = 200;
let uid = 0;

function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
}

// Libellé avec les termes recherchés surlignés (nœuds texte + <mark>).
function highlighted(label, terms) {
    const frag = document.createDocumentFragment();
    if (!terms.length) { frag.append(label); return frag; }
    // Sans accents, même longueur que le libellé : les positions concordent.
    // Sinon (caractères décomposés en plusieurs), on affiche le texte brut.
    const plain = label.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    if (plain.length !== label.length) { frag.append(label); return frag; }
    const marks = new Array(label.length).fill(false);
    for (const t of terms) {
        let from = 0;
        let at;
        while ((at = plain.indexOf(t, from)) !== -1) {
            for (let i = at; i < at + t.length; i++) marks[i] = true;
            from = at + t.length;
        }
    }
    let i = 0;
    while (i < label.length) {
        const on = marks[i];
        let j = i;
        while (j < label.length && marks[j] === on) j++;
        const chunk = label.slice(i, j);
        if (on) frag.append(el('mark', '', chunk)); else frag.append(chunk);
        i = j;
    }
    return frag;
}

function score(item, terms) {
    if (!terms.length) return 0;
    const hay = item.search;
    for (const t of terms) if (!hay.includes(t)) return -1;
    const first = terms[0];
    if (item.norm.startsWith(first)) return 3;
    if (item.norm.includes(' ' + first)) return 2;
    return 1;
}

class Combobox {
    constructor(source) {
        this.source = source;
        this.isSelect = source.tagName === 'SELECT';
        this.multiple = this.isSelect && source.multiple;
        this.url = source.dataset.comboboxUrl || source.dataset.suggestUrl || '';
        this.id = 'cb-' + (++uid);
        this.active = -1;
        this.visible = [];
        this.remoteItems = [];
        this.remoteSeq = 0;
        this.build();
        this.bind();
        this.syncFromSource();
    }

    // --- Données -------------------------------------------------------

    items() {
        if (!this.isSelect) return this.remoteItems;
        const out = [];
        for (const opt of this.source.options) {
            if (opt.value === '') continue;
            const label = (opt.dataset.label || opt.textContent).replace(/\s+/g, ' ').trim();
            const hint = opt.dataset.hint || '';
            out.push({
                value: opt.value,
                label,
                hint,
                badge: opt.dataset.badge || '',
                disabled: opt.disabled,
                selected: opt.selected,
                option: opt,
                norm: normalize(label),
                search: normalize(label + ' ' + hint),
            });
        }
        return out;
    }

    placeholderOption() {
        if (!this.isSelect) return null;
        for (const opt of this.source.options) if (opt.value === '') return opt;
        return null;
    }

    // --- Construction --------------------------------------------------

    build() {
        const s = this.source;
        const wrap = el('div', 'combobox' + (this.multiple ? ' combobox-multiple' : ''));
        this.wrap = wrap;

        const input = el('input', 'combobox-input');
        input.type = 'text';
        input.id = s.id ? s.id + '-search' : this.id + '-input';
        input.autocomplete = 'off';
        input.spellcheck = false;
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('aria-controls', this.id + '-list');
        if (s.disabled) input.disabled = true;
        this.input = input;

        const ph = this.placeholderOption();
        input.placeholder = s.dataset.placeholder || (ph ? ph.textContent.replace(/\s+/g, ' ').trim() : 'Rechercher…');

        // Le libellé de la page pointe désormais vers le champ de recherche.
        if (s.id) {
            const label = document.querySelector('label[for="' + CSS.escape(s.id) + '"]');
            if (label) { label.htmlFor = input.id; label.id = label.id || this.id + '-label'; }
        }
        const labelledBy = s.getAttribute('aria-labelledby');
        if (labelledBy) input.setAttribute('aria-labelledby', labelledBy);
        const ariaLabel = s.getAttribute('aria-label');
        if (ariaLabel) input.setAttribute('aria-label', ariaLabel);
        if (s.getAttribute('aria-invalid') === 'true') input.setAttribute('aria-invalid', 'true');
        if (s.getAttribute('aria-describedby')) input.setAttribute('aria-describedby', s.getAttribute('aria-describedby'));

        const field = el('div', 'combobox-field form-control');
        for (const c of s.classList) if (c !== 'form-control' && c !== 'w-auto') field.classList.add(c);
        if (s.classList.contains('w-auto')) wrap.classList.add('combobox-inline');
        this.field = field;

        if (this.multiple) {
            this.chips = el('div', 'combobox-chips');
            this.chips.setAttribute('role', 'list');
            this.chips.setAttribute('aria-label', 'Sélection');
            field.append(this.chips);
        }
        field.append(input);

        const toggle = el('button', 'combobox-toggle');
        toggle.type = 'button';
        toggle.tabIndex = -1;
        toggle.setAttribute('aria-label', 'Afficher les choix');
        this.toggle = toggle;
        field.append(toggle);

        const list = el('ul', 'combobox-list');
        list.id = this.id + '-list';
        list.setAttribute('role', 'listbox');
        if (this.multiple) list.setAttribute('aria-multiselectable', 'true');
        list.hidden = true;
        this.list = list;

        const status = el('div', 'sr-only');
        status.setAttribute('aria-live', 'polite');
        this.status = status;

        s.before(wrap);
        if (this.isSelect) {
            // Le <select> reste dans le formulaire, sous le champ, invisible.
            wrap.append(field, list, status, s);
            s.classList.add('combobox-native');
            s.tabIndex = -1;
            s.setAttribute('aria-hidden', 'true');
        } else {
            // Champ libre : l'input d'origine devient le champ de recherche.
            input.remove();
            this.input = s;
            if (s.getAttribute('style')) {
                wrap.style.cssText = s.style.cssText;
                s.removeAttribute('style');
                wrap.classList.add('combobox-inline');
            }
            s.classList.add('combobox-input');
            s.classList.remove('form-control');
            for (const [k, v] of [['role', 'combobox'], ['aria-autocomplete', 'list'], ['aria-expanded', 'false'], ['aria-controls', list.id], ['autocomplete', 'off']]) s.setAttribute(k, v);
            field.prepend(s);
            toggle.remove();
            wrap.append(field, list, status);
        }
    }

    bind() {
        const input = this.input;
        input.addEventListener('input', () => this.onInput());
        input.addEventListener('focus', () => { if (this.isSelect) input.select(); });
        input.addEventListener('click', () => this.open());
        input.addEventListener('keydown', (e) => this.onKey(e));
        input.addEventListener('blur', () => setTimeout(() => this.onBlur(), 120));
        this.toggle.addEventListener('mousedown', (e) => {
            e.preventDefault();
            if (this.list.hidden) { input.focus(); this.open(true); } else this.close();
        });
        this.list.addEventListener('mousedown', (e) => e.preventDefault());
        this.list.addEventListener('click', (e) => {
            const li = e.target.closest('[role="option"]');
            if (li) this.choose(+li.dataset.index);
        });
        this.field.addEventListener('mousedown', (e) => {
            if (e.target === this.field) { e.preventDefault(); input.focus(); this.open(true); }
        });
        if (this.isSelect) {
            // Validation native : la bulle d'erreur ramène le focus ici.
            this.source.addEventListener('focus', () => input.focus());
            this.source.addEventListener('invalid', () => this.field.classList.add('is-invalid'));
            this.source.addEventListener('change', () => this.syncFromSource());
            const form = this.source.form;
            if (form) form.addEventListener('reset', () => setTimeout(() => this.syncFromSource()));
        }
    }

    // --- État ----------------------------------------------------------

    syncFromSource() {
        if (!this.isSelect) return;
        this.field.classList.remove('is-invalid');
        if (this.multiple) {
            this.renderChips();
            return;
        }
        const opt = this.source.selectedOptions[0];
        this.input.value = opt && opt.value !== '' ? (opt.dataset.label || opt.textContent).replace(/\s+/g, ' ').trim() : '';
    }

    renderChips() {
        this.chips.replaceChildren();
        for (const item of this.items()) {
            if (!item.selected) continue;
            const chip = el('span', 'combobox-chip');
            chip.setAttribute('role', 'listitem');
            chip.append(el('span', '', item.label));
            const remove = el('button', 'combobox-chip-remove', '×');
            remove.type = 'button';
            remove.setAttribute('aria-label', 'Retirer ' + item.label);
            remove.addEventListener('click', () => {
                item.option.selected = false;
                this.changed();
                this.input.focus();
                this.announce(item.label + ' retiré');
            });
            chip.append(remove);
            this.chips.append(chip);
        }
    }

    changed() {
        this.source.dispatchEvent(new Event('change', { bubbles: true }));
        this.source.dispatchEvent(new Event('input', { bubbles: true }));
        if (this.multiple) {
            this.renderChips();
            if (!this.list.hidden) this.render(this.input.value);
        }
    }

    announce(text) {
        this.status.textContent = '';
        setTimeout(() => { this.status.textContent = text; }, 30);
    }

    // --- Liste ---------------------------------------------------------

    open(showAll = false) {
        this.render(showAll ? '' : (this.isSelect && !this.multiple && this.isCommitted() ? '' : this.input.value));
    }

    close() {
        this.list.hidden = true;
        this.input.setAttribute('aria-expanded', 'false');
        this.input.removeAttribute('aria-activedescendant');
        this.active = -1;
    }

    isCommitted() {
        const opt = this.source.selectedOptions[0];
        if (!opt || opt.value === '') return this.input.value === '';
        return this.input.value === (opt.dataset.label || opt.textContent).replace(/\s+/g, ' ').trim();
    }

    render(query) {
        const terms = normalize(query).split(' ').filter(Boolean);
        let items = this.items();
        if (this.multiple) items = items.filter((i) => !i.selected);
        let ranked = items.map((item, i) => ({ item, i, s: score(item, terms) })).filter((r) => r.s >= 0);
        if (terms.length) ranked.sort((a, b) => b.s - a.s || a.i - b.i);
        const total = ranked.length;
        ranked = ranked.slice(0, RENDER_LIMIT);

        const entries = [];
        const ph = this.placeholderOption();
        if (this.isSelect && !this.multiple && ph && !this.source.required && !terms.length) {
            entries.push({ value: '', label: ph.textContent.replace(/\s+/g, ' ').trim(), reset: true, selected: this.source.value === '' });
        }
        for (const r of ranked) entries.push(r.item);
        this.visible = entries;

        this.list.replaceChildren();
        entries.forEach((item, index) => {
            const li = el('li', 'combobox-option');
            li.id = this.id + '-opt-' + index;
            li.dataset.index = index;
            li.setAttribute('role', 'option');
            li.setAttribute('aria-selected', String(!!item.selected));
            if (item.disabled) li.setAttribute('aria-disabled', 'true');
            if (item.reset) li.classList.add('is-reset');
            const main = el('span', 'combobox-option-label');
            main.append(item.reset ? item.label : highlighted(item.label, terms));
            li.append(main);
            if (item.hint) li.append(el('span', 'combobox-option-hint', item.hint));
            if (item.badge) li.append(el('span', 'badge badge-warning', item.badge));
            this.list.append(li);
        });

        if (!entries.length) {
            let text = 'Aucun résultat';
            if (this.loading) text = 'Recherche…';
            else if (this.url && !terms.length) text = 'Tapez pour rechercher…';
            else if (this.multiple && !terms.length && this.items().some((i) => i.selected)) text = 'Tous les choix sont sélectionnés';
            const li = el('li', 'combobox-empty', text);
            this.list.append(li);
        } else if (total > ranked.length) {
            this.list.append(el('li', 'combobox-more', (total - ranked.length) + ' autres résultats : affinez la recherche'));
        }

        this.list.hidden = false;
        this.input.setAttribute('aria-expanded', 'true');
        const selectedIndex = entries.findIndex((e) => e.selected && !e.reset);
        // Champ libre : rien n'est présélectionné, Entrée garde le texte tapé.
        if (!this.isSelect) this.setActive(-1);
        else this.setActive(terms.length ? this.firstEnabled(0, 1) : (selectedIndex >= 0 ? selectedIndex : -1));
        if (terms.length) this.announce(total + (total > 1 ? ' résultats' : ' résultat'));
    }

    firstEnabled(from, step) {
        for (let i = from; i >= 0 && i < this.visible.length; i += step) if (!this.visible[i].disabled) return i;
        return -1;
    }

    setActive(index) {
        const prev = this.list.querySelector('.is-active');
        if (prev) prev.classList.remove('is-active');
        this.active = index;
        if (index < 0) { this.input.removeAttribute('aria-activedescendant'); return; }
        const li = this.list.children[index];
        if (!li) return;
        li.classList.add('is-active');
        this.input.setAttribute('aria-activedescendant', li.id);
        li.scrollIntoView({ block: 'nearest' });
    }

    move(step) {
        if (this.list.hidden) { this.open(true); return; }
        const n = this.visible.length;
        if (!n) return;
        let i = this.active;
        for (let k = 0; k < n; k++) {
            i = i < 0 ? (step > 0 ? 0 : n - 1) : (i + step + n) % n;
            if (!this.visible[i].disabled) { this.setActive(i); return; }
        }
    }

    choose(index) {
        const item = this.visible[index];
        if (!item || item.disabled) return;
        if (!this.isSelect) {
            this.input.value = item.value;
            this.close();
            this.input.dispatchEvent(new Event('change', { bubbles: true }));
            return;
        }
        if (this.multiple) {
            item.option.selected = true;
            this.input.value = '';
            this.changed();
            this.render('');
            this.announce(item.label + ' ajouté');
            return;
        }
        this.source.value = item.value;
        this.input.value = item.reset ? '' : item.label;
        this.close();
        this.changed();
        if (this.source.hasAttribute('data-autosubmit') && this.source.form) this.source.form.requestSubmit();
    }

    // --- Événements ----------------------------------------------------

    onInput() {
        this.field.classList.remove('is-invalid');
        if (this.url) this.fetchRemote(this.input.value);
        this.render(this.input.value);
    }

    onKey(e) {
        switch (e.key) {
            case 'ArrowDown': e.preventDefault(); if (e.altKey) this.open(true); else this.move(1); break;
            case 'ArrowUp': e.preventDefault(); this.move(-1); break;
            case 'Home': if (!this.list.hidden && e.ctrlKey) { e.preventDefault(); this.setActive(this.firstEnabled(0, 1)); } break;
            case 'End': if (!this.list.hidden && e.ctrlKey) { e.preventDefault(); this.setActive(this.firstEnabled(this.visible.length - 1, -1)); } break;
            case 'PageDown': if (!this.list.hidden) { e.preventDefault(); for (let k = 0; k < 8; k++) this.move(1); } break;
            case 'PageUp': if (!this.list.hidden) { e.preventDefault(); for (let k = 0; k < 8; k++) this.move(-1); } break;
            case 'Enter':
                if (!this.list.hidden && this.active >= 0) { e.preventDefault(); this.choose(this.active); }
                // Liste de choix ouverte : Entrée n'envoie pas le formulaire (comme un <select>).
                else if (!this.list.hidden && this.isSelect) { e.preventDefault(); this.close(); }
                break;
            case 'Escape':
                if (!this.list.hidden) { e.preventDefault(); this.close(); if (this.isSelect && !this.multiple) this.syncFromSource(); }
                break;
            case 'Tab':
                // Comme un <select> : Tab valide le choix surligné pendant une recherche.
                if (this.isSelect && !this.list.hidden && this.active >= 0 && this.input.value.trim() !== '' && !(this.isSelect && !this.multiple && this.isCommitted())) this.choose(this.active);
                break;
            case 'Backspace':
                if (this.multiple && this.input.value === '') {
                    const last = this.items().filter((i) => i.selected).pop();
                    if (last) { last.option.selected = false; this.changed(); this.announce(last.label + ' retiré'); }
                }
                break;
        }
    }

    onBlur() {
        if (document.activeElement === this.input) return;
        this.close();
        if (!this.isSelect) return;
        if (this.multiple) { this.input.value = ''; return; }
        // Texte vidé sur un champ facultatif : on revient au choix « aucun ».
        if (this.input.value.trim() === '' && this.source.value !== '' && !this.source.required) {
            this.source.value = '';
            this.changed();
            if (this.source.hasAttribute('data-autosubmit') && this.source.form) this.source.form.requestSubmit();
        }
        this.syncFromSource();
    }

    // --- Recherche serveur ---------------------------------------------

    fetchRemote(query) {
        clearTimeout(this.remoteTimer);
        const q = query.trim();
        if (q.length < 1) { this.remoteItems = this.isSelect ? this.remoteItems : []; return; }
        this.remoteTimer = setTimeout(async () => {
            const seq = ++this.remoteSeq;
            this.loading = true;
            try {
                const url = new URL(this.url, window.location.origin);
                url.searchParams.set('q', q);
                const res = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                if (!res.ok || seq !== this.remoteSeq) return;
                const data = await res.json();
                const rows = Array.isArray(data) ? data : (data.results || []);
                if (this.isSelect) {
                    // Les résultats deviennent des options : le formulaire les envoie normalement.
                    const known = new Set(Array.from(this.source.options, (o) => o.value));
                    for (const r of rows) {
                        if (known.has(String(r.value))) continue;
                        const opt = new Option(String(r.label), String(r.value));
                        if (r.hint) opt.dataset.hint = String(r.hint);
                        if (r.badge) opt.dataset.badge = String(r.badge);
                        this.source.add(opt);
                    }
                } else {
                    this.remoteItems = rows.map((r) => {
                        const label = String(r.label ?? r.value);
                        const hint = r.hint ? String(r.hint) : '';
                        return { value: String(r.value), label, hint, norm: normalize(label), search: normalize(label + ' ' + hint) };
                    });
                }
            } catch { /* réseau indisponible : la liste locale reste utilisable */ } finally {
                if (seq === this.remoteSeq) {
                    this.loading = false;
                    if (document.activeElement === this.input) this.render(this.input.value);
                }
            }
        }, REMOTE_DELAY);
    }
}

export function enhanceComboboxes(root = document) {
    root.querySelectorAll('select[data-combobox], input[data-suggest-url]').forEach((node) => {
        if (node.dataset.comboboxReady) return;
        node.dataset.comboboxReady = '1';
        new Combobox(node);
    });
}

enhanceComboboxes();
