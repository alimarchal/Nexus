            {{-- History: what changed, who, when --}}
            @php
                $eventLabels = ['created' => 'Started', 'step_saved' => 'Saved', 'submitted' => 'Submitted', 'under_review' => 'Checker opened', 'verified' => 'Verified by checker', 'regional_review' => 'Region opened', 'approved' => 'Approved', 'rejected' => 'Returned to maker', 'unlocked' => 'Unlocked', 'printed' => 'Printed', 'cbs_sent' => 'Sent to core banking', 'cbs_failed' => 'Core banking hand-off failed', 'cbs_acknowledged' => 'Core banking acknowledged'];
                $eventTone = ['created' => 'bg-gray-100 text-gray-800', 'step_saved' => 'bg-indigo-100 text-indigo-800', 'submitted' => 'bg-blue-100 text-blue-800', 'under_review' => 'bg-yellow-100 text-yellow-800', 'verified' => 'bg-indigo-100 text-indigo-900', 'regional_review' => 'bg-purple-100 text-purple-800', 'approved' => 'bg-green-100 text-green-800', 'rejected' => 'bg-red-100 text-red-800', 'unlocked' => 'bg-amber-100 text-amber-900', 'printed' => 'bg-slate-100 text-slate-800', 'cbs_sent' => 'bg-teal-100 text-teal-800', 'cbs_failed' => 'bg-red-100 text-red-800', 'cbs_acknowledged' => 'bg-teal-100 text-teal-900'];
                $stageLabels = ['maker' => 'Maker', 'checker' => 'Checker', 'region' => 'Region', 'admin' => 'Super admin', 'system' => 'System', 'api' => 'Core banking API'];
            @endphp
            <div class="overflow-hidden bg-white p-6 shadow-xl dark:bg-gray-800 sm:rounded-lg" id="history" data-no-comment>
                <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                    <h3 class="text-base font-bold uppercase tracking-wide text-green-800">Timeline &mdash; every change, action and print, who did it and when <x-help.info topic="timeline" label="How to read the timeline" /></h3>
                    <span class="text-xs text-gray-500">{{ $accountOpeningRequest->histories->count() }} {{ \Illuminate\Support\Str::plural('entry', $accountOpeningRequest->histories->count()) }}, newest first</span>
                </div>
                <ol class="space-y-4">
                    @forelse ($accountOpeningRequest->histories->reverse() as $entry)
                        <li class="rounded-lg border border-gray-200 p-3" data-history="{{ $entry->event }}">
                            <div class="flex flex-wrap items-center gap-2 text-sm">
                                <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $eventTone[$entry->event] ?? 'bg-gray-100 text-gray-800' }}">{{ $eventLabels[$entry->event] ?? \Illuminate\Support\Str::headline($entry->event) }}@if ($entry->step) &middot; {{ $steps[$entry->step] ?? $entry->step }}@endif</span>
                                <span class="font-semibold">{{ $entry->user?->name ?? 'System' }}</span>
                                @if ($entry->stage)
                                    <span class="rounded bg-gray-50 px-1.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-gray-600 ring-1 ring-gray-200" data-stage="{{ $entry->stage }}">{{ $stageLabels[$entry->stage] ?? $entry->stage }}</span>
                                @endif
                                <span class="text-xs text-gray-500">{{ $entry->created_at?->format('d.m.Y H:i:s') }}</span>
                                @if ($entry->from_status && $entry->to_status && $entry->from_status !== $entry->to_status)
                                    <span class="text-xs text-gray-600">{{ \App\Services\AccountOpeningWorkflow::statusLabel($entry->from_status) }} &rarr; <b>{{ \App\Services\AccountOpeningWorkflow::statusLabel($entry->to_status) }}</b></span>
                                @endif
                                @if ($entry->ip_address)
                                    <span class="ms-auto text-[11px] text-gray-400" title="{{ $entry->user_agent }}">IP {{ $entry->ip_address }}</span>
                                @endif
                            </div>
                            @if ($entry->note)
                                <p class="mt-1 text-sm text-gray-700">{{ $entry->note }}</p>
                            @endif
                            @if ($entry->changes)
                                <details class="mt-2">
                                    <summary class="cursor-pointer text-xs font-semibold text-blue-800">{{ count($entry->changes) }} {{ \Illuminate\Support\Str::plural('change', count($entry->changes)) }}</summary>
                                    <table class="mt-2 w-full text-xs">
                                        <thead><tr class="bg-gray-100 text-left"><th class="px-2 py-1">Field</th><th class="px-2 py-1">Before</th><th class="px-2 py-1">After</th></tr></thead>
                                        <tbody>
                                            @foreach ($entry->changes as $field => $change)
                                                <tr class="border-b border-gray-100">
                                                    <td class="px-2 py-1 font-semibold">{{ $field }}</td>
                                                    <td class="px-2 py-1 text-red-800">{{ $change['old'] ?? '—' }}</td>
                                                    <td class="px-2 py-1 text-green-800">{{ $change['new'] ?? '—' }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </details>
                            @endif
                        </li>
                    @empty
                        <li class="text-sm text-gray-500">No history yet.</li>
                    @endforelse
                </ol>
            </div>
