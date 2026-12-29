/**
 * Ticking items in a list and applying a bulk action. The item IDs on the
 * page and the delete confirmation (empty for none) come in as data
 * attributes on the component's root element:
 *
 *   <div x-data="bulkSelection" data-ids='["1","2"]' data-confirm-delete="…">
 *
 * IDs are strings because checkbox values are.
 */
export default () => ({
    selected: [],
    ids: [],
    action: '',
    confirmDelete: '',
    confirmTitle: '',
    approved: false,

    init() {
        try {
            this.ids = JSON.parse(this.$el.dataset.ids || '[]').map(String);
        } catch {
            this.ids = [];
        }

        this.confirmDelete = this.$el.dataset.confirmDelete ?? 'Delete the selected items?';
        this.action = this.$el.dataset.action || '';

        try {
            this.selected = JSON.parse(this.$el.dataset.selected || '[]').map(String);
        } catch {
            this.selected = [];
        }
        this.confirmTitle = this.$el.dataset.confirmTitle || 'Delete selected links?';
    },

    get all() {
        return this.ids.length > 0 && this.selected.length === this.ids.length;
    },

    get count() {
        return this.selected.length;
    },

    get countLabel() {
        return `${this.selected.length} selected`;
    },

    get tagging() {
        return this.action === 'tag';
    },

    get listing() {
        return this.action === 'list';
    },

    clear() {
        this.selected = [];
    },

    toggleAll() {
        this.selected = this.all ? [] : [...this.ids];
    },

    submit(event) {
        // An empty confirmation means the delete can be undone.
        if (this.action !== 'delete' || this.approved || this.confirmDelete === '') {
            this.approved = false;
            return;
        }

        event.preventDefault();
        window.docketDialogs.confirm(this.confirmDelete, { destructive: true, title: this.confirmTitle, confirmLabel: 'Delete' }).then((confirmed) => {
            if (confirmed) {
                this.approved = true;
                if (event.submitter instanceof HTMLElement) event.target.requestSubmit(event.submitter);
                else event.target.requestSubmit();
            }
        });
    },
});
