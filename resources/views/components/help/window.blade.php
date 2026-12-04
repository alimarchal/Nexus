{{--
    The Urdu Help window of a module (after Moon Traders' register help): <x-help.window guide="account-opening-new" topic="steps" />.
    Opened by <x-help.button /> (on the topic that fits the screen) or by a small <x-help.info topic="..." /> next to a
    field or a panel, which opens it on that topic, briefly highlighted. The topics are the same as the full guide's
    (help/topics/{guide}.blade.php), without the screenshots, and are loaded from help.topics the first time the window
    opens, so the screen itself carries none of the help text. "Full guide" opens the guide with screenshots.
--}}
@props(['guide', 'topic' => 'what'])

@php($definition = \App\Support\HelpGuides::get($guide))

<x-help.style />

@if ($definition)
    <div class="print:hidden" x-data="{
            open: false,
            state: 'idle',
            async load() {
                if (this.state === 'ready' || this.state === 'loading') { return; }
                this.state = 'loading';
                try {
                    const response = await fetch(this.$root.dataset.helpTopics, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' } });
                    if (! response.ok) { throw new Error(response.status); }
                    this.$refs.content.innerHTML = await response.text();
                    this.state = 'ready';
                } catch (error) {
                    this.state = 'failed';
                }
            },
            async go(topic) {
                this.open = true;
                await this.load();
                setTimeout(() => {
                    const body = this.$refs.body;
                    const target = topic ? body.querySelector('[data-topic=&quot;' + topic + '&quot;]') : null;
                    body.querySelectorAll('.rgh-hit').forEach((el) => el.classList.remove('rgh-hit'));
                    const top = target ? target.getBoundingClientRect().top - body.getBoundingClientRect().top + body.scrollTop - 12 : 0;
                    body.scrollTo({ top: top, behavior: 'instant' });
                    if (target) { target.classList.add('rgh-hit'); }
                    this.$refs.close.focus({ preventScroll: true });
                }, 60);
            },
        }"
        x-on:nx-help.window="go($event.detail && $event.detail.topic ? $event.detail.topic : @js($topic))"
        x-on:keydown.escape.window="open = false" data-help-window="{{ $guide }}" data-help-topics="{{ route('help.topics', $guide) }}">
        <div x-show="open" x-cloak class="rgh-scrim" x-transition.opacity.duration.200ms @click="open = false"></div>
        <div x-show="open" x-cloak x-trap.inert.noscroll="open" class="rgh-wrap" role="dialog" aria-modal="true" aria-labelledby="rgh-title-{{ $guide }}"
            x-transition:enter="duration-300 [transition-timing-function:cubic-bezier(.23,1,.32,1)]" x-transition:enter-start="opacity-0 translate-y-3 scale-[.97]" x-transition:enter-end="opacity-100 translate-y-0 scale-100"
            x-transition:leave="duration-150 ease-out" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0">
            <div class="rgh-box" @click.outside="open = false">
                <div class="rgh-head">
                    <div>
                        <h3 id="rgh-title-{{ $guide }}">Help: {{ $definition['title'] }}</h3>
                        <p>How it works, in Urdu</p>
                    </div>
                    <div class="rgh-actions">
                        <a href="{{ route('help.show', $guide) }}" class="rgh-guide" target="_blank" rel="noopener">Full guide with screenshots</a>
                        <button type="button" class="rgh-close" x-ref="close" @click="open = false" aria-label="Close">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12" /></svg>
                        </button>
                    </div>
                </div>
                <div class="rgh-body" x-ref="body">
                    <div class="bh" lang="ur" dir="rtl">
                        <p x-show="state === 'loading'" class="rgh-state">مدد لوڈ ہو رہی ہے…</p>
                        <p x-show="state === 'failed'" x-cloak class="rgh-state">مدد لوڈ نہیں ہو سکی۔ <a href="{{ route('help.show', $guide) }}" target="_blank" rel="noopener">پوری گائیڈ کھولیں</a></p>
                        <div x-ref="content" data-help-content></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endif
