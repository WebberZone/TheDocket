<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center gap-2 rounded-lg bg-teal-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600 focus:ring-offset-2 active:bg-teal-900 disabled:border-slate-400 disabled:bg-slate-200 disabled:text-slate-600 disabled:shadow-none transition ease-in-out duration-150']) }}>
    {{ $slot }}
</button>
