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
    allIds: [],
    everything: false,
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

        try {
            this.allIds = JSON.parse(this.$el.dataset.allIds || '[]').map(String);
        } catch {
            this.allIds = [];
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

    // Unticking anything on the page goes back to just the ticks.
    get selectingAll() {
        return this.everything && this.all;
    },

    get canSelectMore() {
        return this.all && !this.everything && this.allIds.length > this.ids.length;
    },

    get more() {
        return this.selectingAll ? this.allIds.filter((id) => !this.ids.includes(id)).join(',') : '';
    },

    get count() {
        return this.selectingAll ? new Set([...this.allIds, ...this.selected]).size : this.selected.length;
    },

    get countLabel() {
        return `${this.count} selected`;
    },

    get tagging() {
        return this.action === 'tag';
    },

    get listing() {
        return this.action === 'list';
    },

    clear() {
        this.selected = [];
        this.everything = false;
    },

    selectMore() {
        this.everything = true;
    },

    toggleAll() {
        this.selected = this.all ? [] : [...this.ids];
        this.everything = false;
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
