// Saisie des scores (pensée pour le mobile) dans les formulaires .score-entry :
//   - Entrée passe au joueur suivant, Entrée sur le dernier champ envoie le formulaire ;
//   - bouton ± pour les scores négatifs (le pavé décimal mobile n'a pas toujours de signe moins) ;
//   - total cumulé du joueur recalculé en direct (data-total = total enregistré, data-saved = score
//     déjà enregistré pour cette manche) ;
//   - arrivée sur #round-N (après « manche suivante ») : focus sur le premier champ de la manche.

function formatNumber(value) {
    return Number.isInteger(value) ? String(value) : value.toFixed(2).replace(/\.?0+$/, '');
}

function updateLiveTotal(input) {
    // Premier ancêtre qui porte directement le total (le champ peut être dans .score-input-row).
    let holder = input.parentElement;
    while (holder && !holder.querySelector(':scope > .score-live-total')) holder = holder.parentElement;
    const output = holder ? holder.querySelector(':scope > .score-live-total') : null;
    if (!output) return;
    const total = parseFloat(input.dataset.total || '0');
    const saved = parseFloat(input.dataset.saved || '0');
    const current = input.value === '' ? null : parseFloat(input.value);
    if (current === null || Number.isNaN(current)) {
        output.textContent = '';
        return;
    }
    output.textContent = 'Total : ' + formatNumber(total - saved + current);
}

function inputsOf(form) {
    return Array.from(form.querySelectorAll('[data-score-input]'));
}

document.querySelectorAll('form.score-entry').forEach((form) => {
    const inputs = inputsOf(form);
    inputs.forEach((input, index) => {
        if (index === inputs.length - 1) input.setAttribute('enterkeyhint', 'done');
        updateLiveTotal(input);
        input.addEventListener('input', () => updateLiveTotal(input));
        input.addEventListener('focus', () => input.select());
        input.addEventListener('keydown', (e) => {
            if (e.key !== 'Enter' || e.shiftKey) return;
            const next = inputs[index + 1];
            if (next) {
                e.preventDefault();
                next.focus();
            }
        });
    });

    form.addEventListener('click', (e) => {
        const button = e.target.closest('.score-negate');
        if (!button) return;
        const input = button.parentElement.querySelector('[data-score-input]');
        if (!input) return;
        const value = parseFloat(input.value);
        if (!Number.isNaN(value) && value !== 0) {
            input.value = formatNumber(-value);
            input.dispatchEvent(new Event('input', { bubbles: true }));
        }
        input.focus();
    });
});

function focusRoundFromHash() {
    const match = window.location.hash.match(/^#round-(\d+)$/);
    if (!match) return;
    const block = document.getElementById('round-' + match[1]);
    if (!block) return;
    block.scrollIntoView({ block: 'start' });
    const first = block.querySelector('[data-score-input]');
    if (first) first.focus({ preventScroll: true });
}

focusRoundFromHash();
