{{--
    Urdu help window for a page. Opened by <x-urdu-help.button />.

    @props title: page name (English)
           what:  one short Urdu paragraph, what the page is
           steps: list of Urdu strings (the daily way, in order)
           tips:  list of Urdu strings (things to remember)
--}}
@props(['title', 'what', 'steps' => [], 'tips' => [], 'guide' => null])

@once
    @push('header')
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400..700&family=Noto+Nastaliq+Urdu:wght@400..700&display=swap" rel="stylesheet">
        <style>
            .uh-scrim { position: fixed; inset: 0; z-index: 60; background: rgba(15,23,42,.45); backdrop-filter: blur(4px); }
            .uh-wrap { position: fixed; inset: 0; z-index: 61; display: grid; place-items: center; padding: 16px; pointer-events: none; }
            .uh-box { pointer-events: auto; display: flex; flex-direction: column; width: 100%; max-width: 44rem; max-height: calc(100vh - 32px); border-radius: 20px; background: #fff; box-shadow: 0 24px 80px rgba(0,0,0,.28); overflow: hidden; }
            .uh-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; padding: 18px 22px 14px; border-bottom: 1px solid #ececf0; }
            .uh-head h3 { margin: 0; font-size: 18px; font-weight: 650; color: #191a20; }
            .uh-head p { margin: 2px 0 0; font-size: 13px; color: #6b6e78; }
            .uh-close { border: 0; border-radius: 999px; background: #f0f0f5; padding: 6px 14px; font-size: 13px; font-weight: 600; color: #333; cursor: pointer; }
            .uh-body { overflow-y: auto; padding: 18px 22px 22px; background: #f5f5f7; }
            .uh { font-family: 'Noto Nastaliq Urdu', 'Jameel Noori Nastaleeq', 'Noto Naskh Arabic', Tahoma, serif; font-size: 17px; line-height: 2.7; color: #1d1d1f; direction: rtl; text-align: right; }
            .uh section { margin-bottom: 14px; padding: 14px 22px; background: #fff; border: 1px solid #e5e5ea; border-radius: 14px; }
            .uh h2 { margin: 0 0 6px; padding-bottom: 4px; border-bottom: 2px solid #e8edf7; font-size: 21px; font-weight: 700; line-height: 2.2; color: #1e3a8a; }
            .uh p { margin: 6px 0; }
            .uh ol, .uh ul { margin: 4px 0; padding-inline-start: 26px; }
            .uh ol { list-style: decimal; } .uh ul { list-style: disc; } .uh li { margin: 4px 0; }
            .uh .tipbox { background: #eff6ff; border-color: #bfdbfe; }
            .uh bdi, .uh .en { direction: ltr; unicode-bidi: isolate; display: inline-block; padding: 0 7px; border-radius: 7px; background: #eef4ff; color: #0b3d91; font-family: 'Inter', -apple-system, Arial, sans-serif; font-size: 13px; font-weight: 600; line-height: 1.6; vertical-align: .12em; white-space: nowrap; }
        </style>
    @endpush
@endonce

<div class="no-print print:hidden" x-data="{ open: false }" x-on:urdu-help.window="open = true; $nextTick(() => $refs.close.focus({ preventScroll: true }))" x-on:keydown.escape.window="open = false">
    <div x-show="open" x-cloak class="uh-scrim" x-transition.opacity.duration.200ms @click="open = false"></div>
    <div x-show="open" x-cloak class="uh-wrap" role="dialog" aria-modal="true" aria-labelledby="uh-title"
        x-transition:enter="duration-300 [transition-timing-function:cubic-bezier(.23,1,.32,1)]" x-transition:enter-start="opacity-0 translate-y-3 scale-[.97]" x-transition:enter-end="opacity-100 translate-y-0 scale-100"
        x-transition:leave="duration-150 ease-out" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0">
        <div class="uh-box" @click.outside="open = false">
            <div class="uh-head">
                <div>
                    <h3 id="uh-title">Help: {{ $title }}</h3>
                    <p>How this screen works, in Urdu</p>
                </div>
                <div style="display:flex;gap:8px">
                    @if ($guide)
                        <a href="{{ $guide }}" class="uh-close" style="text-decoration:none">Full guide</a>
                    @endif
                    <button type="button" class="uh-close" x-ref="close" @click="open = false">Close</button>
                </div>
            </div>
            <div class="uh-body">
                <div class="uh" lang="ur" dir="rtl">
                    <section>
                        <h2>یہ صفحہ کیا ہے؟</h2>
                        <p>{!! $what !!}</p>
                    </section>
                    @if ($steps)
                        <section>
                            <h2>کام کا طریقہ</h2>
                            <ol>
                                @foreach ($steps as $step)
                                    <li>{!! $step !!}</li>
                                @endforeach
                            </ol>
                        </section>
                    @endif
                    @if ($tips)
                        <section class="tipbox">
                            <h2>یاد رکھیں</h2>
                            <ul>
                                @foreach ($tips as $tip)
                                    <li>{!! $tip !!}</li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
