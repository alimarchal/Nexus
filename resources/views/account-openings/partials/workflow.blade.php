            {{-- The account opening workflow (Settings > Workflows): stage tracker, the actions open to this user, pick,
                 reassign, risk category and reopen. Who may do what is decided by the workflow engine. --}}
            @php
                $instance = $instance ?? $workflow->instance($accountOpeningRequest);
                $actions = $actions ?? collect();
                $stage = $instance?->stage;
                $stageKey = $stage?->key;
                $flags = $instance?->flags ?? [];
                $events = $instance ? \App\Models\WorkflowEvent::query()->where('instance_id', $instance->id)->where('event', 'transition')->orderBy('id')->get() : collect();
                $trackStages = $instance ? $instance->version->stages()->whereIn('kind', ['start', 'work', 'system'])->orderBy('sort')->get() : collect();
                $mainPath = ['maker', 'branch_check', 'desk_review', 'manager_confirm', 'core_banking'];
                $trackStages = $trackStages->filter(fn ($s) => in_array($s->key, $mainPath, true) || $s->key === $stageKey || $events->contains('from_stage_key', $s->key));
                $doneBy = fn (string $key) => $events->where('from_stage_key', $key)->last();
                $submitActions = $actions->whereIn('action', ['submit', 'resubmit']);
                $isResubmission = $submitActions->isNotEmpty() && $workflow->isResubmission($accountOpeningRequest);
                $needsRemarks = $isResubmission && $workflow->resubmissionNeedsRemarks($accountOpeningRequest);
                $resubmissionRemarks = $workflow->lastResubmissionRemarks($accountOpeningRequest);
                $otherActions = $actions->whereNotIn('action', ['submit', 'resubmit']);
                $buttonTone = ['primary' => 'border-transparent bg-green-800 text-white hover:bg-green-900', 'secondary' => 'border-blue-950 bg-white text-blue-950 hover:bg-blue-50', 'danger' => 'border-red-300 bg-white text-red-700 hover:bg-red-50'];
                // Approve first, then the other ways forward, then decline: the main action stands out, decline does not.
                $styleOrder = ['primary' => 0, 'secondary' => 1, 'danger' => 2];
                $otherActions = $otherActions->sortBy(fn ($transition) => $styleOrder[$transition->style ?? 'primary'] ?? 1)->values();
                // One status line: where the case is now, in the bank's words.
                $statusLine = match (true) {
                    $instance === null => \App\Services\AccountOpeningWorkflow::statusLabel($accountOpeningRequest->status),
                    $instance->status === 'completed' => 'Completed: account opened in core banking',
                    $instance->status === 'declined' => 'Declined',
                    $stage?->isSystem() => $accountOpeningRequest->cbs_status === 'failed' ? 'Core banking did not accept it: Operations Manager to retry' : 'Waiting for core banking',
                    $stageKey === 'maker' && $accountOpeningRequest->return_count > 0 => 'Returned to the inputter',
                    $stageKey === 'maker' => 'Draft with the inputter',
                    default => 'Waiting for '.$stage?->name,
                };
                $statusTone = match (true) {
                    $instance?->status === 'completed' => 'text-green-800',
                    $instance?->status === 'declined' => 'text-red-800',
                    $accountOpeningRequest->cbs_status === 'failed' && $stage?->isSystem() => 'text-red-800',
                    default => 'text-blue-950',
                };
                $riskCategories = ($canSetRisk ?? false) ? \App\Models\RiskCategory::query()->active()->get() : collect();
                $reassignTo = ($canReassign ?? false) && ($reassignStage ?? $stage) ? app(\App\Services\Workflow\ActorResolver::class)->reassignableUsers($reassignStage ?? $stage, (int) $accountOpeningRequest->branch_id)->orderBy('name')->get(['id', 'name']) : collect();
            @endphp
            {{-- Action bar: one status line and the actions open to this user, and nothing else, so it stays slim while it is
                 pinned at the top as the form is read. Solid, so the form scrolling under it does not show through. --}}
            <div id="workflow" data-no-comment data-stage="{{ $stageKey }}"
                class="nexus-sticky-under-header z-30 rounded-lg border border-gray-200 bg-white px-4 py-2.5 shadow-sm sm:px-6 dark:bg-gray-800">
                @if (session('error'))
                    <div class="mb-3 rounded-md border border-red-300 bg-red-50 px-4 py-2 text-sm font-semibold text-red-800" role="alert">{{ session('error') }}</div>
                @endif
                @if ($errors->any())
                    <div class="mb-3 rounded-md border border-red-300 bg-red-50 px-4 py-2 text-sm font-semibold text-red-800" role="alert">{{ $errors->first() }}</div>
                @endif

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-2">
                        <span class="flex shrink-0 items-center gap-1 text-xs text-gray-500">Status <x-help.info topic="roles" label="Who does what" /></span>
                        <p class="text-base font-bold {{ $statusTone }}" data-status="{{ $accountOpeningRequest->status }}" @if ($stage && ! $stage->isTerminal()) data-current-stage="{{ $stageKey }}" @endif>{{ $statusLine }}</p>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2" data-actions>
                        {{-- A disabled Submit says why, and links to where the work is left. --}}
                        @if ($submitActions->isNotEmpty() && ! ($allComplete ?? true) && ($submitBlocked ?? null))
                            <a href="{{ $submitBlocked['url'] }}" class="text-xs font-semibold text-amber-800 hover:underline" data-submit-blocked>{{ $submitBlocked['text'] }} &rarr;</a>
                        @endif
                        @foreach ($submitActions as $transition)
                            @if ($isResubmission)
                                {{-- Sending a returned form again: the inputter says what they corrected (issue #329). --}}
                                <form method="POST" action="{{ route('account-openings.submit', $accountOpeningRequest) }}" class="relative"
                                    x-data="{ open: {{ $errors->has('remarks') ? 'true' : 'false' }} }" @keydown.escape="open = false">
                                    @csrf
                                    <button type="button" @click="open = !open" :aria-expanded="open" @disabled(! ($allComplete ?? true)) data-action="{{ $transition->action }}" @if (! ($allComplete ?? true) && ($submitBlocked ?? null)) title="{{ $submitBlocked['text'] }}" @endif
                                        class="inline-flex items-center rounded-md border border-transparent bg-green-800 px-4 py-2 text-sm font-semibold text-white hover:bg-green-900 disabled:cursor-not-allowed disabled:opacity-50">
                                        Resubmit to branch checker…
                                    </button>
                                    <div x-show="open" x-cloak @click.outside="open = false" data-remarks-panel
                                        class="absolute right-0 top-full z-40 mt-2 w-96 max-w-[calc(100vw-2rem)] space-y-2 rounded-lg border border-gray-200 bg-white p-3 text-left shadow-lg">
                                        <label for="remarks" class="block text-sm font-semibold">Your remarks @if ($needsRemarks)<span class="text-red-600">*</span>@endif</label>
                                        <textarea id="remarks" name="remarks" rows="3" maxlength="2000" @required($needsRemarks) class="w-full rounded-md border-gray-400 text-sm"
                                            placeholder="What did you correct? e.g. Re-attached CNIC copy, fixed mobile number.">{{ old('remarks') }}</textarea>
                                        <p class="text-xs text-gray-600">The branch checker sees this with the form.</p>
                                        <div class="flex justify-end gap-2">
                                            <button type="button" @click="open = false" class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50">Cancel</button>
                                            <button type="submit" class="rounded-md border border-transparent bg-green-800 px-3 py-1.5 text-sm font-semibold text-white hover:bg-green-900">Confirm: Resubmit</button>
                                        </div>
                                    </div>
                                </form>
                            @else
                                <form method="POST" action="{{ route('account-openings.submit', $accountOpeningRequest) }}">
                                    @csrf
                                    <button type="submit" @disabled(! ($allComplete ?? true)) data-action="{{ $transition->action }}" @if (! ($allComplete ?? true) && ($submitBlocked ?? null)) title="{{ $submitBlocked['text'] }}" @endif
                                        class="inline-flex items-center rounded-md border border-transparent bg-green-800 px-4 py-2 text-sm font-semibold text-white hover:bg-green-900 disabled:cursor-not-allowed disabled:opacity-50">
                                        {{ $transition->label }}
                                    </button>
                                </form>
                            @endif
                        @endforeach
                        @if ($canPick ?? false)
                            <form method="POST" action="{{ route('account-openings.workflow.pick', $accountOpeningRequest) }}">
                                @csrf
                                <button type="submit" data-action="pick" class="inline-flex items-center rounded-md bg-blue-950 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-900">Pick this case</button>
                            </form>
                        @endif
                        @foreach ($otherActions as $transition)
                            @php $small = ($transition->style ?? 'primary') === 'danger'; @endphp
                            <form method="POST" action="{{ route('account-openings.workflow.perform', [$accountOpeningRequest, $transition]) }}" class="relative"
                                x-data="{ open: {{ $errors->has('reason') && old('transition') == $transition->id ? 'true' : 'false' }} }" @keydown.escape="open = false">
                                @csrf
                                <input type="hidden" name="transition" value="{{ $transition->id }}">
                                <input type="hidden" name="form_version" value="{{ $workflow->formVersion($instance) }}">
                                @if ($transition->requires_reason)
                                    <button type="button" @click="open = !open" :aria-expanded="open" data-action="{{ $transition->action }}"
                                        class="inline-flex items-center rounded-md border {{ $small ? 'px-3 py-1.5 text-xs' : 'px-4 py-2 text-sm' }} font-semibold {{ $buttonTone[$transition->style] ?? $buttonTone['primary'] }}">{{ $transition->label }}…</button>
                                    <div x-show="open" x-cloak @click.outside="open = false"
                                        class="absolute right-0 top-full z-40 mt-2 w-80 max-w-[calc(100vw-2rem)] space-y-2 rounded-lg border border-gray-200 bg-white p-3 text-left shadow-lg">
                                        <label for="reason_{{ $transition->id }}" class="block text-sm font-semibold">Reason <span class="text-red-600">*</span></label>
                                        <textarea id="reason_{{ $transition->id }}" name="reason" rows="3" maxlength="2000" required class="w-full rounded-md border-gray-400 text-sm">{{ old('transition') == $transition->id ? old('reason') : '' }}</textarea>
                                        <div class="flex justify-end gap-2">
                                            <button type="button" @click="open = false" class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50">Cancel</button>
                                            <button type="submit" class="rounded-md border px-3 py-1.5 text-sm font-semibold {{ ($transition->style ?? 'primary') === 'danger' ? 'border-transparent bg-red-700 text-white hover:bg-red-800' : ($buttonTone[$transition->style] ?? $buttonTone['primary']) }}">Confirm: {{ $transition->label }}</button>
                                        </div>
                                    </div>
                                @else
                                    <button type="submit" data-action="{{ $transition->action }}"
                                        class="inline-flex items-center rounded-md border {{ $small ? 'px-3 py-1.5 text-xs' : 'px-4 py-2 text-sm' }} font-semibold {{ $buttonTone[$transition->style] ?? $buttonTone['primary'] }}">{{ $transition->label }}</button>
                                @endif
                            </form>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- Tucked under the status bar so the two read as one card; the bar alone stays on screen while the page scrolls. --}}
            <div class="!-mt-3 overflow-hidden rounded-b-lg bg-white p-4 pt-7 shadow-xl dark:bg-gray-800 sm:p-6 sm:pt-8" id="workflow-details" data-no-comment>
                {{-- Who holds it, risk, returns, turnaround and lock: read once at the top, then scrolls away with the page. --}}
                <p class="mb-4 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-gray-600" data-status-details>
                    @if ($instance && $instance->isActive() && $stage?->needsPick())
                        <span data-assignee>
                            @if ($instance->assignee)
                                Held by <b>{{ $instance->assignee->name }}</b> since {{ $instance->assigned_at?->bank()->format('d-m-Y H:i') }}
                            @else
                                In the queue, not picked yet
                            @endif
                        </span>
                    @endif
                    @if ($accountOpeningRequest->riskCategory)
                        <span class="rounded bg-amber-50 px-1.5 font-semibold text-amber-900" data-risk>Risk: {{ $accountOpeningRequest->riskCategory->name }}</span>
                    @endif
                    @if ($accountOpeningRequest->isResubmitted())
                        <x-aof-resubmitted-tag :request="$accountOpeningRequest" class="w-full" />
                        @if ($resubmissionRemarks)
                            <span class="w-full max-w-3xl break-words border-l-2 border-green-600 ps-2 text-sm text-gray-800" data-resubmission-remarks>
                                <b>Inputter's remarks</b> <span class="text-xs text-gray-500">({{ $resubmissionRemarks->actor_name }}, {{ $resubmissionRemarks->created_at?->bank()->format('d-m-Y H:i') }})</span>:
                                <span class="whitespace-pre-line">{{ $resubmissionRemarks->reason }}</span>
                            </span>
                        @endif
                    @elseif ($accountOpeningRequest->return_count > 0)
                        <span class="rounded bg-red-50 px-1.5 font-semibold text-red-800">Returned {{ $accountOpeningRequest->return_count }} {{ \Illuminate\Support\Str::plural('time', $accountOpeningRequest->return_count) }}</span>
                    @endif
                    @if ($accountOpeningRequest->due_on && $accountOpeningRequest->submitted_at)
                        {{-- SBP turnaround (#325): due date, and working days used since the branch submitted it. --}}
                        @php
                            $tatEnd = \App\Support\AccountOpeningTurnaround::decidedAt($accountOpeningRequest) ?? now();
                            $tatUsed = \App\Support\AccountOpeningTurnaround::shared()->workingDays()->between($accountOpeningRequest->submitted_at, $tatEnd);
                            $tatLimit = \App\Support\AccountOpeningTurnaround::limitFor($accountOpeningRequest->aof_form_type);
                        @endphp
                        <span data-tat-detail>TAT: due <b>{{ $accountOpeningRequest->due_on->format('d-m-Y') }}</b> · {{ $tatUsed }} of {{ $tatLimit }} working {{ \Illuminate\Support\Str::plural('day', $tatLimit) }} used</span>
                        <x-aof-tat-badge :request="$accountOpeningRequest" :decided="true" />
                    @endif
                    @if ($accountOpeningRequest->isLocked())
                        <span data-locked>Form locked</span>
                    @elseif (! $accountOpeningRequest->isEditable())
                        <span data-maker-locked>Form locked for the inputter</span>
                    @endif
                </p>
                @if ($instance)
                    {{-- Stage tracker: one row, the stages the case passes (Compliance and the observation stages only when it went
                         there), then the outcome. It scrolls sideways on a phone. --}}
                    @php
                        $currentPosition = $instance->isActive() ? $trackStages->values()->search(fn ($s) => $s->key === $stageKey) : false;
                        // How long the case has sat at its current stage: since the last move, or since it was started.
                        $waitingSince = $events->last()?->created_at ?? $instance->created_at;
                        $waitingFor = $waitingSince?->diffForHumans(now(), \Carbon\CarbonInterface::DIFF_ABSOLUTE, false, 1);
                        // Same limits as the inbox's Waiting column: amber from one day, red from three.
                        $waitingDays = $waitingSince ? (int) \App\Support\BankTime::date($waitingSince)->diffInDays(\App\Support\BankTime::date(now())) : 0;
                        $waitingTone = $waitingDays >= 3 ? 'text-red-700' : ($waitingDays >= 1 ? 'text-amber-700' : 'text-blue-800');
                    @endphp
                    <ol class="mb-5 flex items-stretch gap-2 overflow-x-auto p-1" aria-label="Workflow stages">
                        @foreach ($trackStages->values() as $index => $trackStage)
                            @php
                                $last = $doneBy($trackStage->key);
                                $current = $trackStage->key === $stageKey && $instance->isActive();
                                $done = $last !== null && ! $current;
                                $tone = $done ? 'border-green-300 bg-green-50' : ($current ? 'border-blue-500 bg-blue-50 ring-2 ring-blue-200' : 'border-gray-200 bg-white');
                            @endphp
                            <li class="min-w-[7.5rem] flex-1 rounded-lg border px-2.5 py-2 {{ $tone }}" data-level="{{ $trackStage->key }}" @if ($current) aria-current="step" @endif
                                @if ($last) title="{{ $last->actor_name ?? 'System' }}{{ $last->actor_designation ? ', '.$last->actor_designation : '' }} · {{ \App\Models\WorkflowTransition::ACTIONS[$last->action] ?? $last->action }} · {{ $last->created_at?->bank()->format('d-m-Y H:i') }}" @endif>
                                <div class="flex items-center gap-1.5">
                                    <span class="inline-grid size-5 shrink-0 place-items-center rounded-full text-[11px] font-bold {{ $done ? 'bg-green-700 text-white' : ($current ? 'bg-blue-700 text-white' : 'bg-gray-200 text-gray-700') }}">@if ($done)&#10003;@else{{ $index + 1 }}@endif</span>
                                    <span class="text-xs font-bold leading-tight text-gray-900">{{ $trackStage->name }}</span>
                                </div>
                                @if ($last)
                                    <p class="mt-0.5 truncate text-[11px] text-gray-600">{{ $last->actor_name ?? 'System' }} · {{ $last->created_at?->bank()->format('d-m-Y') }}</p>
                                @elseif ($current)
                                    <p class="mt-0.5 text-[11px] font-semibold {{ $waitingTone }}" data-waiting-for @if ($waitingSince) title="Since {{ $waitingSince->bank()->format('d-m-Y H:i') }}" @endif>
                                        Waiting here{{ $waitingFor ? ' · '.$waitingFor : '' }}
                                    </p>
                                @elseif ($currentPosition !== false && $index === $currentPosition + 1)
                                    <p class="mt-0.5 text-[11px] text-gray-500">Next</p>
                                @else
                                    <p class="mt-0.5 text-[11px] text-gray-400">Not reached yet</p>
                                @endif
                            </li>
                        @endforeach
                        @php $outcome = $instance->isActive() ? null : $instance->status; @endphp
                        <li class="min-w-[7.5rem] flex-1 rounded-lg border px-2.5 py-2 {{ $outcome === 'completed' ? 'border-green-300 bg-green-50' : ($outcome === 'declined' ? 'border-red-300 bg-red-50' : 'border-dashed border-gray-300 bg-gray-50') }}" data-level="outcome">
                            <div class="flex items-center gap-1.5">
                                <span class="inline-grid size-5 shrink-0 place-items-center rounded-full text-[11px] font-bold {{ $outcome === 'completed' ? 'bg-green-700 text-white' : ($outcome === 'declined' ? 'bg-red-700 text-white' : 'bg-gray-200 text-gray-600') }}" aria-hidden="true">
                                    @if ($outcome === 'completed')&#10003;@elseif ($outcome === 'declined')&#10005;@else<svg class="size-3" viewBox="0 0 20 20" fill="currentColor"><path d="M3.5 2.75a.75.75 0 0 0-1.5 0v14.5a.75.75 0 0 0 1.5 0v-4.392l1.657-.348a6.449 6.449 0 0 1 4.271.572 7.948 7.948 0 0 0 5.965.524l2.078-.64A.75.75 0 0 0 18 12.25v-8.5a.75.75 0 0 0-.904-.734l-2.38.501a7.25 7.25 0 0 1-4.186-.363l-.502-.2a8.75 8.75 0 0 0-5.053-.439l-1.475.31V2.75Z"/></svg>@endif
                                </span>
                                <span class="text-xs font-bold leading-tight text-gray-900">{{ $outcome === 'declined' ? 'Declined' : 'Completed' }}</span>
                            </div>
                            <p class="mt-0.5 text-[11px] text-gray-500">{{ $outcome ? $instance->ended_at?->bank()->format('d-m-Y H:i') : 'Account opened' }}</p>
                        </li>
                    </ol>
                @endif

                @if (! empty($flags['decline_recommended']) && $stageKey === 'manager_confirm')
                    @php $recommendation = $events->where('action', 'recommend_decline')->last(); @endphp
                    <div class="mb-4 rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900" data-decline-recommended>
                        <b>Compliance recommends declining this request.</b> {{ $recommendation?->reason }} <span class="text-xs">({{ $recommendation?->actor_name }}, {{ $recommendation?->created_at?->bank()->format('d-m-Y H:i') }})</span>
                    </div>
                @elseif (! empty($flags['compliance_reviewed']) && in_array($stageKey, ['desk_review', 'manager_confirm'], true))
                    @php $cleared = $events->whereIn('action', ['clear', 'observe'])->where('from_stage_key', 'compliance_review')->last(); @endphp
                    <div class="mb-4 rounded-md border border-teal-300 bg-teal-50 px-4 py-3 text-sm text-teal-900" data-compliance-reviewed>
                        <b>Compliance has reviewed this request.</b> {{ $cleared?->reason }}
                    </div>
                @endif

                @if ($accountOpeningRequest->rejection_reason && in_array($stageKey, ['maker', 'maker_correction'], true))
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900" data-returned-box>
                        <p class="min-w-0 flex-1"><b>Sent back to the inputter:</b> {{ rtrim($accountOpeningRequest->rejection_reason, '. ') }}. Correct the form and submit it again.</p>
                        {{-- Only the inputter who may edit it now gets the way to fix it (issue #298); the server still refuses anyone else. --}}
                        @if ($canEdit ?? false)
                            <a href="{{ \App\Support\AccountOpeningEditTarget::form($accountOpeningRequest)['url'] }}" class="ak-btn ak-btn-primary shrink-0" data-edit-returned-form>Edit form</a>
                        @endif
                    </div>
                @endif
                @if ($instance?->status === 'declined')
                    <div class="mb-4 rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900" data-declined><b>Declined:</b> {{ $accountOpeningRequest->rejection_reason }}. The case is closed.</div>
                @elseif ($accountOpeningRequest->isLocked() && $stageKey === 'core_banking')
                    <div class="mb-4 rounded-md border border-slate-300 bg-slate-50 px-4 py-3 text-sm text-slate-800">Approved by the Operations Manager and locked. Waiting for core banking{{ $accountOpeningRequest->cbs_status === 'failed' ? ': the last hand-off failed, the Operations Manager can retry' : '' }}.</div>
                @endif

                @if ($canSetRisk ?? false)
                    @php $suggested = $accountOpeningRequest->riskCategory?->requires_compliance; @endphp
                    <form method="POST" action="{{ route('account-openings.workflow.risk-category', $accountOpeningRequest) }}" class="mb-4 flex flex-wrap items-end gap-2 rounded-md border border-amber-300 bg-amber-50/60 p-3" data-risk-form>
                        @csrf
                        <div>
                            <label for="risk_category_id" class="block text-sm font-semibold text-amber-950">Risk category</label>
                            <select id="risk_category_id" name="risk_category_id" class="mt-1 rounded-md border-gray-400 text-sm" required>
                                <option value="">Choose…</option>
                                @foreach ($riskCategories as $category)
                                    <option value="{{ $category->id }}" @selected($accountOpeningRequest->risk_category_id === $category->id)>{{ $category->name }}{{ $category->requires_compliance ? ' (Compliance suggested)' : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <input type="text" name="note" maxlength="2000" placeholder="Note (optional)" class="min-w-0 flex-1 rounded-md border-gray-400 text-sm" aria-label="Risk category note">
                        <button type="submit" class="rounded-md bg-amber-700 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-800">Set category</button>
                        @if ($suggested)
                            <p class="w-full text-xs font-semibold text-amber-900" data-compliance-suggested>Compliance is suggested for this category. Sending it there is your decision.</p>
                        @endif
                    </form>
                @endif

                @if ($canReassign ?? false)
                    <form method="POST" action="{{ route('account-openings.workflow.reassign', $accountOpeningRequest) }}" class="mb-4 rounded-md border border-indigo-200 bg-indigo-50/50 p-3" x-data="{ open: false }" data-reassign-form>
                        @csrf
                        <button type="button" @click="open = !open" class="text-sm font-semibold text-indigo-900 underline">Reassign this case (Operations Manager)…</button>
                        <div x-show="open" x-cloak class="mt-2 grid gap-2 sm:grid-cols-2">
                            <div>
                                <label for="reassign_user" class="block text-sm font-semibold">To</label>
                                <select id="reassign_user" name="user_id" class="mt-1 w-full rounded-md border-gray-400 text-sm">
                                    <option value="">Back to the open queue</option>
                                    @foreach ($reassignTo as $member)
                                        <option value="{{ $member->id }}" @disabled($member->id === $instance?->assigned_user_id)>{{ $member->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="reassign_reason" class="block text-sm font-semibold">Reason <span class="text-red-600">*</span></label>
                                <input id="reassign_reason" type="text" name="reason" maxlength="2000" required class="mt-1 w-full rounded-md border-gray-400 text-sm">
                            </div>
                            <button type="submit" class="w-fit rounded-md bg-indigo-800 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-900">Reassign</button>
                        </div>
                    </form>
                @endif

                @if ($canReopen ?? false)
                    <form method="POST" action="{{ route('account-openings.reopen', $accountOpeningRequest) }}" class="mb-4 rounded-md border border-amber-300 bg-amber-50 p-3" x-data="{ open: false }" data-reopen-form>
                        @csrf
                        <button type="button" @click="open = !open" class="text-sm font-semibold text-amber-800 underline">Reopen this declined request (super admin)…</button>
                        <div x-show="open" x-cloak class="mt-2 space-y-2">
                            <label for="reopen_reason" class="block text-sm font-semibold">Why is it being reopened? <span class="text-red-600">*</span></label>
                            <textarea id="reopen_reason" name="reason" rows="3" maxlength="2000" class="w-full rounded-md border-gray-400 text-sm" required></textarea>
                            <p class="text-xs text-gray-700">It goes back to the inputter and has to pass every stage again.</p>
                            <button type="submit" class="rounded-md bg-amber-700 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-800">Reopen request</button>
                        </div>
                    </form>
                @endif

                @php
                    $creator = $accountOpeningRequest->creator?->loadMissing('designation', 'branch');
                    $submitter = $accountOpeningRequest->submitter?->loadMissing('designation', 'branch');
                @endphp
                <dl class="grid grid-cols-1 gap-3 border-t border-gray-100 pt-4 text-sm md:grid-cols-3 dark:border-gray-700 [&_dt]:text-[11px] [&_dt]:font-semibold [&_dt]:uppercase [&_dt]:tracking-wide">
                    <div data-started-by><dt class="text-gray-500">Started by</dt><dd class="font-semibold">{{ $creator?->actorName() ?? '—' }}</dd>@if ($creator?->actorDetails())<dd class="text-xs text-gray-600">{{ $creator->actorDetails() }}</dd>@endif<dd class="text-xs text-gray-500">{{ $accountOpeningRequest->created_at?->bank()->format('d-m-Y H:i') }}</dd></div>
                    <div><dt class="text-gray-500">Submitted by</dt><dd class="font-semibold">{{ $submitter?->actorName() ?? '—' }}</dd>@if ($submitter?->actorDetails())<dd class="text-xs text-gray-600">{{ $submitter->actorDetails() }}</dd>@endif<dd class="text-xs text-gray-500">{{ $accountOpeningRequest->submitted_at?->bank()->format('d-m-Y H:i') ?? 'Not submitted yet' }}</dd></div>
                    <div><dt class="text-gray-500">Printed</dt><dd class="font-semibold" data-print-count>{{ $accountOpeningRequest->print_count }} {{ \Illuminate\Support\Str::plural('time', $accountOpeningRequest->print_count) }}</dd><dd class="text-xs text-gray-500">{{ $accountOpeningRequest->last_printed_at ? 'Last: '.($accountOpeningRequest->lastPrinter?->actorName() ?? '—').', '.$accountOpeningRequest->last_printed_at->bank()->format('d-m-Y H:i') : 'Never printed' }}</dd></div>
                </dl>
            </div>
