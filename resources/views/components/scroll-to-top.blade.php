<button type="button" x-data="scrollToTop" x-show="visible" x-cloak @click="go()"
    aria-label="{{ __('Scroll to top') }}" :aria-hidden="!visible" :tabindex="visible ? 0 : -1"
    class="docket-scroll-top fixed z-40 flex h-12 w-12 items-center justify-center rounded-full border border-slate-300 bg-white text-2xl font-semibold text-slate-800 shadow-lg hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700">
    <span aria-hidden="true">↑</span>
</button>
