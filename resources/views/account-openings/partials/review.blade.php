{{--
    Review referrals and field-level comments (both form editions).

    - "Send for review" (permission "forward account openings"): to a division and/or a named person, with a purpose.
      The request is on hold until it comes back: no edit, workflow step or core banking push.
    - The reviewer (permission "comment account openings", only while it is with them) gets a speech-bubble icon next to
      every field label of the page. Each opens a small window for observations / objections on that field. Comments
      are saved as drafts while typing (only the author sees drafts) and published together with "Submit comments".
    - The reviewer returns it (to the sender, or to whoever forwarded it) or forwards it on. The sender may recall it.
    - Everyone who sees the request sees the submitted comments (a count badge on the field) and may resolve them.
--}}
@php
    $review = app(\App\Services\AccountOpeningReview::class);
    $reviewUser = auth()->user();
    $openReferral = $accountOpeningRequest->openReferral();
    $canRefer = $review->canRefer($accountOpeningRequest, $reviewUser);
    $isReviewer = $openReferral && $openReferral->isRecipient($reviewUser);
    $canComment = $review->canComment($accountOpeningRequest, $reviewUser);
    $canForward = $isReviewer && $reviewUser->can('forward account openings');
    $isSender = $openReferral && ($openReferral->isSender($reviewUser) || $reviewUser->is_super_admin === 'Yes');
    $referralHistory = $accountOpeningRequest->referrals()->with(['fromUser:id,name', 'fromDivision:id,name,short_name', 'toUser:id,name', 'toDivision:id,name,short_name', 'responder:id,name'])->withCount('comments')->get();
    $publishedComments = $accountOpeningRequest->comments()->where('status', '!=', 'draft')->with(['user:id,name', 'resolver:id,name'])->get();
    $recipients = ($canRefer || $canForward) ? $review->recipients($reviewUser) : null;
    $showPanel = $canRefer || $openReferral || $referralHistory->isNotEmpty() || $publishedComments->isNotEmpty();
@endphp

@if ($showPanel)
    @once
        <style>
            .nx-dialog { width: min(640px, calc(100vw - 24px)); max-height: calc(100dvh - 24px); border: 0; border-radius: 14px; padding: 0; box-shadow: 0 24px 60px rgba(15, 23, 42, .35); }
            .nx-dialog::backdrop { background: rgba(15, 23, 42, .45); }
            .nx-dialog-body { padding: 20px; overflow-y: auto; max-height: calc(100dvh - 24px); }
            .nx-dialog-x { font-size: 24px; line-height: 1; color: #64748b; width: 32px; height: 32px; border-radius: 8px; }
            .nx-dialog-x:hover { background: #f1f5f9; }
            .aof-cpin { display: inline-flex; align-items: center; gap: 2px; margin-inline-start: 6px; border: 1px solid #cbd5e1; border-radius: 999px; padding: 0 6px; font-size: 11px; line-height: 18px; background: #fff; color: #1e3a8a; cursor: pointer; vertical-align: middle; }
            .aof-cpin:hover, .aof-cpin:focus-visible { background: #eff6ff; border-color: #1e3a8a; outline: none; }
            .aof-cpin.has-objection { border-color: #fca5a5; background: #fef2f2; color: #991b1b; }
            .aof-cpin.has-comment { border-color: #93c5fd; background: #eff6ff; }
            .aof-cflash { animation: aof-cflash 1.6s ease-out; border-radius: 6px; }
            @keyframes aof-cflash { 0% { background: #fde68a; } 100% { background: transparent; } }
            @media print { .aof-cpin { display: none; } }
        </style>
        <script>
            function aofReview(config) {
                return {
                    config,
                    comments: [],
                    field: null,
                    draft: { id: null, kind: 'observation', body: '' },
                    state: 'idle',
                    message: '',
                    async boot() {
                        await this.load();
                        this.pins();
                        if (location.hash === '#review') { this.$el.scrollIntoView({ behavior: 'smooth' }); }
                    },
                    headers() { return { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json', 'Content-Type': 'application/json' }; },
                    async load() {
                        const response = await fetch(this.config.listUrl, { headers: { 'Accept': 'application/json' } });
                        if (response.ok) { const data = await response.json(); this.comments = data.comments; this.config.canComment = data.can_comment; }
                        this.refreshPins();
                    },
                    drafts() { return this.comments.filter(c => c.status === 'draft' && c.mine).length; },
                    forField(key) { return this.comments.filter(c => c.field_key === key); },
                    keyOf(dt) {
                        const value = dt.parentElement.querySelector('[data-value]')?.dataset.value;
                        if (value) { return value; }
                        const section = dt.closest('[data-section]')?.dataset.section || this.slug(dt.closest('section, div.shadow-xl, .bg-white')?.querySelector('h3')?.textContent || 'form');
                        return section + '.' + this.slug(dt.textContent);
                    },
                    slug(text) { return (text || '').toLowerCase().replace(/\*/g, '').trim().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '').slice(0, 60) || 'field'; },
                    pins() {
                        document.querySelectorAll('main dl dt, .ak-page dl dt').forEach(dt => {
                            if (dt.closest('[data-no-comment]') || dt.dataset.pinned || ! dt.nextElementSibling || dt.nextElementSibling.tagName !== 'DD') { return; }
                            dt.dataset.pinned = '1';
                            const label = dt.textContent.replace(/\s+/g, ' ').replace(/\*$/, '').trim();
                            const section = (dt.closest('[data-section]')?.querySelector('h3') || dt.closest('section, div.shadow-xl, .bg-white')?.querySelector('h3'))?.textContent.trim() || null;
                            const key = this.keyOf(dt);
                            const pin = document.createElement('button');
                            pin.type = 'button';
                            pin.className = 'aof-cpin';
                            pin.dataset.commentPin = key;
                            pin.setAttribute('aria-label', 'Comments on ' + label);
                            pin.addEventListener('click', () => this.openField({ key, label, section }));
                            dt.appendChild(pin);
                        });
                        this.refreshPins();
                    },
                    refreshPins() {
                        document.querySelectorAll('[data-comment-pin]').forEach(pin => {
                            const list = this.forField(pin.dataset.commentPin);
                            pin.hidden = ! this.config.canComment && ! list.length;
                            pin.classList.toggle('has-comment', list.length > 0);
                            pin.classList.toggle('has-objection', list.some(c => c.kind === 'objection' && c.status !== 'resolved'));
                            pin.textContent = '💬' + (list.length ? ' ' + list.length : '');
                        });
                    },
                    openField(field) {
                        this.field = field;
                        const mine = this.forField(field.key).find(c => c.status === 'draft' && c.mine);
                        this.draft = mine ? { id: mine.id, kind: mine.kind, body: mine.body } : { id: null, kind: 'observation', body: '' };
                        this.state = 'idle';
                        this.$refs.fieldDialog.showModal();
                    },
                    startNew() { this.draft = { id: null, kind: 'observation', body: '' }; this.state = 'idle'; },
                    jump(key) {
                        const pin = document.querySelector('[data-comment-pin="' + CSS.escape(key) + '"]');
                        if (! pin) { return; }
                        const row = pin.closest('div') || pin;
                        row.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        row.classList.add('aof-cflash');
                        setTimeout(() => row.classList.remove('aof-cflash'), 1700);
                    },
                    async save(explicit = false) {
                        if (! this.config.canComment || ! this.field) { return; }
                        if (this.draft.body.trim().length < 2) { if (explicit) { this.state = 'error'; this.message = 'Write the comment first.'; } return; }
                        this.state = 'saving';
                        try {
                            const response = await fetch(this.config.saveUrl, { method: 'POST', headers: this.headers(), body: JSON.stringify({ id: this.draft.id, field_key: this.field.key, field_label: this.field.label, section: this.field.section, kind: this.draft.kind, body: this.draft.body }) });
                            const data = await response.json();
                            if (! response.ok) { throw new Error(data.message || 'Not saved.'); }
                            this.draft.id = data.comment.id;
                            this.comments = [...this.comments.filter(c => c.id !== data.comment.id), data.comment];
                            this.state = 'saved';
                            this.refreshPins();
                        } catch (error) { this.state = 'error'; this.message = error.message; }
                    },
                    async remove(comment) {
                        if (! confirm('Delete this unsent comment?')) { return; }
                        const response = await fetch(this.config.deleteUrl + '/' + comment.id, { method: 'DELETE', headers: this.headers() });
                        if (response.ok) {
                            this.comments = this.comments.filter(c => c.id !== comment.id);
                            if (this.draft.id === comment.id) { this.startNew(); }
                            this.refreshPins();
                        }
                    },
                };
            }
        </script>
    @endonce
    <div id="review" class="bg-white shadow-sm rounded-lg border border-gray-200 p-5 mt-4 print:hidden" data-review-panel data-no-comment
        x-data="aofReview(@js([
            'listUrl' => route('account-openings.comments.index', $accountOpeningRequest),
            'saveUrl' => route('account-openings.comments.save', $accountOpeningRequest),
            'deleteUrl' => url('workspace/account-openings/'.$accountOpeningRequest->id.'/comments'),
            'submitUrl' => route('account-openings.comments.submit', $accountOpeningRequest),
            'canComment' => $canComment,
        ]))" x-init="boot()">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h3 class="flex items-center gap-2 text-base font-bold text-gray-900">Review and comments <x-help.info topic="referral" label="Sending for review" /></h3>
                <p class="text-sm text-gray-600 mt-0.5">Send the request to another division (Compliance, Risk …) for observations before it moves on.</p>
            </div>
            @if ($openReferral)
                <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold bg-amber-100 text-amber-800" data-on-hold>On hold · with {{ $openReferral->recipientName() }}</span>
            @endif
        </div>

        @if ($openReferral)
            <div class="mt-3 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                <strong>{{ $openReferral->senderName() }}</strong> sent this to <strong>{{ $openReferral->recipientName() }}</strong> on {{ $openReferral->created_at?->bank()->format('d-m-Y H:i') }}
                @if ($openReferral->priority !== 'normal') · <strong>{{ ucfirst($openReferral->priority) }}</strong>@endif
                @if ($openReferral->due_at) · due {{ $openReferral->due_at->bank()->format('d-m-Y') }}@endif
                <div class="mt-1 whitespace-pre-line">{{ $openReferral->purpose }}</div>
            </div>
        @endif

        <div class="flex flex-wrap gap-2 mt-4">
            @if ($canRefer)
                <button type="button" class="ak-btn ak-btn-primary" @click="$refs.referDialog.showModal()" data-refer-open>Send for review</button>
            @endif
            @if ($canComment)
                <button type="button" class="ak-btn ak-btn-primary" @click="openField({ key: 'general', label: 'Whole form', section: null })" data-comment-general>Comment on the whole form</button>
                <form method="POST" action="{{ route('account-openings.comments.submit', $accountOpeningRequest) }}">
                    @csrf
                    <button type="submit" class="ak-btn ak-btn-success" :disabled="! drafts()" data-comments-submit x-text="'Submit comments (' + drafts() + ')'">Submit comments</button>
                </form>
            @endif
            @if ($isReviewer)
                <button type="button" class="ak-btn ak-btn-outline" @click="$refs.returnDialog.showModal()" data-referral-return>Return {{ $openReferral->parent ? 'to '.$openReferral->parent->recipientName() : 'to '.$openReferral->senderName() }}</button>
            @endif
            @if ($canForward)
                <button type="button" class="ak-btn ak-btn-outline" @click="$refs.forwardDialog.showModal()" data-referral-forward>Forward to someone else</button>
            @endif
            @if ($isSender && ! $isReviewer)
                <form method="POST" action="{{ route('account-openings.referrals.recall', [$accountOpeningRequest, $openReferral]) }}" x-data @submit="if (! confirm('Recall it from {{ addslashes($openReferral->recipientName()) }}?')) $event.preventDefault()">
                    @csrf
                    <button type="submit" class="ak-btn ak-btn-danger-outline" data-referral-recall>Recall</button>
                </form>
            @endif
        </div>

        @if ($canComment)
            <p class="mt-3 text-sm text-blue-900 bg-blue-50 border border-blue-200 rounded-md px-3 py-2" data-review-mode>
                <strong>Review mode.</strong> Click the <span aria-hidden="true">💬</span> next to any field to note an observation or an objection. Comments are saved as you type and stay private until you press <strong>Submit comments</strong>. You cannot change the form.
            </p>
        @endif

        {{-- Published comments --}}
        @if ($publishedComments->isNotEmpty())
            <div class="overflow-x-auto mt-4">
                <table class="min-w-full text-sm" data-comment-list>
                    <thead><tr class="text-left text-xs uppercase tracking-wide text-gray-500 border-b"><th class="py-2 pr-3">Field</th><th class="py-2 pr-3">Type</th><th class="py-2 pr-3">Comment</th><th class="py-2 pr-3">By</th><th class="py-2">Status</th></tr></thead>
                    <tbody>
                        @foreach ($publishedComments as $comment)
                            <tr class="border-b border-gray-100 align-top">
                                <td class="py-2 pr-3"><button type="button" class="ak-primary-link text-left" @click="jump(@js($comment->field_key))">{{ $comment->field_label ?: $comment->field_key }}</button>@if ($comment->section)<div class="text-xs text-gray-500">{{ $comment->section }}</div>@endif</td>
                                <td class="py-2 pr-3"><span class="ak-status {{ $comment->kind === 'objection' ? 'ak-status-red' : 'ak-status-blue' }}">{{ ucfirst($comment->kind) }}</span></td>
                                <td class="py-2 pr-3 whitespace-pre-line max-w-md">{{ $comment->body }}</td>
                                <td class="py-2 pr-3 whitespace-nowrap">{{ $comment->user?->name }}<div class="text-xs text-gray-500">{{ $comment->submitted_at?->bank()->format('d-m-Y H:i') }}</div></td>
                                <td class="py-2">
                                    @if ($comment->status === 'resolved')
                                        <span class="ak-status ak-status-green">Resolved</span>
                                        <div class="text-xs text-gray-600 mt-1">{{ $comment->resolver?->name }}, {{ $comment->resolved_at?->bank()->format('d-m-Y') }}: {{ $comment->resolution }}</div>
                                    @elseif (! $isReviewer)
                                        <form method="POST" action="{{ route('account-openings.comments.resolve', [$accountOpeningRequest, $comment]) }}" class="flex gap-1" data-comment-resolve>
                                            @csrf
                                            <input type="text" name="resolution" required maxlength="2000" placeholder="How was it dealt with?" class="rounded-md border-gray-300 text-xs w-40">
                                            <button type="submit" class="ak-btn ak-btn-sm ak-btn-outline">Resolve</button>
                                        </form>
                                    @else
                                        <span class="ak-status ak-status-amber">Open</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        {{-- Referral history --}}
        @if ($referralHistory->isNotEmpty())
            <details class="mt-4" @if ($openReferral) open @endif>
                <summary class="cursor-pointer text-sm font-semibold text-gray-700">Review history ({{ $referralHistory->count() }})</summary>
                <ol class="mt-2 border-s-2 border-gray-200 ps-4 space-y-3 text-sm" data-referral-history>
                    @foreach ($referralHistory as $referral)
                        <li>
                            <div class="font-semibold">{{ $referral->senderName() }} → {{ $referral->recipientName() }}
                                <span class="ak-status {{ $referral->isOpen() ? 'ak-status-amber' : 'ak-status-slate' }} ms-1">{{ $referral->statusLabel() }}</span></div>
                            <div class="text-xs text-gray-500">{{ $referral->created_at?->bank()->format('d-m-Y H:i') }} · stage {{ $referral->stage }} · {{ $referral->comments_count }} comment(s)</div>
                            <div class="whitespace-pre-line">{{ $referral->purpose }}</div>
                            @if ($referral->responded_at)
                                <div class="text-xs text-gray-600 mt-1">{{ $referral->responder?->name }}, {{ $referral->responded_at->bank()->format('d-m-Y H:i') }}{{ $referral->response ? ': '.$referral->response : '' }}</div>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </details>
        @endif

        {{-- Dialogs --}}
        @if ($canRefer || $canForward)
            @foreach (array_filter(['refer' => $canRefer, 'forward' => $canForward]) as $mode => $on)
                <dialog x-ref="{{ $mode }}Dialog" class="nx-dialog" aria-labelledby="{{ $mode }}-title" data-{{ $mode }}-dialog>
                    <form method="POST" action="{{ $mode === 'refer' ? route('account-openings.referrals.store', $accountOpeningRequest) : route('account-openings.referrals.forward', [$accountOpeningRequest, $openReferral]) }}" class="nx-dialog-body" x-data="{ division: '', person: '' }">
                        @csrf
                        <div class="flex items-start justify-between gap-3">
                            <h4 id="{{ $mode }}-title" class="text-lg font-bold">{{ $mode === 'refer' ? 'Send for review' : 'Forward to someone else' }}</h4>
                            <button type="button" class="nx-dialog-x" @click="$el.closest('dialog').close()" aria-label="Close">×</button>
                        </div>
                        <p class="text-sm text-gray-600 mt-1">The request is on hold until it comes back. The reviewer can only comment, never change it.</p>
                        <div class="grid gap-3 sm:grid-cols-2 mt-4">
                            <label class="text-sm"><span class="block font-semibold mb-1">Division</span>
                                <select name="to_division_id" x-model="division" class="w-full rounded-md border-gray-300 text-sm">
                                    <option value="">—</option>
                                    @foreach ($recipients['divisions'] as $division)<option value="{{ $division->id }}">{{ $division->short_name ? $division->short_name.' — ' : '' }}{{ $division->name }}</option>@endforeach
                                </select></label>
                            <label class="text-sm"><span class="block font-semibold mb-1">Person (optional)</span>
                                <select name="to_user_id" x-model="person" class="w-full rounded-md border-gray-300 text-sm">
                                    <option value="">Anyone in the division</option>
                                    @foreach ($recipients['users'] as $person)
                                        <option value="{{ $person->id }}" x-show="! division || division == '{{ $person->division_id }}'">{{ $person->name }}{{ $person->division ? ' ('.($person->division->short_name ?: $person->division->name).')' : '' }}</option>
                                    @endforeach
                                </select></label>
                            <label class="text-sm"><span class="block font-semibold mb-1">Priority</span>
                                <select name="priority" class="w-full rounded-md border-gray-300 text-sm"><option value="normal">Normal</option><option value="high">High</option><option value="urgent">Urgent</option></select></label>
                            <label class="text-sm"><span class="block font-semibold mb-1">Reply by (optional)</span>
                                <input type="date" name="due_at" min="{{ \App\Support\BankTime::today() }}" class="w-full rounded-md border-gray-300 text-sm"></label>
                        </div>
                        <label class="block text-sm mt-3"><span class="block font-semibold mb-1">What should they look at? <span class="text-red-600">*</span></span>
                            <textarea name="purpose" required minlength="5" maxlength="2000" rows="4" class="w-full rounded-md border-gray-300 text-sm" placeholder="e.g. High-risk customer: please check the source of funds and the PEP declaration."></textarea></label>
                        @if ($mode === 'forward')
                            <label class="block text-sm mt-3"><span class="block font-semibold mb-1">Your note (optional)</span>
                                <textarea name="note" maxlength="2000" rows="2" class="w-full rounded-md border-gray-300 text-sm"></textarea></label>
                        @endif
                        <div class="flex justify-end gap-2 mt-4">
                            <button type="button" class="ak-btn ak-btn-outline" @click="$el.closest('dialog').close()">Cancel</button>
                            <button type="submit" class="ak-btn ak-btn-primary" :disabled="! division && ! person" data-{{ $mode }}-submit>{{ $mode === 'refer' ? 'Send' : 'Forward' }}</button>
                        </div>
                    </form>
                </dialog>
            @endforeach
        @endif

        @if ($isReviewer)
            <dialog x-ref="returnDialog" class="nx-dialog" aria-labelledby="return-title" data-return-dialog>
                <form method="POST" action="{{ route('account-openings.referrals.return', [$accountOpeningRequest, $openReferral]) }}" class="nx-dialog-body">
                    @csrf
                    <div class="flex items-start justify-between gap-3">
                        <h4 id="return-title" class="text-lg font-bold">Return with your review</h4>
                        <button type="button" class="nx-dialog-x" @click="$el.closest('dialog').close()" aria-label="Close">×</button>
                    </div>
                    <p class="text-sm text-gray-600 mt-1">Unsent comments are submitted with it (<span x-text="drafts()"></span>).</p>
                    <label class="block text-sm mt-3"><span class="block font-semibold mb-1">Conclusion (optional)</span>
                        <textarea name="response" maxlength="2000" rows="4" class="w-full rounded-md border-gray-300 text-sm" placeholder="e.g. No objection after the PEP declaration is corrected."></textarea></label>
                    <div class="flex justify-end gap-2 mt-4">
                        <button type="button" class="ak-btn ak-btn-outline" @click="$el.closest('dialog').close()">Cancel</button>
                        <button type="submit" class="ak-btn ak-btn-primary" data-return-submit>Return</button>
                    </div>
                </form>
            </dialog>
        @endif

        {{-- One field's comments --}}
        <dialog x-ref="fieldDialog" class="nx-dialog" aria-labelledby="field-comment-title" data-field-dialog @close="field = null">
            <div class="nx-dialog-body" x-show="field">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h4 id="field-comment-title" class="text-lg font-bold" x-text="field?.label"></h4>
                        <p class="text-xs text-gray-500" x-text="field?.section"></p>
                    </div>
                    <button type="button" class="nx-dialog-x" @click="$refs.fieldDialog.close()" aria-label="Close">×</button>
                </div>
                <ul class="mt-3 space-y-2 max-h-64 overflow-y-auto">
                    <template x-for="comment in forField(field?.key)" :key="comment.id">
                        <li class="rounded-md border p-2 text-sm" :class="comment.kind === 'objection' ? 'border-red-200 bg-red-50' : 'border-blue-200 bg-blue-50'">
                            <div class="flex justify-between gap-2 text-xs text-gray-600">
                                <span><strong x-text="comment.kind === 'objection' ? 'Objection' : 'Observation'"></strong> · <span x-text="comment.author"></span><span x-show="comment.status === 'draft'"> · draft (only you)</span></span>
                                <button type="button" class="text-red-700" x-show="comment.status === 'draft' && comment.mine" @click="remove(comment)">Delete</button>
                            </div>
                            <p class="whitespace-pre-line mt-1" x-text="comment.body"></p>
                            <p class="text-xs text-green-800 mt-1" x-show="comment.status === 'resolved'" x-text="'Resolved by ' + comment.resolved_by + ': ' + comment.resolution"></p>
                        </li>
                    </template>
                    <li class="text-sm text-gray-500" x-show="! forField(field?.key).length">No comments on this field yet.</li>
                </ul>
                <template x-if="config.canComment">
                    <div class="mt-4 border-t pt-3">
                        <div class="flex gap-4 text-sm">
                            <label class="inline-flex items-center gap-1"><input type="radio" value="observation" x-model="draft.kind"> Observation</label>
                            <label class="inline-flex items-center gap-1"><input type="radio" value="objection" x-model="draft.kind"> Objection</label>
                        </div>
                        <textarea x-model="draft.body" @input.debounce.800ms="save()" maxlength="2000" rows="4" class="w-full rounded-md border-gray-300 text-sm mt-2" placeholder="Write your observation or objection on this field…" data-field-comment-body></textarea>
                        <div class="flex items-center justify-between gap-2 mt-2">
                            <span class="text-xs" :class="state === 'error' ? 'text-red-700' : 'text-gray-500'" x-text="{ idle: '', saving: 'Saving…', saved: 'Saved as draft', error: message }[state]" aria-live="polite"></span>
                            <div class="flex gap-2">
                                <button type="button" class="ak-btn ak-btn-sm ak-btn-outline" @click="startNew()" x-show="draft.id">New comment</button>
                                <button type="button" class="ak-btn ak-btn-sm ak-btn-primary" @click="save(true)" data-field-comment-save>Save</button>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </dialog>
    </div>

@endif
