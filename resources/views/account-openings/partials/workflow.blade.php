            {{-- Maker -> checker -> regional approval --}}
            @php
                $statusTone = [
                    'draft' => 'bg-gray-100 text-gray-800', 'submitted' => 'bg-blue-100 text-blue-800', 'under_review' => 'bg-yellow-100 text-yellow-800',
                    'verified' => 'bg-indigo-100 text-indigo-800', 'regional_review' => 'bg-purple-100 text-purple-800',
                    'approved' => 'bg-green-100 text-green-800', 'rejected' => 'bg-red-100 text-red-800',
                ];
                $userName = fn ($u) => $u?->name ?? '—';
                $canVerify = $canVerify ?? false;
                $canApprove = $canApprove ?? $canDecide;
                $threeLevels = $workflow->regionalApprovalEnabled();
                $stage = $workflow->stage($accountOpeningRequest);
                // The stage tracker: each level, who acted and when.
                $levels = [
                    ['key' => 'maker', 'title' => 'Maker', 'hint' => 'Fills in and submits', 'user' => $accountOpeningRequest->submitter ?? $accountOpeningRequest->creator, 'at' => $accountOpeningRequest->submitted_at, 'done' => $accountOpeningRequest->submitted_at !== null && $stage !== 'maker'],
                    ['key' => 'checker', 'title' => 'Checker', 'hint' => $threeLevels ? 'Verifies at the branch' : 'Approves', 'user' => $threeLevels ? $accountOpeningRequest->verifier : $accountOpeningRequest->approver, 'at' => $threeLevels ? $accountOpeningRequest->verified_at : $accountOpeningRequest->approved_at, 'done' => in_array($stage, $threeLevels ? ['region', 'done'] : ['done'], true)],
                ];
                if ($threeLevels) {
                    $levels[] = ['key' => 'region', 'title' => 'Region', 'hint' => 'Final approval', 'user' => $accountOpeningRequest->approver, 'at' => $accountOpeningRequest->approved_at, 'done' => $stage === 'done'];
                }
                $levels[] = ['key' => 'done', 'title' => 'Approved & locked', 'hint' => 'Account active', 'user' => null, 'at' => $accountOpeningRequest->locked_at, 'done' => $stage === 'done'];
            @endphp
            <div class="overflow-hidden bg-white p-6 shadow-xl dark:bg-gray-800 sm:rounded-lg" id="workflow" data-no-comment>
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
                            @if ($accountOpeningRequest->isLocked())
                                <span class="inline-flex items-center gap-1 rounded-full bg-slate-800 px-3 py-1 text-sm font-semibold text-white" data-locked>
                                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" /></svg>
                                    Locked
                                </span>
                            @elseif (! $accountOpeningRequest->isEditable())
                                <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-3 py-1 text-sm font-semibold text-slate-700" data-maker-locked>Locked for the maker</span>
                            @endif
                            @if ($accountOpeningRequest->return_count > 0)
                                <span class="inline-flex rounded-full bg-red-50 px-3 py-1 text-xs font-semibold text-red-800">Returned {{ $accountOpeningRequest->return_count }} {{ \Illuminate\Support\Str::plural('time', $accountOpeningRequest->return_count) }}</span>
                            @endif
                        </p>
                    </div>

                    <div class="flex flex-wrap items-start gap-2">
                        @if ($accountOpeningRequest->isEditable())
                            @can('submit account openings')
                                <form method="POST" action="{{ route('account-openings.submit', $accountOpeningRequest) }}">
                                    @csrf
                                    <button type="submit" @disabled(! $allComplete)
                                        class="inline-flex items-center rounded-md border border-transparent bg-blue-950 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-green-800 disabled:cursor-not-allowed disabled:opacity-50">
                                        {{ $accountOpeningRequest->status === 'rejected' ? 'Resubmit to Checker' : ($threeLevels ? 'Submit to Checker' : 'Submit for Approval') }}
                                    </button>
                                </form>
                            @endcan
                        @endif

                        @if ($canApprove)
                            <form method="POST" action="{{ route('account-openings.approve', $accountOpeningRequest) }}">
                                @csrf
                                <button type="submit"
                                    class="inline-flex items-center rounded-md border border-transparent bg-green-800 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-green-900">
                                    {{ $threeLevels ? 'Regional Approval: Approve & Activate' : 'Approve & Activate Account' }}
                                </button>
                            </form>
                        @endif
                    </div>
                </div>

                {{-- Stage tracker --}}
                <ol class="mb-5 grid grid-cols-1 gap-2 {{ count($levels) === 4 ? 'sm:grid-cols-4' : 'sm:grid-cols-3' }}" aria-label="Approval stages" data-stage="{{ $stage }}">
                    @foreach ($levels as $index => $level)
                        @php
                            $current = $level['key'] === $stage || ($stage === 'done' && $level['key'] === 'done');
                            $tone = $level['done'] ? 'border-green-300 bg-green-50' : ($current ? 'border-blue-400 bg-blue-50 ring-2 ring-blue-200' : 'border-gray-200 bg-white');
                        @endphp
                        <li class="rounded-lg border p-3 {{ $tone }}" data-level="{{ $level['key'] }}" @if ($current) aria-current="step" @endif>
                            <div class="flex items-center gap-2">
                                <span class="inline-grid size-6 place-items-center rounded-full text-xs font-bold {{ $level['done'] ? 'bg-green-700 text-white' : ($current ? 'bg-blue-700 text-white' : 'bg-gray-200 text-gray-700') }}">
                                    @if ($level['done'])&#10003;@else{{ $index + 1 }}@endif
                                </span>
                                <span class="text-sm font-bold text-gray-900">{{ $level['title'] }}</span>
                            </div>
                            <p class="mt-1 text-xs text-gray-600">{{ $level['hint'] }}</p>
                            @if ($level['user'] || $level['at'])
                                <p class="mt-1 text-xs font-semibold text-gray-800">{{ $userName($level['user']) }}</p>
                                <p class="text-xs text-gray-500">{{ $level['at']?->format('d.m.Y H:i') }}</p>
                            @elseif ($current)
                                <p class="mt-1 text-xs font-semibold text-blue-800">Waiting here</p>
                            @endif
                        </li>
                    @endforeach
                </ol>

                {{-- Who did what --}}
                <dl class="mb-4 grid grid-cols-1 gap-3 text-sm md:grid-cols-4">
                    <div><dt class="text-gray-500">Maker (started by)</dt><dd class="font-semibold">{{ $userName($accountOpeningRequest->creator) }}</dd><dd class="text-xs text-gray-500">{{ $accountOpeningRequest->created_at?->format('d.m.Y H:i') }}</dd></div>
                    <div><dt class="text-gray-500">Submitted by</dt><dd class="font-semibold">{{ $userName($accountOpeningRequest->submitter) }}</dd><dd class="text-xs text-gray-500">{{ $accountOpeningRequest->submitted_at?->format('d.m.Y H:i') ?? 'Not submitted yet' }}</dd></div>
                    @if ($threeLevels)
                        <div><dt class="text-gray-500">Checker (verified by)</dt><dd class="font-semibold">{{ $userName($accountOpeningRequest->verifier) }}</dd><dd class="text-xs text-gray-500">{{ $accountOpeningRequest->verified_at?->format('d.m.Y H:i') ?? 'Not verified' }}</dd></div>
                        <div><dt class="text-gray-500">Region (approved by)</dt><dd class="font-semibold">{{ $userName($accountOpeningRequest->approver) }}</dd><dd class="text-xs text-gray-500">{{ $accountOpeningRequest->approved_at?->format('d.m.Y H:i') ?? 'Not approved' }}</dd></div>
                    @else
                        <div><dt class="text-gray-500">Checker (approved by)</dt><dd class="font-semibold">{{ $userName($accountOpeningRequest->approver) }}</dd><dd class="text-xs text-gray-500">{{ $accountOpeningRequest->approved_at?->format('d.m.Y H:i') ?? 'Not approved' }}</dd></div>
                    @endif
                    @if ($accountOpeningRequest->status === 'rejected')
                        <div><dt class="text-gray-500">Returned by ({{ $accountOpeningRequest->returned_stage === 'region' ? 'region' : 'checker' }})</dt><dd class="font-semibold">{{ $userName($accountOpeningRequest->rejecter) }}</dd><dd class="text-xs text-gray-500">{{ $accountOpeningRequest->rejected_at?->format('d.m.Y H:i') }}</dd></div>
                    @elseif ($accountOpeningRequest->unlocked_at)
                        <div><dt class="text-gray-500">Last unlocked by</dt><dd class="font-semibold">{{ $userName($accountOpeningRequest->unlocker) }}</dd><dd class="text-xs text-gray-500">{{ $accountOpeningRequest->unlocked_at->format('d.m.Y H:i') }}</dd></div>
                    @endif
                    <div><dt class="text-gray-500">Printed</dt><dd class="font-semibold" data-print-count>{{ $accountOpeningRequest->print_count }} {{ \Illuminate\Support\Str::plural('time', $accountOpeningRequest->print_count) }}</dd><dd class="text-xs text-gray-500">{{ $accountOpeningRequest->last_printed_at ? 'Last: '.$userName($accountOpeningRequest->lastPrinter).', '.$accountOpeningRequest->last_printed_at->format('d.m.Y H:i') : 'Never printed' }}</dd></div>
                </dl>

                @if ($accountOpeningRequest->verification_note && in_array($stage, ['region', 'done'], true))
                    <div class="mb-4 rounded-md border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm text-indigo-900"><b>Checker's note:</b> {{ $accountOpeningRequest->verification_note }}</div>
                @endif

                @if ($accountOpeningRequest->status === 'rejected' && $accountOpeningRequest->rejection_reason)
                    <div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900"><b>Returned by the {{ $accountOpeningRequest->returned_stage === 'region' ? 'region' : 'checker' }}:</b> {{ rtrim($accountOpeningRequest->rejection_reason, '. ') }}. Correct the form and resubmit it; it goes to the checker{{ $threeLevels ? ' and the region' : '' }} again.</div>
                @endif

                @if ($accountOpeningRequest->isLocked())
                    <div class="mb-4 rounded-md border border-slate-300 bg-slate-50 px-4 py-3 text-sm text-slate-800">This request is approved and locked for every user. Only a super admin can unlock it for changes.</div>
                @elseif ($stage === 'checker')
                    <div class="mb-4 rounded-md border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
                        Waiting for the branch checker. The maker cannot change it now.
                        @if ($isMaker && ! $workflow->selfApprovalAllowed())
                            You created or submitted this request, so a different user has to {{ $threeLevels ? 'verify' : 'approve' }} or return it.
                        @endif
                    </div>
                @elseif ($stage === 'region')
                    <div class="mb-4 rounded-md border border-purple-200 bg-purple-50 px-4 py-3 text-sm text-purple-900">
                        Verified at the branch and waiting for the region's approval ({{ $accountOpeningRequest->branch?->region?->name ?? 'region' }}). The maker and the checker cannot change it now.
                    </div>
                @endif

                @if ($canVerify)
                    <form method="POST" action="{{ route('account-openings.verify', $accountOpeningRequest) }}" class="mb-4 rounded-md border border-indigo-300 bg-indigo-50/50 p-3" data-verify-form>
                        @csrf
                        <label for="verify_note" class="block text-sm font-semibold text-indigo-950">Checker: verify the form against the original documents and send it to the region</label>
                        <textarea id="verify_note" name="note" rows="2" maxlength="2000" placeholder="Optional note for the region (e.g. original CNIC seen, biometric verified)" class="mt-2 w-full rounded-md border-gray-400 text-sm">{{ old('note') }}</textarea>
                        <button type="submit" class="mt-2 inline-flex items-center rounded-md bg-indigo-800 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-indigo-900">Verify &amp; send to region</button>
                    </form>
                @endif

                @if ($canDecide)
                    <form method="POST" action="{{ route('account-openings.reject', $accountOpeningRequest) }}" class="mb-4 rounded-md border border-gray-300 p-3" x-data="{ open: {{ $errors->has('reason') ? 'true' : 'false' }} }">
                        @csrf
                        <button type="button" @click="open = !open" class="text-sm font-semibold text-red-700 underline">Return this request to the maker…</button>
                        <div x-show="open" x-cloak class="mt-2 space-y-2">
                            <label for="reject_reason" class="block text-sm font-semibold">Reason for returning (the maker sees this) <span class="text-red-600">*</span></label>
                            <textarea id="reject_reason" name="reason" rows="3" maxlength="2000" class="w-full rounded-md border-gray-400 text-sm" required>{{ old('reason') }}</textarea>
                            <button type="submit" class="rounded-md bg-red-700 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-red-800">Reject &amp; return to maker</button>
                        </div>
                    </form>
                @endif

                @if ($canUnlock)
                    <form method="POST" action="{{ route('account-openings.unlock', $accountOpeningRequest) }}" class="mb-4 rounded-md border border-amber-300 bg-amber-50 p-3" x-data="{ open: {{ $errors->has('reason') ? 'true' : 'false' }} }">
                        @csrf
                        <button type="button" @click="open = !open" class="text-sm font-semibold text-amber-800 underline">Unlock this request for changes (super admin)…</button>
                        <div x-show="open" x-cloak class="mt-2 space-y-2">
                            <label for="unlock_reason" class="block text-sm font-semibold">Why does this approved request need to change? <span class="text-red-600">*</span></label>
                            <textarea id="unlock_reason" name="reason" rows="3" maxlength="2000" class="w-full rounded-md border-gray-400 text-sm" required>{{ old('reason') }}</textarea>
                            <p class="text-xs text-gray-700">Only this request is unlocked. It goes back to Draft and must be submitted, verified and approved again, which locks it once more.</p>
                            <button type="submit" class="rounded-md bg-amber-700 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-amber-800">Unlock request</button>
                        </div>
                    </form>
                @endif

            </div>
