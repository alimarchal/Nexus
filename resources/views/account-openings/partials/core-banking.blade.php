{{--
    Core banking hand-off panel (approved requests only): status, reference, send button and the log of every attempt.
    Needs "push account openings to core banking" to send, or "view account opening core banking log" to see the log.
--}}
@php
    $canPushCbs = auth()->user()->can('push account openings to core banking');
    $canSeeCbsLog = $canPushCbs || auth()->user()->can('view account opening core banking log');
    $cbsTone = ['acknowledged' => 'bg-green-100 text-green-800', 'sent' => 'bg-blue-100 text-blue-800', 'failed' => 'bg-red-100 text-red-800', 'pending' => 'bg-amber-100 text-amber-800'];
    $cbsLabel = ['acknowledged' => 'Accepted by core banking', 'sent' => 'Sent, waiting for confirmation', 'failed' => 'Failed', 'pending' => 'Not sent yet'];
    $cbsSettings = app(\App\Services\CoreBanking\CoreBankingSettings::class);
    $cbsEdition = \App\Services\CoreBanking\CoreBankingClient::editionOf($accountOpeningRequest);
    $cbsHold = $accountOpeningRequest->openReferral();
@endphp

@if ($accountOpeningRequest->status === 'approved' && $canSeeCbsLog)
    <div class="bg-white shadow-sm rounded-lg border border-gray-200 p-5 mt-4 print:hidden" data-core-banking data-no-comment>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h3 class="flex items-center gap-2 text-base font-bold text-gray-900">Core banking <x-help.info topic="core-banking" label="How the core banking hand-off works" /></h3>
                <p class="text-sm text-gray-600 mt-0.5">The approved request, every customer and account record, and all attachments, in one document.</p>
                <p class="text-sm mt-1" data-cbs-system>Goes to: <strong>{{ $cbsSettings->label($cbsEdition) }}</strong>
                    <span class="text-gray-500">({{ $accountOpeningRequest->editionLabel() }} form{{ $cbsSettings->usesSandbox($cbsEdition) ? ', sandbox' : '' }})</span></p>
            </div>
            <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold {{ $cbsTone[$accountOpeningRequest->cbs_status ?? 'pending'] ?? 'bg-gray-100 text-gray-700' }}">
                {{ $cbsLabel[$accountOpeningRequest->cbs_status ?? 'pending'] ?? $accountOpeningRequest->cbs_status }}
            </span>
        </div>

        <dl class="grid grid-cols-2 sm:grid-cols-4 gap-3 mt-4 text-sm">
            <div><dt class="text-gray-500">Reference</dt><dd class="font-semibold">{{ $accountOpeningRequest->cbs_reference ?? '–' }}</dd></div>
            <div><dt class="text-gray-500">Attempts</dt><dd class="font-semibold">{{ $accountOpeningRequest->cbs_attempts }}</dd></div>
            <div><dt class="text-gray-500">Last sent</dt><dd class="font-semibold">{{ $accountOpeningRequest->cbs_pushed_at?->bank()->format('d-m-Y H:i') ?? '–' }}</dd></div>
            <div><dt class="text-gray-500">Last error</dt><dd class="font-semibold text-red-700 break-words">{{ \Illuminate\Support\Str::limit($accountOpeningRequest->cbs_last_error ?? '–', 120) }}</dd></div>
        </dl>

        <div class="flex flex-wrap gap-2 mt-4">
            @if ($cbsHold)
                <p class="w-full text-sm rounded-md bg-amber-50 border border-amber-200 text-amber-900 px-3 py-2" data-cbs-on-hold>On hold: with {{ $cbsHold->recipientName() }} for review. It can be sent once it comes back.</p>
            @elseif ($canPushCbs && $accountOpeningRequest->cbs_status !== 'acknowledged')
                <form method="POST" action="{{ route('account-openings.core-banking.push', $accountOpeningRequest) }}" x-data="{ busy: false }" @submit="busy = true">
                    @csrf
                    <button type="submit" class="inline-flex items-center px-4 py-2 rounded-md bg-blue-800 text-white text-sm font-semibold hover:bg-blue-900 disabled:opacity-60" :disabled="busy" data-cbs-push>
                        <span x-show="!busy">{{ $accountOpeningRequest->cbs_status === 'failed' ? 'Send again to core banking' : 'Send to core banking' }}</span>
                        <span x-show="busy" x-cloak>Sending…</span>
                    </button>
                </form>
            @endif
            <a href="{{ route('account-openings.core-banking.payload', $accountOpeningRequest) }}" class="inline-flex items-center px-4 py-2 rounded-md border border-gray-300 text-sm font-semibold text-gray-700 hover:bg-gray-50">Download the document (JSON)</a>
        </div>

        @if ($accountOpeningRequest->cbsTransmissions->isNotEmpty())
            <div class="overflow-x-auto mt-4">
                <table class="min-w-full text-sm" data-cbs-log>
                    <thead><tr class="text-left text-xs uppercase tracking-wide text-gray-500 border-b">
                        <th class="py-2 pr-3">When</th><th class="py-2 pr-3">System</th><th class="py-2 pr-3">By</th><th class="py-2 pr-3">Result</th><th class="py-2 pr-3">HTTP</th>
                        <th class="py-2 pr-3">Reference</th><th class="py-2 pr-3">Size</th><th class="py-2 pr-3">Files</th><th class="py-2 pr-3">Time</th><th class="py-2">Checksum</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($accountOpeningRequest->cbsTransmissions as $transmission)
                            <tr class="border-b border-gray-100 align-top">
                                <td class="py-2 pr-3 whitespace-nowrap">{{ $transmission->created_at?->bank()->format('d-m-Y H:i:s') }}</td>
                                <td class="py-2 pr-3 whitespace-nowrap">{{ $transmission->edition ? ucfirst($transmission->edition).' CBS' : '–' }}</td>
                                <td class="py-2 pr-3">{{ $transmission->user?->name ?? 'Core banking' }}</td>
                                <td class="py-2 pr-3"><span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $cbsTone[$transmission->status] ?? 'bg-gray-100' }}">{{ ucfirst($transmission->status) }}</span>
                                    @if ($transmission->error)<div class="text-xs text-red-700 mt-1 break-words">{{ \Illuminate\Support\Str::limit($transmission->error, 160) }}</div>@endif</td>
                                <td class="py-2 pr-3">{{ $transmission->http_status ?? '–' }}</td>
                                <td class="py-2 pr-3">{{ $transmission->cbs_reference ?? '–' }}</td>
                                <td class="py-2 pr-3 whitespace-nowrap">{{ $transmission->payload_bytes ? \Illuminate\Support\Number::fileSize($transmission->payload_bytes) : '–' }}</td>
                                <td class="py-2 pr-3">{{ $transmission->attachments }}</td>
                                <td class="py-2 pr-3">{{ $transmission->duration_ms !== null ? $transmission->duration_ms.' ms' : '–' }}</td>
                                <td class="py-2 font-mono text-xs text-gray-500" title="{{ $transmission->payload_hash }}">{{ $transmission->payload_hash ? substr($transmission->payload_hash, 0, 12).'…' : '–' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endif
