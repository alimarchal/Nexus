{{-- One module's full Urdu guide with screenshots: /guides/{guide}. Same topics as the module's Help window. --}}
<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('help.index') }}">Help</a><span aria-hidden="true">›</span><span>{{ $definition['title'] }}</span>
                </nav>
                <h1 class="ak-title">Guide: {{ $definition['title'] }}</h1>
                <p class="ak-sub" lang="ur" dir="rtl" style="font-family: 'Noto Nastaliq Urdu', serif; line-height: 2.4;">{{ $definition['subtitle'] }}</p>
            </div>
            <div class="ak-head-actions">
                <button type="button" class="ak-btn ak-btn-outline" onclick="window.print()">Print</button>
                <a href="{{ route('help.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> All guides</a>
            </div>
        </div>
    </x-slot>

    @include('settings.partials.ui-style')
    <x-help.style />

    <div class="ak-page" style="max-width: 72rem;">
        <div class="bh" lang="ur" dir="rtl">
            <div class="bh-layout">
                <nav class="bh-toc" aria-label="Contents">
                    <b>فہرست</b>
                    <ol>
                        @foreach ($definition['topics'] as $id => $label)
                            <li><a href="#{{ $id }}">{{ \App\Support\HelpFlows::bidi($label) }}</a></li>
                        @endforeach
                    </ol>
                    @if (count($guides) > 1)
                        <b style="margin-top: 10px">دوسری گائیڈز</b>
                        <ul style="list-style: none; padding: 0; margin: 0;">
                            @foreach ($guides as $key => $other)
                                @continue($key === $guide)
                                <li><a href="{{ route('help.show', $key) }}"><span class="en">{{ $other['title'] }}</span></a></li>
                            @endforeach
                        </ul>
                    @endif
                </nav>
                <div class="bh-main" data-guide="{{ $guide }}">
                    @include('help.topics.'.$guide, ['full' => true, 'guide' => $guide])
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
