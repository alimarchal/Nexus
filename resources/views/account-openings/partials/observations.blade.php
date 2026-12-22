            {{-- Field observations (workflow): raised at the desk, Compliance or the Operations Manager, answered by the branch with
                 files, closed or reopened at the desk. A raised observation stays a private draft until its author acts. --}}
            @php
                $observations = $observations ?? collect();
                $canRaiseObservation = $canRaiseObservation ?? false;
                $canReplyObservation = $canReplyObservation ?? false;
                $closableObservations = $closableObservations ?? [];
                $observationTone = ['draft' => 'bg-gray-100 text-gray-800', 'open' => 'bg-red-100 text-red-800', 'answered' => 'bg-amber-100 text-amber-900', 'closed' => 'bg-green-100 text-green-800'];
                $observationLabel = ['draft' => 'Draft (only you)', 'open' => 'Open', 'answered' => 'Answered', 'closed' => 'Closed'];
                $openCount = $observations->whereIn('status', ['open', 'answered'])->count();
            @endphp
            @if ($observations->isNotEmpty() || $canRaiseObservation)
                <div id="observations" class="overflow-hidden bg-white p-4 shadow-xl dark:bg-gray-800 sm:rounded-lg sm:p-6" data-observations data-no-comment
                    x-data="aofObservations(@js(['canRaise' => $canRaiseObservation]))" x-init="init()">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-base font-bold uppercase tracking-wide text-green-800">Observations
                            <span class="ms-1 text-xs font-semibold normal-case text-gray-500">{{ $openCount }} open of {{ $observations->where('status', '!=', 'draft')->count() }}</span>
                        </h3>
                        @if ($canRaiseObservation)
                            <button type="button" class="ak-btn ak-btn-primary" @click="openField({ key: '', label: '', section: '' })" data-raise-observation>Raise an observation</button>
                        @endif
                    </div>
                    @if ($canRaiseObservation)
                        <p class="mb-3 text-xs text-gray-600">Use the <b>+ Obs</b> button next to any field of the form to raise an observation on it. Observations stay private drafts until you send the case on with your next action (for example "Send observations to branch").</p>
                    @endif
                    @if ($canReplyObservation && $openCount > 0)
                        <p class="mb-3 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">Answer each observation below (PDF, JPG or PNG files, at most 5 of 5 MB each), then send the case back up with the action above.</p>
                    @endif
                    @if (($canEdit ?? false) && $openCount > 0)
                        @php
                            $correctionSteps = isset($workflow) ? $workflow->correctionSteps($accountOpeningRequest) : null;
                            $editFormTarget = $correctionSteps ? \App\Support\AccountOpeningEditTarget::forField($accountOpeningRequest, $correctionSteps[0]) : \App\Support\AccountOpeningEditTarget::form($accountOpeningRequest);
                        @endphp
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-900" data-observations-edit>
                            <div>
                                <p>Correct the form for the open observations: use <b>Edit</b> next to each one to open the step it is about.</p>
                                @if ($correctionSteps)
                                    <p class="mt-1" data-correction-steps>Only these steps can be changed now: <b>{{ collect($correctionSteps)->map(fn ($key) => \App\Http\Controllers\AccountOpeningController::STEPS[$key])->join(', ') }}</b>. The rest of the form stays as it is.</p>
                                @endif
                            </div>
                            <a href="{{ $editFormTarget['url'] }}" class="ak-btn ak-btn-primary" data-edit-returned-form>Edit form</a>
                        </div>
                    @endif

                    <ol class="space-y-3">
                        @forelse ($observations as $observation)
                            <li class="rounded-lg border border-gray-200 p-3" data-observation="{{ $observation->id }}" data-observation-status="{{ $observation->status }}">
                                <div class="flex flex-wrap items-center gap-2 text-sm">
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $observationTone[$observation->status] ?? 'bg-gray-100 text-gray-800' }}">{{ $observationLabel[$observation->status] ?? $observation->status }}</span>
                                    <span class="font-semibold">{{ $observation->field_label ?: 'Whole form' }}</span>
                                    @if ($observation->section)
                                        <span class="text-xs text-gray-500">{{ $observation->section }}</span>
                                    @endif
                                    @if (($canEdit ?? false) && in_array($observation->status, ['open', 'answered'], true))
                                        @php $editTarget = \App\Support\AccountOpeningEditTarget::forField($accountOpeningRequest, $observation->field_key); @endphp
                                        <a href="{{ $editTarget['url'] }}" class="ak-btn ak-btn-sm ak-btn-outline" data-edit-observation="{{ $observation->id }}" title="Edit {{ $editTarget['label'] }}">Edit: {{ $editTarget['label'] }}</a>
                                    @endif
                                    <span class="ms-auto text-xs text-gray-500">{{ $observation->raised_by_name }}{{ $observation->raised_by_designation ? ', '.$observation->raised_by_designation : '' }}{{ $observation->raised_by_office ? ' · '.$observation->raised_by_office : '' }} · {{ $observation->created_at?->bank()->format('d-m-Y H:i') }}</span>
                                </div>
                                <p class="mt-1 whitespace-pre-line break-words text-sm text-gray-900">{{ $observation->body }}</p>

                                @if ($observation->replies->isNotEmpty())
                                    <ul class="mt-2 space-y-2 border-s-2 border-blue-200 ps-3">
                                        @foreach ($observation->replies as $reply)
                                            <li class="text-sm" data-observation-reply>
                                                <p class="text-xs text-gray-500">{{ $reply->user_name }}{{ $reply->user_designation ? ', '.$reply->user_designation : '' }}{{ $reply->user_office ? ' · '.$reply->user_office : '' }} · {{ $reply->created_at?->bank()->format('d-m-Y H:i') }}</p>
                                                <p class="whitespace-pre-line break-words">{{ $reply->body }}</p>
                                                @foreach ($reply->getMedia(\App\Models\WorkflowObservationReply::COLLECTION) as $file)
                                                    <a href="{{ route('account-openings.observations.attachment', [$accountOpeningRequest, $file->id]) }}" target="_blank" rel="noopener" class="ak-primary-link me-3 inline-block text-xs" data-observation-file>{{ $file->getCustomProperty('original_filename', $file->file_name) }}</a>
                                                @endforeach
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif

                                @if ($observation->status === 'closed')
                                    <p class="mt-2 text-xs text-green-800">Closed by {{ $observation->closed_by_name }}, {{ $observation->closed_at?->bank()->format('d-m-Y H:i') }}{{ $observation->close_note ? ': '.$observation->close_note : '' }}</p>
                                @endif

                                <div class="mt-2 flex flex-wrap items-start gap-2">
                                    @if ($observation->isDraft() && (int) $observation->raised_by === (int) auth()->id())
                                        <details class="w-full sm:w-auto">
                                            <summary class="cursor-pointer text-xs font-semibold text-blue-800">Edit draft</summary>
                                            <form method="POST" action="{{ route('account-openings.observations.update', [$accountOpeningRequest, $observation->id]) }}" class="mt-2 space-y-2">
                                                @csrf @method('PUT')
                                                <textarea name="body" rows="3" maxlength="2000" required class="w-full rounded-md border-gray-400 text-sm" aria-label="Observation">{{ $observation->body }}</textarea>
                                                <button type="submit" class="ak-btn ak-btn-sm ak-btn-primary">Save</button>
                                            </form>
                                        </details>
                                        <form method="POST" action="{{ route('account-openings.observations.destroy', [$accountOpeningRequest, $observation->id]) }}" x-data @submit="if (! confirm('Delete this unsent observation?')) $event.preventDefault()">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="text-xs font-semibold text-red-700">Delete</button>
                                        </form>
                                    @endif

                                    @if ($canReplyObservation && in_array($observation->status, ['open', 'answered'], true))
                                        <form method="POST" action="{{ route('account-openings.observations.reply', [$accountOpeningRequest, $observation->id]) }}" enctype="multipart/form-data" class="w-full space-y-2 rounded-md bg-blue-50/60 p-2" data-observation-reply-form>
                                            @csrf
                                            <label for="reply_{{ $observation->id }}" class="block text-xs font-semibold">Your answer <span class="text-red-600">*</span></label>
                                            <textarea id="reply_{{ $observation->id }}" name="body" rows="2" maxlength="2000" required class="w-full rounded-md border-gray-400 text-sm"></textarea>
                                            <div class="flex flex-wrap items-center gap-2">
                                                <input type="file" name="files[]" multiple accept=".pdf,.jpg,.jpeg,.png" class="min-w-0 max-w-full text-xs" aria-label="Files">
                                                <button type="submit" class="ak-btn ak-btn-sm ak-btn-primary">Send answer</button>
                                            </div>
                                        </form>
                                    @endif

                                    @if (in_array($observation->id, $closableObservations, true))
                                        @if (in_array($observation->status, ['open', 'answered'], true))
                                            <form method="POST" action="{{ route('account-openings.observations.close', [$accountOpeningRequest, $observation->id]) }}" class="flex flex-wrap items-center gap-2" data-observation-close>
                                                @csrf
                                                <input type="text" name="note" maxlength="2000" placeholder="Note (optional)" class="min-w-0 rounded-md border-gray-400 text-sm" aria-label="Closing note">
                                                <button type="submit" class="ak-btn ak-btn-sm ak-btn-success">Close</button>
                                            </form>
                                        @endif
                                        @if (in_array($observation->status, ['answered', 'closed'], true))
                                            <form method="POST" action="{{ route('account-openings.observations.reopen', [$accountOpeningRequest, $observation->id]) }}" class="flex flex-wrap items-center gap-2" data-observation-reopen>
                                                @csrf
                                                <input type="text" name="note" maxlength="2000" required placeholder="Why is it reopened?" class="min-w-0 rounded-md border-gray-400 text-sm" aria-label="Reason for reopening">
                                                <button type="submit" class="ak-btn ak-btn-sm ak-btn-outline">Reopen</button>
                                            </form>
                                        @endif
                                    @endif
                                </div>
                            </li>
                        @empty
                            <li class="text-sm text-gray-500">No observations yet.</li>
                        @endforelse
                    </ol>

                    @if ($canRaiseObservation)
                        <dialog x-ref="raiseDialog" class="nx-dialog" aria-labelledby="raise-observation-title" data-raise-dialog>
                            <form method="POST" action="{{ route('account-openings.observations.store', $accountOpeningRequest) }}" class="nx-dialog-body">
                                @csrf
                                <input type="hidden" name="field_key" :value="field.key">
                                <input type="hidden" name="field_label" :value="field.label">
                                <input type="hidden" name="section" :value="field.section">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <h4 id="raise-observation-title" class="text-lg font-bold" x-text="field.label || 'Observation on the whole form'"></h4>
                                        <p class="text-xs text-gray-500" x-text="field.section"></p>
                                    </div>
                                    <button type="button" class="nx-dialog-x" @click="$refs.raiseDialog.close()" aria-label="Close">×</button>
                                </div>
                                <label for="observation_body" class="mt-3 block text-sm font-semibold">Observation <span class="text-red-600">*</span></label>
                                <textarea id="observation_body" name="body" rows="4" maxlength="2000" required class="mt-1 w-full rounded-md border-gray-300 text-sm" placeholder="What must the branch check or correct?"></textarea>
                                <div class="mt-4 flex justify-end gap-2">
                                    <button type="button" class="ak-btn ak-btn-outline" @click="$refs.raiseDialog.close()">Cancel</button>
                                    <button type="submit" class="ak-btn ak-btn-primary">Save draft</button>
                                </div>
                            </form>
                        </dialog>
                    @endif
                </div>

                @once
                    <style>.aof-opin { margin-inline-start: .35rem; font-size: .65rem; font-weight: 700; color: #92400e; border: 1px solid #fcd34d; background: #fffbeb; border-radius: 9999px; padding: 0 .4rem; line-height: 1.1rem; } .aof-opin:hover { background: #fef3c7; } @media print { .aof-opin { display: none; } }</style>
                    <script>
                        function aofObservations(config) {
                            return {
                                config,
                                field: { key: '', label: '', section: '' },
                                init() { if (this.config.canRaise) { this.$nextTick(() => this.pins()); } },
                                slug(text) { return (text || '').toLowerCase().replace(/\*/g, '').trim().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '').slice(0, 60) || 'field'; },
                                keyOf(dt) {
                                    const value = dt.parentElement.querySelector('[data-value]')?.dataset.value;
                                    if (value) { return value; }
                                    const section = dt.closest('[data-section]')?.dataset.section || this.slug(dt.closest('section, div.shadow-xl, .bg-white')?.querySelector('h3')?.textContent || 'form');
                                    return section + '.' + this.slug(dt.textContent);
                                },
                                pins() {
                                    document.querySelectorAll('main dl dt, .ak-page dl dt').forEach(dt => {
                                        if (dt.closest('[data-no-comment]') || dt.dataset.obsPinned || ! dt.nextElementSibling || dt.nextElementSibling.tagName !== 'DD') { return; }
                                        dt.dataset.obsPinned = '1';
                                        const label = dt.firstChild?.textContent?.replace(/\s+/g, ' ').replace(/\*$/, '').trim() || dt.textContent.trim();
                                        const section = (dt.closest('[data-section]')?.querySelector('h3') || dt.closest('section, div.shadow-xl, .bg-white')?.querySelector('h3'))?.textContent.trim() || '';
                                        const key = this.keyOf(dt);
                                        const pin = document.createElement('button');
                                        pin.type = 'button';
                                        pin.className = 'aof-opin';
                                        pin.textContent = '+ Obs';
                                        pin.setAttribute('aria-label', 'Raise an observation on ' + label);
                                        pin.addEventListener('click', () => this.openField({ key, label, section }));
                                        dt.appendChild(pin);
                                    });
                                },
                                openField(field) { this.field = field; this.$refs.raiseDialog.showModal(); },
                            };
                        }
                    </script>
                @endonce
            @endif
