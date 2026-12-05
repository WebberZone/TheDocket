export const SCROLL_TO_TOP_THRESHOLD = 400;

export default () => ({
    visible: false,

    init() {
        this.update();
        window.addEventListener('scroll', () => this.update(), { passive: true });
    },

    update() {
        this.visible = window.scrollY > SCROLL_TO_TOP_THRESHOLD;
    },

    go() {
        document.getElementById('main-content')?.focus({ preventScroll: true });

        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            window.scrollTo(0, 0);
        } else {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    },
});
