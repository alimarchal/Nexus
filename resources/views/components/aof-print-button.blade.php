{{--
    Print an account opening form (old or new) straight from this page (issue #301): the print copy is loaded into a
    hidden frame and the browser's print window is opened on it, with no extra tab. Opening the print window is what
    counts as a print, so it is recorded then; "View copy" opens the copy in a tab to read and is not counted.
    variant: "button" (Print form + View copy), "more" (both in a "More" drop-down, for a page header), "icon" (a print
    icon) or "menu" (a labelled item in a row's actions menu).
--}}
@props(['request', 'variant' => 'button'])

@php
    $printConfig = [
        'copyUrl' => route('account-openings.print', $request),
        'recordUrl' => route('account-openings.print.record', $request),
    ];
@endphp

<span x-data="aofPrintButton(@js($printConfig))" class="{{ in_array($variant, ['icon', 'menu'], true) ? 'contents' : 'inline-flex flex-wrap items-center gap-2' }}" data-aof-print data-record-url="{{ $printConfig['recordUrl'] }}">
    @if ($variant === 'icon')
        <button type="button" @click="print()" :disabled="busy" class="ak-icon" :title="error || (busy ? 'Preparing print…' : 'Print form')"
            title="Print form" aria-label="Print {{ $request->request_number }}" data-aof-print-button>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" :class="busy && 'animate-pulse'"><path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0 .229 2.523a1.125 1.125 0 0 1-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0 0 21 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 0 0-1.913-.247M6.34 18H5.25A2.25 2.25 0 0 1 3 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 0 1 1.913-.247m10.5 0a48.536 48.536 0 0 0-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5Zm-3 0h.008v.008H15V10.5Z" /></svg>
        </button>
    @elseif ($variant === 'more')
        <span class="ak-menu" x-data="{ open: false }" @keydown.escape="open = false" @click.outside="open = false">
            <button type="button" class="ak-btn ak-btn-outline" @click="open = ! open" :aria-expanded="open" aria-haspopup="menu" data-aof-more>
                More <svg class="size-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" /></svg>
            </button>
            <span class="ak-menu-list" role="menu" x-show="open" x-cloak style="display:none">
                <button type="button" role="menuitem" @click="open = false; print()" :disabled="busy" data-aof-print-button
                    x-text="busy ? 'Preparing print…' : 'Print form'">Print form</button>
                <a role="menuitem" href="{{ $printConfig['copyUrl'] }}" target="_blank" rel="noopener" @click="open = false" data-aof-view-copy>View copy</a>
            </span>
        </span>
    @elseif ($variant === 'menu')
        <button type="button" role="menuitem" @click="print()" :disabled="busy" title="Print form" aria-label="Print {{ $request->request_number }}" data-aof-print-button>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" :class="busy && 'animate-pulse'"><path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0 .229 2.523a1.125 1.125 0 0 1-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0 0 21 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 0 0-1.913-.247M6.34 18H5.25A2.25 2.25 0 0 1 3 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 0 1 1.913-.247m10.5 0a48.536 48.536 0 0 0-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5Zm-3 0h.008v.008H15V10.5Z" /></svg>
            <span x-text="busy ? 'Preparing print…' : 'Print form'">Print form</span>
        </button>
    @else
        <button type="button" @click="print()" :disabled="busy" class="ak-btn ak-btn-outline" data-aof-print-button
            x-text="busy ? 'Preparing print…' : 'Print form'">Print form</button>
        <a href="{{ $printConfig['copyUrl'] }}" target="_blank" rel="noopener" class="ak-btn ak-btn-outline" data-aof-view-copy>View copy</a>
    @endif
    <span x-show="error" x-cloak x-text="error" role="alert" class="text-xs font-semibold text-red-700"></span>
</span>

@once
    <script>
        function aofPrintButton(config) {
            return {
                busy: false,
                error: '',
                print() {
                    if (this.busy) {
                        return;
                    }
                    this.busy = true;
                    this.error = '';

                    const frame = document.createElement('iframe');
                    frame.setAttribute('aria-hidden', 'true');
                    frame.tabIndex = -1;
                    frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;';
                    const fail = (message) => {
                        clearTimeout(timer);
                        this.error = message;
                        this.busy = false;
                        frame.remove();
                    };
                    const timer = setTimeout(() => fail('The print copy took too long to load. Try again.'), 30000);

                    frame.onload = async () => {
                        clearTimeout(timer);
                        let copy;
                        try {
                            copy = frame.contentWindow;
                            // A login page or an error page is not the print copy.
                            if (! copy.document.querySelector('[data-print-copy]')) {
                                return fail('The print copy could not be loaded. Refresh the page and try again.');
                            }
                        } catch (e) {
                            return fail('The print copy could not be loaded. Refresh the page and try again.');
                        }

                        // Pictures (signatures, uploads) must be in before printing, or they print blank.
                        await Promise.all([...copy.document.images].map((img) => img.complete ? null : new Promise((done) => { img.onload = img.onerror = done; })));
                        await this.record();

                        this.busy = false;
                        copy.addEventListener('afterprint', () => setTimeout(() => frame.remove(), 500));
                        copy.focus();
                        copy.print();
                    };
                    frame.onerror = () => fail('The print copy could not be loaded. Try again.');
                    frame.src = config.copyUrl;
                    document.body.appendChild(frame);
                },
                async record() {
                    try {
                        const response = await fetch(config.recordUrl, {
                            method: 'POST',
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '' },
                        });
                        if (response.ok) {
                            const payload = await response.json();
                            document.querySelectorAll('[data-print-count]').forEach((el) => { el.textContent = payload.print_count_label; });
                        }
                    } catch (e) {
                        // The print still goes ahead; only its count could not be written.
                    }
                },
            };
        }
    </script>
@endonce
