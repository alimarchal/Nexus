{{-- Help catalog: every Urdu guide the user may open, with its topics. --}}
<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <h1 class="ak-title">Help</h1>
                <p class="ak-sub">Step-by-step guides in Urdu, with screenshots. Each screen also has a Help button that opens the right part.</p>
            </div>
        </div>
    </x-slot>

    @include('settings.partials.ui-style')
    <x-help.style />

    <div class="ak-page">
        @if (! $guides)
            <div class="ak-card" style="padding: 32px; text-align: center; color: var(--ak-muted);">No guides for your modules yet.</div>
        @endif
        <div style="display: grid; gap: 16px; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));">
            @foreach ($guides as $key => $guide)
                <a href="{{ route('help.show', $key) }}" class="ak-card" style="display: block; padding: 18px 20px; text-decoration: none; color: inherit;" data-guide-card="{{ $key }}">
                    @if ($cover = \App\Support\HelpGuides::screenshot($key, 'list') ?? \App\Support\HelpGuides::screenshot($key, 'show'))
                        <img src="{{ $cover }}" alt="" loading="lazy" style="width: 100%; height: 150px; object-fit: cover; object-position: top; border-radius: 10px; border: 1px solid var(--ak-border); margin-bottom: 12px;">
                    @endif
                    <h2 style="font-size: 16px; font-weight: 700; color: var(--ak-navy);">{{ $guide['title'] }}</h2>
                    <div class="bh" lang="ur" dir="rtl" style="font-size: 15px; line-height: 2.5;">
                        <p style="margin: 4px 0;">{{ $guide['subtitle'] }}</p>
                        <p style="margin: 0; color: var(--ak-muted); font-size: 13.5px;">{{ implode(' · ', array_slice($guide['topics'], 0, 6)) }} …</p>
                    </div>
                </a>
            @endforeach
        </div>
    </div>
</x-app-layout>
