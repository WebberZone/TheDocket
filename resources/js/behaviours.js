/**
 * Small page behaviors that used to be inline onclick/onsubmit/onchange
 * attributes, which the Content-Security-Policy blocks. Each is opted into
 * with a data attribute and handled by one delegated listener.
 *
 *   <form data-confirm="Delete this?">       ask before submitting
 *   <select|input data-autosubmit>           submit the form on change
 *   <input data-select-on-click>             select the text when clicked
 *   <a data-bookmarklet-hint="Drag me…">     explain instead of navigating
 *   <button data-copy-target="#id">          copy that element's value/text to the clipboard
 *     data-copy-feedback="#id"               say so in that element, not on the button
 *   <details data-popover>                  close on an outside click or Escape
 *   <button data-switch-all="on|off">       set every switch in the button's form;
 *                                           shown from a hidden data-switch-all-controls
 *   <input type="file" data-max-bytes="…"   refuse a file larger than this before
 *          data-too-large="…">              it is uploaded, saying why
 */
export default function behaviours(root) {
    root.querySelectorAll?.('[data-switch-all-controls]').forEach((controls) => {
        controls.hidden = false;
    });

    const openPopovers = () => [...root.querySelectorAll('details[data-popover][open]')];

    root.addEventListener('click', (event) => {
        openPopovers().forEach((popover) => {
            if (!popover.contains(event.target)) {
                popover.open = false;
            }
        });
    });

    root.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            openPopovers().forEach((popover) => {
                popover.open = false;
                popover.querySelector('summary').focus();
            });
        }
    });

    root.addEventListener('change', (event) => {
        const field = event.target;

        if (field instanceof HTMLInputElement && field.type === 'file' && field.dataset.maxBytes) {
            const tooLarge = [...field.files].some((file) => file.size > Number(field.dataset.maxBytes));
            field.setCustomValidity(tooLarge ? field.dataset.tooLarge : '');

            if (tooLarge) {
                field.reportValidity();
            }
        }

        if ((field instanceof HTMLSelectElement || field instanceof HTMLInputElement) && field.hasAttribute('data-autosubmit') && field.form) {
            field.form.requestSubmit();
        }
    });

    root.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;

        const selectable = target?.closest('[data-select-on-click]');
        if (selectable instanceof HTMLInputElement || selectable instanceof HTMLTextAreaElement) {
            selectable.select();
        }

        const opener = target?.closest('[data-open-details]');
        const details = opener && document.getElementById(opener.dataset.openDetails);
        if (details) {
            opener.closest('details[data-popover]')?.removeAttribute('open');
            details.open = true;
            details.scrollIntoView({ block: 'start' });
            details.querySelector('input:not([type="hidden"])')?.focus({ preventScroll: true });
        }

        const focuser = target?.closest('[data-focus]');
        if (focuser) {
            // The field is shown by the same click, so wait for it.
            window.setTimeout(() => {
                const field = document.getElementById(focuser.dataset.focus);
                field?.focus();
                field?.select();
            }, 50);
        }

        const switchAll = target?.closest('[data-switch-all]');
        if (switchAll) {
            switchAll.form?.querySelectorAll('input[type="checkbox"]').forEach((box) => {
                box.checked = switchAll.dataset.switchAll === 'on';
            });
        }

        const copyButton = target?.closest('[data-copy-target]');
        if (copyButton instanceof HTMLElement) {
            const source = document.querySelector(copyButton.dataset.copyTarget);
            const isField = source instanceof HTMLInputElement || source instanceof HTMLTextAreaElement;
            const text = isField ? source.value : source?.textContent?.trim();
            if (text) {
                const label = copyButton.dataset.copyLabel ?? copyButton.textContent;
                copyButton.dataset.copyLabel = label;
                const feedback = copyButton.dataset.copyFeedback
                    ? document.querySelector(copyButton.dataset.copyFeedback)
                    : null;
                const show = (message) => {
                    if (feedback instanceof HTMLElement) {
                        feedback.textContent = message;
                        setTimeout(() => { feedback.textContent = ''; }, 3000);
                        return;
                    }
                    copyButton.textContent = message;
                    setTimeout(() => { copyButton.textContent = label; }, 3000);
                };
                // The Clipboard API is missing over plain HTTP and can be
                // refused; fall back to selecting the text for a manual copy.
                const fallback = () => {
                    if (isField) {
                        source.focus();
                        source.select();
                    } else if (source) {
                        window.getSelection()?.selectAllChildren(source);
                    }
                    let copied = false;
                    try {
                        copied = document.execCommand('copy');
                    } catch {
                        copied = false;
                    }
                    const shortcut = /Mac|iPhone|iPad/.test(navigator.userAgent) ? '⌘C' : 'Ctrl+C';
                    const manual = feedback ? `Couldn’t copy automatically. The text is selected; press ${shortcut}.` : `Press ${shortcut}`;
                    show(copied ? 'Copied' : manual);
                };
                if (navigator.clipboard?.writeText) {
                    navigator.clipboard.writeText(text).then(() => show('Copied'), fallback);
                } else {
                    fallback();
                }
            }
        }
    });
}
