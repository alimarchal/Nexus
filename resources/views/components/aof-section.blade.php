@props(['title', 'subtitle' => null, 'reference' => null])

{{--
    One section of an account opening step. The step's section bar (aof-step) lists every section shown on the page by its
    data-aof-section title. The paper form's page reference sits behind the ⓘ beside the title instead of under it.
--}}
<section id="section-{{ \Illuminate\Support\Str::slug($title) }}" data-aof-section="{{ $title }}"
    {{ $attributes->merge(['class' => 'aof-section mb-8 scroll-mt-40 border-b border-gray-200 pb-6 last:mb-0 last:border-0 last:pb-0 dark:border-gray-700']) }}>
    <header class="mb-4">
        <h3 class="flex items-center gap-2 text-base font-bold uppercase tracking-wide text-green-800 dark:text-green-400">
            <span>{{ $title }}</span>
            @if ($reference)
                <span class="relative inline-flex" x-data="{ open: false }" @keydown.escape="open = false" @click.outside="open = false">
                    <button type="button" @click="open = ! open" :aria-expanded="open" data-aof-section-reference
                        class="inline-flex size-4 cursor-pointer items-center justify-center rounded-full bg-gray-100 text-[10px] font-semibold normal-case text-gray-500 hover:bg-gray-200 hover:text-gray-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-green-600"
                        title="Form reference: {{ $reference }}" aria-label="Form reference: {{ $reference }}">i</button>
                    <span x-show="open" x-cloak x-transition.opacity style="display:none" role="tooltip"
                        class="absolute left-0 top-full z-30 mt-1.5 w-64 rounded-md border border-gray-200 bg-white px-3 py-2 text-xs font-normal normal-case tracking-normal text-gray-700 shadow-lg dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">
                        <span class="block font-semibold text-gray-900 dark:text-gray-100">Form reference</span>
                        {{ $reference }}
                    </span>
                </span>
            @endif
        </h3>
        @if ($subtitle)
            <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $subtitle }}</p>
        @endif
    </header>

    {{ $slot }}
</section>
