            {{-- The account opening workflow (Settings > Workflows): stage tracker, the actions open to this user, pick,
                 reassign, risk category and reopen. Who may do what is decided by the workflow engine. --}}
            @php
                $statusTone = [
                    'draft' => 'bg-gray-100 text-gray-800', 'submitted' => 'bg-blue-100 text-blue-800', 'under_review' => 'bg-yellow-100 text-yellow-800',
                    'approved' => 'bg-green-100 text-green-800', 'rejected' => 'bg-red-100 text-red-800', 'declined' => 'bg-red-200 text-red-900',
                ];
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
                $otherActions = $actions->whereNotIn('action', ['submit', 'resubmit']);
                $buttonTone = ['primary' => 'bg-green-800 hover:bg-green-900 text-white', 'secondary' => 'bg-white text-blue-950 border-blue-950 hover:bg-blue-50', 'danger' => 'bg-red-700 hover:bg-red-800 text-white'];
                $riskCategories = ($canSetRisk ?? false) ? \App\Models\RiskCategory::query()->active()->get() : collect();
                $reassignTo = ($canReassign ?? false) && $stage ? app(\App\Services\Workflow\ActorResolver::class)->reassignableUsers($stage, (int) $accountOpeningRequest->branch_id)->orderBy('name')->get(['id', 'name']) : collect();
            @endphp
            <div class="overflow-hidden bg-white p-6 shadow-xl dark:bg-gray-800 sm:rounded-lg" id="workflow" data-no-comment data-stage="{{ $stageKey }}">
                @if (session('error'))
                    <div class="mb-4 rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">{{ session('error') }}</div>
                @endif
                @if ($errors->any())
                    <div class="mb-4 rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">{{ $errors->first() }}</div>
                @endif

                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="flex items-center gap-2 text-sm text-gray-500">Status <x-help.info topic="roles" label="Who does what" /></p>
                        <p class="flex flex-wrap items-center gap-2 text-lg font-bold">
                            <span class="inline-flex rounded-full px-3 py-1 text-sm font-semibold {{ $statusTone[$accountOpeningRequest->status] ?? 'bg-gray-100 text-gray-800' }}" data-status="{{ $accountOpeningRequest->status }}">{{ \App\Services\AccountOpeningWorkflow::statusLabel($accountOpeningRequest->status) }}</span>
                            @if ($stage && ! $stage->isTerminal())
                                <span class="inline-flex rounded-full bg-blue-50 px-3 py-1 text-sm font-semibold text-blue-900" data-current-stage>{{ $stage->name }}</span>
                            @endif
                            @if ($accountOpeningRequest->isLocked())
                                <span class="inline-flex items-center gap-1 rounded-full bg-slate-800 px-3 py-1 text-sm font-semibold text-white" data-locked>
                                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" /></svg>
                                    Locked
                                </span>
                            @elseif (! $accountOpeningRequest->isEditable())
                                <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-3 py-1 text-sm font-semibold text-slate-700" data-maker-locked>Locked for the maker</span>
                            @endif
                            @if ($accountOpeningRequest->riskCategory)
                                <span class="inline-flex rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-900" data-risk>Risk: {{ $accountOpeningRequest->riskCategory->name }}</span>
                            @endif
                            @if ($accountOpeningRequest->return_count > 0)
                                <span class="inline-flex rounded-full bg-red-50 px-3 py-1 text-xs font-semibold text-red-800">Returned {{ $accountOpeningRequest->return_count }} {{ \Illuminate\Support\Str::plural('time', $accountOpeningRequest->return_count) }}</span>
                            @endif
                        </p>
                        @if ($instance && $instance->isActive() && $stage?->needsPick())
                            <p class="mt-1 text-sm text-gray-700" data-assignee>
                                @if ($instance->assignee)
                                    Held by <b>{{ $instance->assignee->name }}</b>{{ $instance->assignee->designation ? ', '.$instance->assignee->designation->name : '' }} since {{ $instance->assigned_at?->format('d.m.Y H:i') }}
                                @else
                                    Waiting in the {{ $stage->name }} queue for someone to pick it.
                                @endif
                            </p>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-start gap-2">
                        @foreach ($submitActions as $transition)
                            <form method="POST" action="{{ route('account-openings.submit', $accountOpeningRequest) }}">
                                @csrf
                                <button type="submit" @disabled(! ($allComplete ?? true)) data-action="{{ $transition->action }}"
                                    class="inline-flex items-center rounded-md border border-transparent bg-blue-950 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-green-800 disabled:cursor-not-allowed disabled:opacity-50">
                                    {{ $transition->label }}
                                </button>
                            </form>
                        @endforeach
                        @if ($canPick ?? false)
                            <form method="POST" action="{{ route('account-openings.workflow.pick', $accountOpeningRequest) }}">
                                @csrf
                                <button type="submit" data-action="pick" class="inline-flex items-center rounded-md bg-blue-950 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-blue-900">Pick this case</button>
                            </form>
                        @endif
                    </div>
                </div>

                @if ($instance)
                    {{-- Stage tracker --}}
                    <ol class="mb-5 grid grid-cols-1 gap-2 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4" aria-label="Workflow stages">
                        @foreach ($trackStages->values() as $index => $trackStage)
                            @php
                                $last = $doneBy($trackStage->key);
                                $current = $trackStage->key === $stageKey && $instance->isActive();
                                $done = $last !== null && ! $current;
                                $tone = $done ? 'border-green-300 bg-green-50' : ($current ? 'border-blue-400 bg-blue-50 ring-2 ring-blue-200' : 'border-gray-200 bg-white');
                            @endphp
                            <li class="min-w-0 break-words rounded-lg border p-3 {{ $tone }}" data-level="{{ $trackStage->key }}" @if ($current) aria-current="step" @endif>
                                <div class="flex items-center gap-2">
                                    <span class="inline-grid size-6 place-items-center rounded-full text-xs font-bold {{ $done ? 'bg-green-700 text-white' : ($current ? 'bg-blue-700 text-white' : 'bg-gray-200 text-gray-700') }}">@if ($done)&#10003;@else{{ $index + 1 }}@endif</span>
                                    <span class="text-sm font-bold text-gray-900">{{ $trackStage->name }}</span>
                                </div>
                                @if ($last)
                                    <p class="mt-1 text-xs font-semibold text-gray-800">{{ $last->actor_name ?? 'System' }}{{ $last->actor_designation ? ', '.$last->actor_designation : '' }}</p>
                                    <p class="text-xs text-gray-500">{{ \App\Models\WorkflowTransition::ACTIONS[$last->action] ?? $last->action }} · {{ $last->created_at?->format('d.m.Y H:i') }}</p>
                                @elseif ($current)
                                    <p class="mt-1 text-xs font-semibold text-blue-800">Waiting here</p>
                                @endif
                            </li>
                        @endforeach
                        @php $outcome = $instance->isActive() ? null : $instance->status; @endphp
                        <li class="min-w-0 break-words rounded-lg border p-3 {{ $outcome === 'completed' ? 'border-green-300 bg-green-50' : ($outcome === 'declined' ? 'border-red-300 bg-red-50' : 'border-gray-200 bg-white') }}" data-level="outcome">
                            <span class="text-sm font-bold text-gray-900">{{ $outcome === 'declined' ? 'Declined' : 'Completed' }}</span>
                            <p class="mt-1 text-xs text-gray-600">{{ $outcome ? $instance->ended_at?->format('d.m.Y H:i') : 'Account active in core banking' }}</p>
                        </li>
                    </ol>
                @endif

                @if (! empty($flags['decline_recommended']) && $stageKey === 'manager_confirm')
                    @php $recommendation = $events->where('action', 'recommend_decline')->last(); @endphp
                    <div class="mb-4 rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900" data-decline-recommended>
                        <b>Compliance recommends declining this request.</b> {{ $recommendation?->reason }} <span class="text-xs">({{ $recommendation?->actor_name }}, {{ $recommendation?->created_at?->format('d.m.Y H:i') }})</span>
                    </div>
                @elseif (! empty($flags['compliance_reviewed']) && in_array($stageKey, ['desk_review', 'manager_confirm'], true))
                    @php $cleared = $events->whereIn('action', ['clear', 'observe'])->where('from_stage_key', 'compliance_review')->last(); @endphp
                    <div class="mb-4 rounded-md border border-teal-300 bg-teal-50 px-4 py-3 text-sm text-teal-900" data-compliance-reviewed>
                        <b>Compliance has reviewed this request.</b> {{ $cleared?->reason }}
                    </div>
                @endif

                @if ($accountOpeningRequest->rejection_reason && in_array($stageKey, ['maker', 'maker_correction'], true))
                    <div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900"><b>Sent back to the maker:</b> {{ rtrim($accountOpeningRequest->rejection_reason, '. ') }}. Correct the form and submit it again.</div>
                @endif
                @if ($instance?->status === 'declined')
                    <div class="mb-4 rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900" data-declined><b>Declined:</b> {{ $accountOpeningRequest->rejection_reason }}. The case is closed.</div>
                @elseif ($accountOpeningRequest->isLocked() && $stageKey === 'core_banking')
                    <div class="mb-4 rounded-md border border-slate-300 bg-slate-50 px-4 py-3 text-sm text-slate-800">Approved by the desk manager and locked. Waiting for core banking{{ $accountOpeningRequest->cbs_status === 'failed' ? ': the last hand-off failed, the desk manager can retry' : '' }}.</div>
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
                        <button type="submit" class="rounded-md bg-amber-700 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-amber-800">Set category</button>
                        @if ($suggested)
                            <p class="w-full text-xs font-semibold text-amber-900" data-compliance-suggested>Compliance is suggested for this category. Sending it there is your decision.</p>
                        @endif
                    </form>
                @endif

                @if ($otherActions->isNotEmpty())
                    <div class="mb-4 space-y-2" data-actions>
                        @foreach ($otherActions as $transition)
                            <form method="POST" action="{{ route('account-openings.workflow.perform', [$accountOpeningRequest, $transition]) }}" class="rounded-md border border-gray-200 p-3"
                                x-data="{ open: {{ $errors->has('reason') && old('transition') == $transition->id ? 'true' : 'false' }} }">
                                @csrf
                                <input type="hidden" name="transition" value="{{ $transition->id }}">
                                @if ($transition->requires_reason)
                                    <button type="button" @click="open = !open" data-action="{{ $transition->action }}"
                                        class="inline-flex items-center rounded-md border px-4 py-2 text-xs font-semibold uppercase tracking-widest {{ $buttonTone[$transition->style] ?? $buttonTone['primary'] }}">{{ $transition->label }}…</button>
                                    <div x-show="open" x-cloak class="mt-2 space-y-2">
                                        <label for="reason_{{ $transition->id }}" class="block text-sm font-semibold">Reason <span class="text-red-600">*</span></label>
                                        <textarea id="reason_{{ $transition->id }}" name="reason" rows="3" maxlength="2000" required class="w-full rounded-md border-gray-400 text-sm">{{ old('transition') == $transition->id ? old('reason') : '' }}</textarea>
                                        <button type="submit" class="rounded-md px-4 py-2 text-xs font-semibold uppercase tracking-widest {{ $buttonTone[$transition->style] ?? $buttonTone['primary'] }}">Confirm: {{ $transition->label }}</button>
                                    </div>
                                @else
                                    <button type="submit" data-action="{{ $transition->action }}"
                                        class="inline-flex items-center rounded-md border px-4 py-2 text-xs font-semibold uppercase tracking-widest {{ $buttonTone[$transition->style] ?? $buttonTone['primary'] }}">{{ $transition->label }}</button>
                                @endif
                            </form>
                        @endforeach
                    </div>
                @endif

                @if ($canReassign ?? false)
                    <form method="POST" action="{{ route('account-openings.workflow.reassign', $accountOpeningRequest) }}" class="mb-4 rounded-md border border-indigo-200 bg-indigo-50/50 p-3" x-data="{ open: false }" data-reassign-form>
                        @csrf
                        <button type="button" @click="open = !open" class="text-sm font-semibold text-indigo-900 underline">Reassign this case (desk manager)…</button>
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
                            <button type="submit" class="w-fit rounded-md bg-indigo-800 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-900">Reassign</button>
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
                            <p class="text-xs text-gray-700">It goes back to the branch maker and has to pass every stage again.</p>
                            <button type="submit" class="rounded-md bg-amber-700 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-amber-800">Reopen request</button>
                        </div>
                    </form>
                @endif

                <dl class="grid grid-cols-1 gap-3 text-sm md:grid-cols-3">
                    <div><dt class="text-gray-500">Started by</dt><dd class="font-semibold">{{ $accountOpeningRequest->creator?->name ?? '—' }}</dd><dd class="text-xs text-gray-500">{{ $accountOpeningRequest->created_at?->format('d.m.Y H:i') }}</dd></div>
                    <div><dt class="text-gray-500">Submitted by</dt><dd class="font-semibold">{{ $accountOpeningRequest->submitter?->name ?? '—' }}</dd><dd class="text-xs text-gray-500">{{ $accountOpeningRequest->submitted_at?->format('d.m.Y H:i') ?? 'Not submitted yet' }}</dd></div>
                    <div><dt class="text-gray-500">Printed</dt><dd class="font-semibold" data-print-count>{{ $accountOpeningRequest->print_count }} {{ \Illuminate\Support\Str::plural('time', $accountOpeningRequest->print_count) }}</dd><dd class="text-xs text-gray-500">{{ $accountOpeningRequest->last_printed_at ? 'Last: '.($accountOpeningRequest->lastPrinter?->name ?? '—').', '.$accountOpeningRequest->last_printed_at->format('d.m.Y H:i') : 'Never printed' }}</dd></div>
                </dl>
            </div>
