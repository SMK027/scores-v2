// Boîtes de dialogue accessibles (remplacent confirm() et alert()) et actions annulables.
//
//   window.ScoresDialog.confirm({ message, title?, confirmLabel?, danger? }) -> Promise<boolean>
//   window.ScoresDialog.alert(message, title?)                               -> Promise<void>
//
// Attributs déclaratifs :
//   data-confirm="Message"  sur un bouton ou un lien : demande confirmation avant d'agir.
//   data-confirm-label="…"  libellé du bouton de confirmation (défaut : Confirmer).
//   data-undo="Message"     sur le bouton d'envoi d'un formulaire : l'action part après quelques
//                           secondes, un toast propose « Annuler » d'ici là (pas de confirmation).
//
// Les messages sont insérés comme texte (jamais comme HTML).

const UNDO_DELAY_MS = 6000;
let dialogCount = 0;

function focusables(root) {
    return Array.from(root.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'))
        .filter((el) => !el.disabled && el.offsetParent !== null);
}

function openDialog({ title, message, buttons }) {
    return new Promise((resolve) => {
        const id = 'scores-dialog-' + (++dialogCount);
        const previousFocus = document.activeElement;

        const overlay = document.createElement('div');
        overlay.className = 'modal-overlay active';

        const dialog = document.createElement('div');
        dialog.className = 'modal';
        dialog.setAttribute('role', buttons.length > 1 ? 'alertdialog' : 'dialog');
        dialog.setAttribute('aria-modal', 'true');
        dialog.setAttribute('aria-labelledby', id + '-title');
        dialog.setAttribute('aria-describedby', id + '-message');

        const heading = document.createElement('h3');
        heading.id = id + '-title';
        heading.textContent = title;

        const text = document.createElement('p');
        text.id = id + '-message';
        text.textContent = message;

        const group = document.createElement('div');
        group.className = 'btn-group';

        const close = (value) => {
            document.removeEventListener('keydown', onKey, true);
            overlay.remove();
            document.body.classList.remove('modal-open');
            if (previousFocus && typeof previousFocus.focus === 'function') previousFocus.focus();
            resolve(value);
        };

        let defaultButton = null;
        buttons.forEach((def) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn ' + def.className;
            btn.textContent = def.label;
            btn.addEventListener('click', () => close(def.value));
            group.appendChild(btn);
            if (def.autofocus) defaultButton = btn;
        });

        const onKey = (e) => {
            if (e.key === 'Escape') {
                e.preventDefault();
                close(buttons.length > 1 ? false : undefined);
            } else if (e.key === 'Tab') {
                const items = focusables(dialog);
                if (items.length === 0) return;
                const first = items[0];
                const last = items[items.length - 1];
                if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
                else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
            }
        };

        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) close(buttons.length > 1 ? false : undefined);
        });

        dialog.append(heading, text, group);
        overlay.appendChild(dialog);
        document.body.appendChild(overlay);
        document.body.classList.add('modal-open');
        document.addEventListener('keydown', onKey, true);
        (defaultButton || group.lastElementChild).focus();
    });
}

function confirmDialog(options) {
    const opts = typeof options === 'string' ? { message: options } : options;
    const danger = opts.danger !== false;
    return openDialog({
        title: opts.title || 'Confirmation',
        message: opts.message || 'Êtes-vous sûr de vouloir effectuer cette action ?',
        buttons: [
            // Le bouton sûr reçoit le focus : Entrée par réflexe n'exécute pas l'action.
            { label: opts.cancelLabel || 'Annuler', className: 'btn-outline', value: false, autofocus: true },
            { label: opts.confirmLabel || 'Confirmer', className: danger ? 'btn-danger' : 'btn-primary', value: true },
        ],
    });
}

function alertDialog(message, title) {
    return openDialog({
        title: title || 'Information',
        message,
        buttons: [{ label: 'OK', className: 'btn-primary', value: undefined, autofocus: true }],
    });
}

window.ScoresDialog = { confirm: confirmDialog, alert: alertDialog };

// --- Actions déclenchées après confirmation ----------------------------------------
function proceed(el) {
    const form = el.form || el.closest('form');
    if (form) {
        el.dataset.confirmed = '1';
        if (typeof form.requestSubmit === 'function') {
            // Conserve le bouton émetteur (name/value, formaction) et les gestionnaires submit.
            form.requestSubmit(el.matches('button, input[type="submit"]') ? el : undefined);
        } else {
            form.submit();
        }
        delete el.dataset.confirmed;
    } else if (el.tagName === 'A' && el.href) {
        window.location.href = el.href;
    }
}

document.addEventListener('click', (e) => {
    const el = e.target.closest('[data-confirm]');
    if (!el || el.dataset.confirmed === '1') return;
    e.preventDefault();
    e.stopImmediatePropagation();
    confirmDialog({
        message: el.getAttribute('data-confirm'),
        confirmLabel: el.getAttribute('data-confirm-label') || undefined,
    }).then((ok) => { if (ok) proceed(el); });
}, true);

// --- Actions annulables -------------------------------------------------------------
const pendingUndo = new Set();

function undoToast(message, onUndo) {
    let container = document.querySelector('.toast-container');
    if (!container) {
        container = document.createElement('div');
        container.className = 'toast-container';
        document.body.appendChild(container);
    }
    container.setAttribute('aria-live', 'polite');

    const toast = document.createElement('div');
    toast.className = 'toast toast-info toast-undo';
    toast.setAttribute('role', 'status');

    const text = document.createElement('span');
    text.textContent = message;

    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-sm btn-outline';
    button.textContent = 'Annuler';

    const bar = document.createElement('span');
    bar.className = 'toast-undo-progress';
    bar.style.animationDuration = UNDO_DELAY_MS + 'ms';

    toast.append(text, button, bar);
    container.appendChild(toast);
    button.addEventListener('click', onUndo);
    button.focus({ preventScroll: true });

    return toast;
}

document.addEventListener('submit', (e) => {
    const form = e.target;
    const submitter = e.submitter;
    const source = submitter && submitter.hasAttribute('data-undo') ? submitter : (form.hasAttribute('data-undo') ? form : null);
    if (!source || form.dataset.undoReady === '1') return;
    e.preventDefault();

    const formData = new FormData(form, submitter || undefined);
    const entry = { form, formData };
    pendingUndo.add(entry);
    form.classList.add('undo-pending');

    const finish = () => {
        pendingUndo.delete(entry);
        toast.remove();
    };

    const timer = setTimeout(() => {
        finish();
        form.classList.remove('undo-pending');
        form.dataset.undoReady = '1';
        if (typeof form.requestSubmit === 'function') form.requestSubmit(submitter || undefined);
        else form.submit();
        delete form.dataset.undoReady;
    }, UNDO_DELAY_MS);

    const toast = undoToast(source.getAttribute('data-undo') || 'Action effectuée.', () => {
        clearTimeout(timer);
        finish();
        form.classList.remove('undo-pending');
        if (window.showToast) window.showToast('Action annulée.', 'success');
    });
}, true);

// Page quittée pendant le délai : l'action est envoyée quand même (sendBeacon survit à la navigation).
window.addEventListener('pagehide', () => {
    pendingUndo.forEach(({ form, formData }) => {
        navigator.sendBeacon(form.action, formData);
    });
    pendingUndo.clear();
});
