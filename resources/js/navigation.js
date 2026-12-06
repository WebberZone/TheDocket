export default () => ({
    mobileMenu: false,

    closeMobileMenu() {
        if (!this.mobileMenu) {
            return;
        }

        this.mobileMenu = false;
        this.$nextTick(() => this.$refs.mobileMenuToggle?.focus());
    },
});
