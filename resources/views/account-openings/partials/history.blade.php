            {{-- Timeline: the case's audit trail (workflow events), each with the actor as they were at the time, then any
                 history from before the request joined the workflow. --}}
            @php
                $instance = $instance ?? $workflow->instance($accountOpeningRequest);
                $steps = $steps ?? [];
                $timeline = $instance ? \App\Models\WorkflowEvent::query()->where('instance_id', $instance->id)->orderByDesc('id')->get() : collect();
                // "Started" repeats "Created" when the request joined the workflow the moment it was made.
                if ($timeline->contains('event', 'created')) {
                    $timeline = $timeline->reject(fn ($entry) => $entry->event === 'started')->values();
                }
                $workflowEvents = ['transition', 'picked', 'reassigned', 'category_set', 'cbs_sent', 'cbs_failed', 'cbs_acknowledged'];
                $stageNames = $instance
                    ? \App\Models\WorkflowStage::query()->whereIn('version_id', \App\Models\WorkflowVersion::query()->where('definition_id', $instance->version?->definition_id)->select('id'))->orderBy('version_id')->pluck('name', 'key')
                    : collect();
                $earlier = $accountOpeningRequest->histories->reverse();
                $eventTone = [
                    'transition' => 'bg-blue-100 text-blue-800', 'started' => 'bg-gray-100 text-gray-800', 'created' => 'bg-gray-100 text-gray-800',
                    'step_saved' => 'bg-indigo-100 text-indigo-800', 'picked' => 'bg-purple-100 text-purple-800', 'reassigned' => 'bg-purple-100 text-purple-900',
                    'category_set' => 'bg-amber-100 text-amber-900', 'printed' => 'bg-slate-100 text-slate-800', 'version_moved' => 'bg-slate-200 text-slate-900',
                    'cbs_sent' => 'bg-teal-100 text-teal-800', 'cbs_failed' => 'bg-red-100 text-red-800', 'cbs_acknowledged' => 'bg-teal-100 text-teal-900',
                ];
                $actionTone = ['decline' => 'bg-red-200 text-red-900', 'return' => 'bg-red-100 text-red-800', 'recommend_decline' => 'bg-red-100 text-red-800', 'approve' => 'bg-green-100 text-green-800', 'push_core_banking' => 'bg-green-100 text-green-900', 'clear' => 'bg-green-100 text-green-800'];
                $oldLabels = ['created' => 'Started', 'step_saved' => 'Saved', 'submitted' => 'Submitted', 'under_review' => 'Checker opened', 'verified' => 'Verified by checker', 'regional_review' => 'Region opened', 'approved' => 'Approved', 'rejected' => 'Returned to inputter', 'unlocked' => 'Unlocked', 'printed' => 'Printed', 'cbs_sent' => 'Sent to core banking', 'cbs_failed' => 'Core banking hand-off failed', 'cbs_acknowledged' => 'Core banking acknowledged'];
            @endphp
            <div class="overflow-hidden bg-white p-4 shadow-xl dark:bg-gray-800 sm:rounded-lg sm:p-6" id="history" data-no-comment x-data="{ only: 'all' }">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-base font-bold text-green-800">Timeline <x-help.info topic="timeline" label="How to read the timeline" /></h3>
                    <div class="flex items-center gap-2 text-xs">
                        <span class="text-gray-500">{{ $timeline->count() }} {{ \Illuminate\Support\Str::plural('entry', $timeline->count()) }}, newest first</span>
                        <div class="inline-flex overflow-hidden rounded-md border border-gray-300" role="group" aria-label="Show" data-timeline-filter>
                            <button type="button" class="px-2 py-1 font-semibold" :class="only === 'all' ? 'bg-blue-950 text-white' : 'bg-white text-gray-700'" @click="only = 'all'">All</button>
                            <button type="button" class="border-l border-gray-300 px-2 py-1 font-semibold" :class="only === 'workflow' ? 'bg-blue-950 text-white' : 'bg-white text-gray-700'" @click="only = 'workflow'">Workflow actions</button>
                        </div>
                    </div>
                </div>
                <ol class="space-y-3">
                    @forelse ($timeline as $entry)
                        @php
                            $tone = $entry->event === 'transition' ? ($actionTone[$entry->action] ?? $eventTone['transition']) : ($eventTone[$entry->event] ?? (str_starts_with($entry->event, 'observation_') ? 'bg-orange-100 text-orange-900' : 'bg-gray-100 text-gray-800'));
                            $from = $entry->from_stage_key ? ($stageNames[$entry->from_stage_key] ?? $entry->from_stage_key) : null;
                            $to = $entry->to_stage_key ? ($stageNames[$entry->to_stage_key] ?? $entry->to_stage_key) : null;
                        @endphp
                        <li class="rounded-lg border border-gray-200 p-3" data-timeline-event="{{ $entry->event }}" data-history="{{ $entry->event === 'transition' ? $entry->action : $entry->event }}"
                            @unless (in_array($entry->event, $workflowEvents, true)) x-show="only === 'all'" @endunless>
                            <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                                <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $tone }}">{{ $entry->label() }}@if ($entry->step) &middot; {{ $steps[$entry->step] ?? \Illuminate\Support\Str::headline($entry->step) }}@endif</span>
                                <span class="font-semibold break-words" data-actor title="{{ $entry->actorLine() }}">{{ $entry->actor_name ?? 'System' }}@if ($entry->actor_designation)<span class="font-normal text-gray-600">, {{ $entry->actor_designation }}</span>@endif</span>
                                <span class="text-xs text-gray-500">{{ $entry->created_at?->format('d-m-Y H:i') }}</span>
                                @if ($entry->event === 'transition' && $from && $to && $from !== $to)
                                    <span class="text-xs text-gray-600">{{ $from }} &rarr; <b>{{ $to }}</b></span>
                                @elseif ($from && $entry->event !== 'transition')
                                    <span class="rounded bg-gray-50 px-1.5 py-0.5 text-[11px] font-semibold text-gray-600 ring-1 ring-gray-200" data-stage="{{ $entry->from_stage_key }}">{{ $from }}</span>
                                @endif
                                @if ($entry->ip_address)
                                    <span class="ms-auto text-[11px] text-gray-400" title="{{ $entry->user_agent }}">IP {{ $entry->ip_address }}</span>
                                @endif
                            </div>
                            @if ($entry->detail())
                                <p class="mt-1 text-xs text-gray-600">{{ $entry->detail() }}</p>
                            @endif
                            @if ($entry->reason)
                                <p class="mt-1 whitespace-pre-line break-words text-sm text-gray-800"><b>Reason:</b> {{ $entry->reason }}</p>
                            @endif
                            @if ($entry->note)
                                <p class="mt-1 whitespace-pre-line break-words text-sm text-gray-700">{{ $entry->note }}</p>
                            @endif
                            @if ($entry->changes)
                                <details class="mt-2">
                                    <summary class="cursor-pointer text-xs font-semibold text-blue-800">{{ count($entry->changes) }} {{ \Illuminate\Support\Str::plural('change', count($entry->changes)) }}</summary>
                                    <div class="overflow-x-auto">
                                        <table class="mt-2 w-full text-xs">
                                            <thead><tr class="bg-gray-100 text-left"><th class="px-2 py-1">Field</th><th class="px-2 py-1">Before</th><th class="px-2 py-1">After</th></tr></thead>
                                            <tbody>
                                                @foreach ($entry->changes as $field => $change)
                                                    <tr class="border-b border-gray-100">
                                                        <td class="px-2 py-1 font-semibold">{{ $field }}</td>
                                                        <td class="px-2 py-1 text-red-800">{{ is_array($change) ? (is_scalar($change['old'] ?? null) ? $change['old'] : json_encode($change['old'] ?? null)) : '' }}</td>
                                                        <td class="px-2 py-1 text-green-800">{{ is_array($change) ? (is_scalar($change['new'] ?? null) ? $change['new'] : json_encode($change['new'] ?? null)) : $change }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </details>
                            @endif
                        </li>
                    @empty
                        <li class="text-sm text-gray-500">No history yet.</li>
                    @endforelse
                </ol>

                @if ($earlier->isNotEmpty())
                    <details class="mt-5" data-earlier-history @if ($timeline->isEmpty()) open @endif>
                        <summary class="cursor-pointer text-sm font-bold text-gray-700">Earlier history ({{ $earlier->count() }}), from before this request joined the workflow</summary>
                        <ol class="mt-3 space-y-2">
                            @foreach ($earlier as $entry)
                                <li class="rounded-lg border border-dashed border-gray-300 p-3 text-sm" data-history="{{ $entry->event }}">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="inline-flex rounded-full bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-800">{{ $oldLabels[$entry->event] ?? \Illuminate\Support\Str::headline($entry->event) }}@if ($entry->step) &middot; {{ $steps[$entry->step] ?? $entry->step }}@endif</span>
                                        <span class="font-semibold">{{ $entry->user?->name ?? 'System' }}</span>
                                        <span class="text-xs text-gray-500">{{ $entry->created_at?->format('d-m-Y H:i') }}</span>
                                        @if ($entry->from_status && $entry->to_status && $entry->from_status !== $entry->to_status)
                                            <span class="text-xs text-gray-600">{{ \App\Services\AccountOpeningWorkflow::statusLabel($entry->from_status) }} &rarr; <b>{{ \App\Services\AccountOpeningWorkflow::statusLabel($entry->to_status) }}</b></span>
                                        @endif
                                    </div>
                                    @if ($entry->note)
                                        <p class="mt-1 text-gray-700">{{ $entry->note }}</p>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    </details>
                @endif
            </div>
