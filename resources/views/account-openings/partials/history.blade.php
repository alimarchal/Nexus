            {{-- Timeline: a stage bar (how long the case sat in each stage, click one to filter) over an audit register
                 (one numbered row per workflow event, with the actor as they were at the time), then any history from
                 before the request joined the workflow. --}}
            @php
                $instance = $instance ?? $workflow->instance($accountOpeningRequest);
                $steps = $steps ?? [];
                $timeline = $instance ? \App\Models\WorkflowEvent::query()->where('instance_id', $instance->id)->orderBy('id')->get() : collect();
                // "Started" repeats "Created" when the request joined the workflow the moment it was made.
                if ($timeline->contains('event', 'created')) {
                    $timeline = $timeline->reject(fn ($entry) => $entry->event === 'started')->values();
                }
                $workflowEvents = ['transition', 'picked', 'reassigned', 'category_set', 'cbs_sent', 'cbs_failed', 'cbs_acknowledged'];
                $stageNames = $instance
                    ? \App\Models\WorkflowStage::query()->whereIn('version_id', \App\Models\WorkflowVersion::query()->where('definition_id', $instance->version?->definition_id)->select('id'))->orderBy('version_id')->pluck('name', 'key')
                    : collect();
                $stageName = fn (?string $key): ?string => $key === null ? null : ($stageNames[$key] ?? \Illuminate\Support\Str::headline($key));
                $earlier = $accountOpeningRequest->histories;
                $eventTone = [
                    'transition' => 'bg-blue-50 text-blue-800 ring-blue-200', 'started' => 'bg-gray-50 text-gray-700 ring-gray-200', 'created' => 'bg-gray-50 text-gray-700 ring-gray-200',
                    'step_saved' => 'bg-indigo-50 text-indigo-800 ring-indigo-200', 'picked' => 'bg-purple-50 text-purple-800 ring-purple-200', 'reassigned' => 'bg-purple-50 text-purple-900 ring-purple-200',
                    'category_set' => 'bg-amber-50 text-amber-900 ring-amber-200', 'printed' => 'bg-slate-50 text-slate-700 ring-slate-200', 'version_moved' => 'bg-slate-100 text-slate-900 ring-slate-300',
                    'cbs_sent' => 'bg-teal-50 text-teal-800 ring-teal-200', 'cbs_failed' => 'bg-red-50 text-red-800 ring-red-200', 'cbs_acknowledged' => 'bg-teal-50 text-teal-900 ring-teal-200',
                ];
                $actionTone = ['decline' => 'bg-red-100 text-red-900 ring-red-300', 'return' => 'bg-red-50 text-red-800 ring-red-200', 'recommend_decline' => 'bg-red-50 text-red-800 ring-red-200', 'approve' => 'bg-green-50 text-green-800 ring-green-200', 'push_core_banking' => 'bg-green-100 text-green-900 ring-green-300', 'clear' => 'bg-green-50 text-green-800 ring-green-200'];
                $oldLabels = ['created' => 'Started', 'step_saved' => 'Saved', 'submitted' => 'Submitted', 'under_review' => 'Checker opened', 'verified' => 'Verified by checker', 'regional_review' => 'Region opened', 'approved' => 'Approved', 'rejected' => 'Returned to inputter', 'unlocked' => 'Unlocked', 'printed' => 'Printed', 'cbs_sent' => 'Sent to core banking', 'cbs_failed' => 'Core banking hand-off failed', 'cbs_acknowledged' => 'Core banking acknowledged'];

                /** "45s", "12m", "3h 20m", "2d 4h". */
                $duration = function (int $seconds): string {
                    $seconds = max(0, $seconds);
                    if ($seconds < 60) {
                        return $seconds.'s';
                    }
                    if ($seconds < 3600) {
                        return intdiv($seconds, 60).'m';
                    }
                    if ($seconds < 86400) {
                        return intdiv($seconds, 3600).'h'.(intdiv($seconds % 3600, 60) ? ' '.intdiv($seconds % 3600, 60).'m' : '');
                    }

                    return intdiv($seconds, 86400).'d'.(intdiv($seconds % 86400, 3600) ? ' '.intdiv($seconds % 86400, 3600).'h' : '');
                };

                // The stage bar: one segment per visit to a stage, in order, sized by the time the case spent there.
                $visits = [];
                foreach ($timeline->sortBy('id') as $entry) {
                    $at = $entry->created_at;
                    $key = $entry->from_stage_key ?? $entry->to_stage_key;
                    if ($visits === [] && $key !== null) {
                        $visits[] = ['key' => $key, 'from' => $at, 'to' => null];
                    }
                    if ($entry->event === 'transition' && $entry->to_stage_key && $entry->to_stage_key !== $entry->from_stage_key && $visits !== []) {
                        $visits[array_key_last($visits)]['to'] = $at;
                        $visits[] = ['key' => $entry->to_stage_key, 'from' => $at, 'to' => null];
                    }
                }
                $isOpen = $instance?->isActive() ?? false;
                foreach ($visits as $index => $visit) {
                    $last = $index === array_key_last($visits);
                    $end = $visit['to'] ?? ($isOpen ? now() : $visit['from']);
                    $visits[$index]['seconds'] = (int) $visit['from']->diffInSeconds($end, true);
                    $visits[$index]['current'] = $last && $isOpen;
                    $visits[$index]['closed'] = $last && ! $isOpen;
                }
                $stagesVisited = collect($visits)->pluck('key')->unique()->values();
            @endphp
            <div class="overflow-hidden bg-white p-4 shadow-xl dark:bg-gray-800 sm:rounded-lg sm:p-6" id="history" data-no-comment
                 x-data="{ only: 'workflow', stage: null, groups: {}, earlier: {{ $timeline->isEmpty() ? 'true' : 'false' }}, shows(isWorkflow, key) { return (this.only === 'all' || isWorkflow) && (this.stage === null || this.stage === key); } }">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-base font-bold text-green-800">Timeline <x-help.info topic="timeline" label="How to read the timeline" /></h3>
                    <div class="flex items-center gap-2 text-xs">
                        <span class="text-gray-500">{{ $timeline->count() }} {{ \Illuminate\Support\Str::plural('entry', $timeline->count()) }}, oldest first</span>
                        <div class="inline-flex overflow-hidden rounded-md border border-gray-300" role="group" aria-label="Show" data-timeline-filter>
                            <button type="button" class="px-2 py-1 font-semibold" :class="only === 'workflow' ? 'bg-blue-950 text-white' : 'bg-white text-gray-700'" @click="only = 'workflow'">Workflow</button>
                            <button type="button" class="border-l border-gray-300 px-2 py-1 font-semibold" :class="only === 'all' ? 'bg-blue-950 text-white' : 'bg-white text-gray-700'" @click="only = 'all'">Audit</button>
                        </div>
                    </div>
                </div>

                @if ($visits !== [])
                    <div class="mb-5" data-stage-bar>
                        <div class="flex items-baseline justify-between text-[11px] font-semibold uppercase tracking-wider text-gray-500">
                            <span>Time in each stage</span>
                            <button type="button" x-show="stage !== null" x-cloak class="normal-case tracking-normal text-blue-800 hover:underline" @click="stage = null">Clear stage filter</button>
                        </div>
                        <div class="mt-1.5 flex h-12 w-full gap-px overflow-hidden rounded-md bg-gray-200 ring-1 ring-gray-200">
                            @foreach ($visits as $visit)
                                <button type="button"
                                        class="group relative flex min-w-[5.5rem] flex-col justify-center px-2.5 text-left transition"
                                        style="flex: {{ max($visit['seconds'], 1) }} 1 0%"
                                        :class="stage === null || stage === @js($visit['key']) ? '{{ $visit['current'] ? 'bg-green-50 text-green-900 ring-1 ring-inset ring-green-200' : ($visit['closed'] ? 'bg-green-700 text-white' : 'bg-slate-100 text-slate-800 hover:bg-slate-200') }}' : 'bg-white text-gray-400'"
                                        @click="stage = stage === @js($visit['key']) ? null : @js($visit['key'])"
                                        title="{{ $stageName($visit['key']) }}: {{ $visit['from']->bank()->format('d-m-Y H:i') }} to {{ $visit['current'] ? 'now' : $visit['to']?->bank()->format('d-m-Y H:i') }}"
                                        data-stage-visit="{{ $visit['key'] }}">
                                    <span class="truncate text-xs font-semibold">{{ $stageName($visit['key']) }}</span>
                                    <span class="truncate text-[11px] tabular-nums opacity-80">
                                        @if ($visit['current'])
                                            <span class="me-1 inline-block h-1.5 w-1.5 animate-pulse rounded-full bg-green-600 align-middle"></span>Now &middot; {{ $duration($visit['seconds']) }}
                                        @elseif ($visit['closed'])
                                            Closed
                                        @else
                                            {{ $duration($visit['seconds']) }}
                                        @endif
                                    </span>
                                </button>
                            @endforeach
                        </div>
                        <div class="mt-1 flex justify-between text-[11px] tabular-nums text-gray-500">
                            <span>{{ $visits[0]['from']->bank()->format('d-m-Y H:i') }}</span>
                            <span>{{ $isOpen ? 'Open '.$duration((int) $visits[0]['from']->diffInSeconds(now(), true)) : 'Closed '.$visits[array_key_last($visits)]['from']->bank()->format('d-m-Y H:i') }}</span>
                        </div>
                    </div>
                @endif

                <div class="overflow-x-auto rounded-md ring-1 ring-gray-200">
                    <table class="w-full min-w-[46rem] border-collapse text-sm" data-audit-register>
                        <thead>
                            <tr class="border-b border-gray-300 bg-gray-50 text-left text-[11px] font-semibold uppercase tracking-wider text-gray-500">
                                <th class="w-16 px-3 py-2">Seq</th>
                                <th class="w-32 px-3 py-2">Time</th>
                                <th class="w-56 px-3 py-2">Actor</th>
                                <th class="px-3 py-2">Action</th>
                                <th class="w-36 px-3 py-2">Stage</th>
                                <th class="w-10 px-3 py-2"><span class="sr-only">Details</span></th>
                            </tr>
                        </thead>
                        @if ($earlier->isNotEmpty())
                            <tbody data-earlier-history x-show="stage === null && only === 'all'">
                                <tr class="border-y border-dashed border-gray-300 bg-gray-50">
                                    <td class="px-3 py-2 font-mono text-xs text-gray-400">#000</td>
                                    <td colspan="5" class="px-3 py-2">
                                        <button type="button" class="flex w-full items-center justify-between text-xs font-semibold text-gray-600" @click="earlier = ! earlier" :aria-expanded="earlier">
                                            <span>{{ $earlier->count() }} {{ \Illuminate\Support\Str::plural('entry', $earlier->count()) }} from before this request joined the workflow</span>
                                            <span class="text-blue-800" x-text="earlier ? 'Hide' : 'Show'"></span>
                                        </button>
                                    </td>
                                </tr>
                                @foreach ($earlier as $entry)
                                    <tr class="border-b border-gray-100 align-top text-gray-600" x-show="earlier" x-cloak data-history="{{ $entry->event }}">
                                        <td class="px-3 py-2 font-mono text-xs text-gray-300">&mdash;</td>
                                        <td class="px-3 py-2 text-xs tabular-nums">
                                            <div>{{ $entry->created_at?->bank()->format('d-m-Y') }}</div>
                                            <div class="text-gray-500">{{ $entry->created_at?->bank()->format('H:i') }}</div>
                                        </td>
                                        <td class="px-3 py-2 font-semibold text-gray-800">{{ $entry->user?->name ?? 'System' }}</td>
                                        <td class="px-3 py-2">
                                            <span class="inline-flex rounded bg-gray-50 px-1.5 py-0.5 text-xs font-semibold text-gray-700 ring-1 ring-inset ring-gray-200">{{ $oldLabels[$entry->event] ?? \Illuminate\Support\Str::headline($entry->event) }}@if ($entry->step) &middot; {{ $steps[$entry->step] ?? $entry->step }}@endif</span>
                                            @if ($entry->note)
                                                <p class="mt-1.5 border-l-2 border-gray-300 ps-2 text-sm text-gray-700">{{ $entry->note }}</p>
                                            @endif
                                        </td>
                                        <td class="px-3 py-2 text-xs" colspan="2">
                                            @if ($entry->from_status && $entry->to_status && $entry->from_status !== $entry->to_status)
                                                {{ \App\Services\AccountOpeningWorkflow::statusLabel($entry->from_status) }} &rarr; <b>{{ \App\Services\AccountOpeningWorkflow::statusLabel($entry->to_status) }}</b>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        @endif

                        @php
                            // An entry saved without a real stage (older print records said "system") shows the stage the case was in then.
                            $realStage = fn (?string $key): ?string => $key !== null && $stageNames->has($key) ? $key : null;
                            $entryStages = [];
                            $stageAtTime = null;
                            foreach ($timeline as $index => $entry) {
                                $entryStages[$index] = $realStage($entry->from_stage_key) ?? $stageAtTime;
                                $stageAtTime = $realStage($entry->to_stage_key) ?? $entryStages[$index];
                            }

                            // Whether each row is a workflow action and which stage it filters under, so the register can say when a filter hides every row.
                            $rowFilters = $timeline->values()->map(fn ($entry, int $index): array => [
                                in_array($entry->event, $workflowEvents, true),
                                $entryStages[$index] ?? $realStage($entry->to_stage_key),
                            ])->all();

                            // The same audit entry repeated in a row (by the same person, at the same stage) folds into one row.
                            $groupStarts = [];
                            $groupOf = [];
                            $runStart = null;
                            $sameAsPrevious = fn (int $index): bool => $index > 0
                                && ! in_array($timeline[$index]->event, [...$workflowEvents, 'started', 'created'], true)
                                && $timeline[$index]->event === $timeline[$index - 1]->event
                                && $timeline[$index]->actor_name === $timeline[$index - 1]->actor_name
                                && $entryStages[$index] === $entryStages[$index - 1];
                            foreach ($timeline as $index => $entry) {
                                $runStart = $sameAsPrevious($index) ? $runStart : $index;
                                if ($runStart !== $index) {
                                    $groupStarts[$runStart] = $index;
                                }
                            }
                            foreach ($groupStarts as $start => $end) {
                                foreach (range($start, $end) as $member) {
                                    $groupOf[$member] = 'g'.$start;
                                }
                            }
                            $seqLabel = fn (int $number): string => '#'.str_pad((string) $number, 3, '0', STR_PAD_LEFT);
                        @endphp
                        @forelse ($timeline as $entry)
                            @php
                                $tone = $entry->event === 'transition' ? ($actionTone[$entry->action] ?? $eventTone['transition']) : ($eventTone[$entry->event] ?? (str_starts_with($entry->event, 'observation_') ? 'bg-orange-50 text-orange-900 ring-orange-200' : 'bg-gray-50 text-gray-700 ring-gray-200'));
                                $fromKey = $entryStages[$loop->index];
                                $group = $groupOf[$loop->index] ?? null;
                                $from = $stageName($fromKey);
                                $to = $stageName($entry->to_stage_key);
                                $isWorkflow = in_array($entry->event, $workflowEvents, true);
                                $rowStage = $fromKey ?? $realStage($entry->to_stage_key);
                                $seq = $loop->iteration;
                            @endphp
                            @if (isset($groupStarts[$loop->index]))
                                @php $groupLast = $timeline[$groupStarts[$loop->index]]; $times = $groupStarts[$loop->index] - $loop->index + 1; @endphp
                                <tbody class="border-b border-gray-100" x-show="shows(false, @js($rowStage))" data-timeline-group="{{ $entry->event }}">
                                    <tr class="cursor-pointer align-top text-gray-600 hover:bg-gray-50" @click="groups.{{ $group }} = ! groups.{{ $group }}">
                                        <td class="px-3 py-2.5 font-mono text-xs text-gray-400">{{ $seqLabel($loop->iteration) }}&ndash;{{ substr($seqLabel($groupStarts[$loop->index] + 1), 1) }}</td>
                                        <td class="px-3 py-2.5 text-xs tabular-nums text-gray-700">
                                            <div>{{ $entry->created_at?->bank()->format('d-m-Y') }}</div>
                                            <div class="text-gray-500">{{ $entry->created_at?->bank()->format('H:i') }} to {{ $groupLast->created_at?->bank()->format($groupLast->created_at?->bank()->isSameDay($entry->created_at?->bank()) ? 'H:i' : 'd-m-Y H:i') }}</div>
                                        </td>
                                        <td class="px-3 py-2.5"><div class="font-semibold break-words text-gray-900">{{ $entry->actor_name ?? 'System' }}</div></td>
                                        <td class="px-3 py-2.5">
                                            <span class="inline-flex rounded px-1.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $tone }}">{{ $entry->label() }}</span>
                                            <span class="ms-1 text-xs font-semibold text-gray-700" data-group-count>{{ $times }} times</span>
                                        </td>
                                        <td class="px-3 py-2.5">
                                            @if ($from)
                                                <span class="text-xs font-medium text-gray-700">{{ $from }}</span>
                                            @else
                                                <span class="text-xs text-gray-400">&mdash;</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-2.5 text-right">
                                            <button type="button" class="text-xs font-semibold text-blue-800 hover:underline" :aria-expanded="!! groups.{{ $group }}" x-text="groups.{{ $group }} ? 'Hide' : 'Show'">Show</button>
                                        </td>
                                    </tr>
                                </tbody>
                            @endif
                            <tbody class="border-b border-gray-100 last:border-b-0" x-data="{ open: false }" x-show="shows({{ $isWorkflow ? 'true' : 'false' }}, @js($rowStage)){{ $group ? ' && groups.'.$group : '' }}" @if ($group) x-cloak @endif
                                   data-timeline-event="{{ $entry->event }}" data-history="{{ $entry->event === 'transition' ? $entry->action : $entry->event }}">
                                <tr class="align-top {{ $isWorkflow ? '' : 'text-gray-600' }}">
                                    <td class="px-3 py-2.5 font-mono text-xs text-gray-400">{{ $seqLabel($seq) }}</td>
                                    <td class="px-3 py-2.5 text-xs tabular-nums text-gray-700">
                                        <div>{{ $entry->created_at?->bank()->format('d-m-Y') }}</div>
                                        <div class="text-gray-500">{{ $entry->created_at?->bank()->format('H:i') }}</div>
                                    </td>
                                    <td class="px-3 py-2.5">
                                        <div class="font-semibold break-words text-gray-900" data-actor title="{{ $entry->actorLine() }}">{{ $entry->actor_name ?? 'System' }}</div>
                                        @if ($entry->actor_designation)
                                            <div class="text-xs text-gray-500">{{ $entry->actor_designation }}</div>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2.5">
                                        <span class="inline-flex rounded px-1.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $tone }}">{{ $entry->label() }}@if ($entry->step) &middot; {{ $steps[$entry->step] ?? \Illuminate\Support\Str::headline($entry->step) }}@endif</span>
                                        @if ($entry->event === 'transition' && $from && $to && $from !== $to)
                                            <span class="ms-1 text-xs text-gray-600">{{ $from }} &rarr; <b>{{ $to }}</b></span>
                                        @endif
                                        @if ($entry->detail())
                                            <p class="mt-1 text-xs text-gray-600">{{ $entry->detail() }}</p>
                                        @endif
                                        @if ($entry->reason && $entry->event === 'transition' && in_array($entry->action, ['submit', 'resubmit'], true))
                                            {{-- The inputter's remarks on a resubmission (issue #329): an answer, not a reason to send back. --}}
                                            <p class="mt-1.5 whitespace-pre-line break-words border-l-2 border-green-600 ps-2 text-sm text-gray-800" data-history-remarks><b>Inputter's remarks:</b> {{ $entry->reason }}</p>
                                        @elseif ($entry->reason)
                                            <p class="mt-1.5 whitespace-pre-line break-words border-l-2 border-red-300 ps-2 text-sm text-gray-800"><b>Reason:</b> {{ $entry->reason }}</p>
                                        @endif
                                        @if ($entry->note)
                                            <p class="mt-1.5 whitespace-pre-line break-words border-l-2 border-gray-300 ps-2 text-sm text-gray-700">{{ $entry->note }}</p>
                                        @endif
                                        @if ($entry->changes)
                                            <button type="button" class="mt-1 text-xs font-semibold text-blue-800 hover:underline" @click="open = ! open">{{ count($entry->changes) }} {{ \Illuminate\Support\Str::plural('change', count($entry->changes)) }}</button>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2.5">
                                        @if ($from)
                                            <span class="text-xs font-medium text-gray-700" data-stage="{{ $fromKey }}">{{ $from }}</span>
                                        @else
                                            <span class="text-xs text-gray-400">&mdash;</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2.5 text-right">
                                        <button type="button" class="inline-flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold text-gray-500 ring-1 ring-gray-300 hover:bg-gray-100"
                                                :class="open && 'bg-blue-950 text-white ring-blue-950 hover:bg-blue-900'" @click="open = ! open" :aria-expanded="open" aria-label="Entry details">i</button>
                                    </td>
                                </tr>
                                <tr x-show="open" x-cloak class="bg-gray-50/70">
                                    <td></td>
                                    <td colspan="5" class="px-3 pb-3 pt-1">
                                        <dl class="grid gap-x-6 gap-y-1 text-xs sm:grid-cols-[auto_1fr]">
                                            <dt class="font-semibold text-gray-500">Recorded</dt>
                                            <dd class="font-mono text-gray-800">{{ $entry->created_at?->bank()->format('d-m-Y H:i:s') }}</dd>
                                            <dt class="font-semibold text-gray-500">Actor at the time</dt>
                                            <dd class="text-gray-800">{{ $entry->actorLine() }}</dd>
                                            @if ($entry->ip_address)
                                                <dt class="font-semibold text-gray-500">IP address</dt>
                                                <dd class="font-mono text-gray-800">{{ $entry->ip_address }}</dd>
                                            @endif
                                            @if ($entry->user_agent)
                                                <dt class="font-semibold text-gray-500">Device</dt>
                                                <dd class="break-all text-gray-600">{{ $entry->user_agent }}</dd>
                                            @endif
                                        </dl>
                                        @if ($entry->changes)
                                            <table class="mt-3 w-full text-xs ring-1 ring-gray-200">
                                                <thead><tr class="bg-gray-100 text-left"><th class="px-2 py-1">Field</th><th class="px-2 py-1">Before</th><th class="px-2 py-1">After</th></tr></thead>
                                                <tbody>
                                                    @foreach ($entry->changes as $field => $change)
                                                        <tr class="border-b border-gray-100 bg-white">
                                                            <td class="px-2 py-1 font-semibold">{{ $field }}</td>
                                                            <td class="px-2 py-1 text-red-800">{{ is_array($change) ? (is_scalar($change['old'] ?? null) ? $change['old'] : json_encode($change['old'] ?? null)) : '' }}</td>
                                                            <td class="px-2 py-1 text-green-800">{{ is_array($change) ? (is_scalar($change['new'] ?? null) ? $change['new'] : json_encode($change['new'] ?? null)) : $change }}</td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        @endif
                                    </td>
                                </tr>
                            </tbody>
                        @empty
                            <tbody><tr><td colspan="6" class="px-3 py-4 text-sm text-gray-500">No history yet.</td></tr></tbody>
                        @endforelse
                        @if ($timeline->isNotEmpty())
                            <tbody x-data="{ rows: @js($rowFilters), hasEarlier: @js($earlier->isNotEmpty()) }"
                                   x-show="! rows.some(([isWorkflow, key]) => shows(isWorkflow, key)) && ! (hasEarlier && only === 'all' && stage === null)" x-cloak
                                   data-timeline-empty>
                                <tr>
                                    <td colspan="6" class="px-3 py-4 text-sm text-gray-500">
                                        <template x-if="only === 'workflow'">
                                            <span>No workflow actions <span x-text="stage === null ? 'yet' : 'at this stage'"></span>. <button type="button" class="font-semibold text-blue-800 hover:underline" @click="only = 'all'">Show the audit entries</button></span>
                                        </template>
                                        <template x-if="only === 'all'">
                                            <span>Nothing recorded at this stage.</span>
                                        </template>
                                    </td>
                                </tr>
                            </tbody>
                        @endif
                    </table>
                </div>
            </div>
