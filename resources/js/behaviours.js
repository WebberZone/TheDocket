/**
 * Small page behaviours that used to be inline onclick/onsubmit/onchange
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
 */
export default function behaviours(root) {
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
