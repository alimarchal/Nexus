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
                <span class="inline-flex size-4 cursor-help items-center justify-center rounded-full bg-gray-100 text-[10px] font-semibold normal-case text-gray-500"
                    title="Form reference: {{ $reference }}" aria-label="Form reference: {{ $reference }}">i</span>
            @endif
        </h3>
        @if ($subtitle)
            <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $subtitle }}</p>
        @endif
    </header>

    {{ $slot }}
</section>
