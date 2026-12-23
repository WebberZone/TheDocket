/**
 * The tag picker itself (Tom Select). The input keeps the comma-separated
 * value the server takes. data-tag-single allows one tag only.
 */
import TomSelect from 'tom-select/base';
import removeButton from 'tom-select/dist/esm/plugins/remove_button/plugin.js';

TomSelect.define('remove_button', removeButton);

const clean = (name) => name.replace(/[,|]/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 100);

export default function enhance(input) {
    const single = input.hasAttribute('data-tag-single');
    const url = input.dataset.tagInput;
    const focused = input.ownerDocument.activeElement === input;

    // Interface text, translated by the layout.
    const { tagAdd, tagNone, tagRemove } = input.ownerDocument.body.dataset;
    const line = (className, text) => {
        const element = input.ownerDocument.createElement('div');
        element.className = className;
        element.textContent = text;

        return element;
    };

    input.value = input.value.split(',').map(clean).filter(Boolean).join(',');

    const select = new TomSelect(input, {
        valueField: 'name',
        labelField: 'name',
        searchField: ['name'],
        delimiter: ',',
        maxItems: single ? 1 : null,
        maxOptions: 20,
        persist: false,
        hidePlaceholder: true,
        createOnBlur: true,
        create: (value) => ({ name: clean(value) }),
        createFilter: (value) => clean(value) !== '',
        preload: 'focus',
        shouldLoad: () => true,
        plugins: single ? [] : ['remove_button'],
        render: {
            option_create: (data) => line('create', `${tagAdd} ${data.input}`),
            // With nothing typed there is nothing to report: a new tag can still be entered.
            no_results: (data) => (data.input === '' ? null : line('no-results', tagNone)),
        },
        onItemAdd: () => queueMicrotask(label),
        load(query, done) {
            fetch(`${url}?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then((response) => (response.ok ? response.json() : []))
                .then((tags) => done(tags), () => done());
        },
    });

    // The remove button shows only a cross, so it is named for screen readers.
    function label() {
        select?.control.querySelectorAll('.item').forEach((item) => {
            const remove = item.querySelector('.remove');
            remove?.setAttribute('aria-label', tagRemove.replace(':name', item.dataset.value));
            remove?.setAttribute('title', tagRemove.replace(':name', item.dataset.value));
        });
    }

    label();

    if (focused) {
        select.focus();
    }
}
