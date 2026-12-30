const approvedForms = new WeakSet();
let confirmResolve;
let confirmationDialog;
let queued = Promise.resolve();

function createConfirmDialog() {
    if (confirmationDialog) return confirmationDialog;

    const dialog = document.createElement('dialog');
    dialog.className = 'docket-dialog';
    dialog.setAttribute('aria-labelledby', 'docket-dialog-title');
    dialog.setAttribute('aria-describedby', 'docket-dialog-message');
    dialog.innerHTML = '<h2 id="docket-dialog-title" class="text-lg font-semibold"></h2><p id="docket-dialog-message" class="mt-2 text-sm text-slate-600"></p><div class="mt-6 flex justify-end gap-3"><button type="button" data-dialog-cancel class="rounded-md border border-slate-300 px-4 py-2 text-sm">Cancel</button><button type="button" data-dialog-confirm class="rounded-md bg-red-700 px-4 py-2 text-sm font-semibold text-white">Continue</button></div>';
    document.body.append(dialog);

    dialog.addEventListener('close', () => {
        const resolve = confirmResolve;
        confirmResolve = null;
        resolve?.(dialog.returnValue === 'confirm');
    });

    dialog.querySelector('[data-dialog-cancel]').addEventListener('click', () => dialog.close('cancel'));
    dialog.querySelector('[data-dialog-confirm]').addEventListener('click', () => dialog.close('confirm'));
    dialog.addEventListener('cancel', (event) => {
        event.preventDefault();
        dialog.close('cancel');
    });
    confirmationDialog = dialog;
    return dialog;
}

function showConfirm(message, options = {}) {
    return new Promise((resolve) => {
        const dialog = createConfirmDialog();
        confirmResolve = resolve;
        dialog.querySelector('#docket-dialog-title').textContent = options.title || 'Please confirm';
        dialog.querySelector('#docket-dialog-message').textContent = message;
        dialog.querySelector('[data-dialog-cancel]').hidden = !!options.messageOnly;
        dialog.querySelector('[data-dialog-cancel]').textContent = options.cancelLabel || 'Cancel';
        dialog.querySelector('[data-dialog-confirm]').textContent = options.confirmLabel || 'Continue';
        dialog.querySelector('[data-dialog-confirm]').classList.toggle('bg-red-700', !!options.destructive);
        dialog.querySelector('[data-dialog-confirm]').classList.toggle('bg-teal-700', !options.destructive);
        dialog.showModal();
        dialog.querySelector(options.messageOnly ? '[data-dialog-confirm]' : '[data-dialog-cancel]').focus();
    });
}

function confirm(message, options = {}) {
    const result = queued.then(() => showConfirm(message, options));
    queued = result.catch(() => false);
    return result;
}

function message(message, title = 'Notice') {
    return confirm(message, { title, confirmLabel: 'Close', messageOnly: true });
}

export default function dialogs(root) {
    window.docketDialogs = { confirm, message };

    root.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !(form.dataset.confirm || event.submitter?.dataset.confirm)) return;
        if (approvedForms.has(form)) {
            approvedForms.delete(form);
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();
        const submitter = event.submitter;
        if (await confirm(submitter?.dataset.confirm || form.dataset.confirm, {
            destructive: true,
            title: 'Are you sure?',
            confirmLabel: submitter?.dataset.confirmLabel || form.dataset.confirmLabel || submitter?.textContent.trim(),
        })) {
            approvedForms.add(form);
            if (submitter instanceof HTMLElement) form.requestSubmit(submitter);
            else form.requestSubmit();
        }
    }, true);

    root.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const trigger = target?.closest('[data-dialog-open]');
        if (trigger instanceof HTMLElement) {
            const dialog = document.getElementById(trigger.dataset.dialogOpen);
            if (dialog instanceof HTMLDialogElement && !dialog.open) {
                dialog.showModal();
                dialog.querySelector('[autofocus]')?.focus();
            }
        }

        const closeTrigger = target?.closest('[data-dialog-close]');
        if (closeTrigger instanceof HTMLElement) {
            closeTrigger.closest('dialog')?.close();
        }

        const bookmarklet = target?.closest('[data-bookmarklet-hint]');
        if (bookmarklet instanceof HTMLElement) {
            event.preventDefault();
            message(bookmarklet.dataset.bookmarkletHint, 'Install the bookmarklet');
        }
    });

    root.querySelectorAll('dialog[data-open-on-load]').forEach((dialog) => {
        if (dialog instanceof HTMLDialogElement) dialog.showModal();
    });
}
