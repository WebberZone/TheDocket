/**
 * Turns <input data-tag-input="/tags/suggest"> into a tag picker. The library
 * is loaded only when such a field is on the page; if it cannot be (offline),
 * the plain comma-separated input stays. Fields added later, such as the bulk
 * one, are picked up as they appear.
 */
export default function tagInputs(root, load = () => import('./tag-select.js')) {
    let loading = null;

    const enhance = () => {
        const fields = [...root.querySelectorAll('input[data-tag-input]:not([data-tag-ready])')];

        if (fields.length === 0) {
            return;
        }

        fields.forEach((field) => field.setAttribute('data-tag-ready', ''));
        loading ??= load();
        loading.then(
            (module) => fields.forEach((field) => field.isConnected && module.default(field)),
            () => { loading = null; },
        );
    };

    enhance();
    new MutationObserver(enhance).observe(root.body, { childList: true, subtree: true });
}
