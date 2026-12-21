{{--
    Settings > Core banking: one card per core banking system (new form -> new CBS, old form -> old CBS), the master
    switch and attachment limit, the sandbox receivers, a connection test per system, the pull-API tokens and the last
    transmissions. Saved tokens are never shown; a blank token field keeps the saved one.
--}}
@php
    $editions = $summary['editions'];
    $cbsTone = ['acknowledged' => 'bg-green-100 text-green-800', 'sent' => 'bg-blue-100 text-blue-800', 'failed' => 'bg-red-100 text-red-800'];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('settings.index') }}">Settings</a><span aria-hidden="true">›</span><span>Core banking</span>
                </nav>
                <h1 class="ak-title">Core banking integration</h1>
                <p class="ak-sub">Where approved account openings are sent: new form → new core banking system, old form → old core banking system.</p>
            </div>
            <div class="ak-head-actions">
                <x-help.button topic="overview" />
                @can('manage account opening desk')
                    <a href="{{ route('account-openings.desk.board') }}" class="ak-btn ak-btn-outline">Desk board</a>
                @endcan
                <a href="{{ route('settings.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Settings</a>
            </div>
        </div>
    </x-slot>

    <x-help.window guide="core-banking" topic="overview" />
    @include('settings.partials.ui-style')
    <style>
        .cb-grid { display: grid; gap: 20px; grid-template-columns: 1fr; }
        @media (min-width: 1024px) { .cb-grid { grid-template-columns: 1fr 1fr; } }
        .cb-label { display: flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600; color: #334155; margin-bottom: 4px; }
        .cb-input { width: 100%; border: 1px solid #cbd5e1; border-radius: 8px; padding: 8px 10px; font-size: 14px; background: #fff; }
        .cb-input:focus { outline: none; border-color: #1e3a8a; box-shadow: 0 0 0 3px rgba(30, 58, 138, .15); }
        .cb-hint { font-size: 12px; color: #64748b; margin-top: 4px; }
        .cb-switch { display: inline-flex; align-items: center; gap: 10px; cursor: pointer; font-weight: 600; font-size: 14px; }
        .cb-switch input { width: 18px; height: 18px; }
        .cb-tag { display: inline-flex; align-items: center; gap: 4px; border-radius: 999px; padding: 2px 10px; font-size: 12px; font-weight: 700; }
        .cb-code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; background: #f1f5f9; border-radius: 6px; padding: 2px 6px; word-break: break-all; }
    </style>

    <div class="ak-page" x-data="{ tests: {}, async test(edition) {
            this.tests[edition] = { busy: true };
            try {
                const response = await fetch(@js(url('settings/core-banking/test')) + '/' + edition, { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' } });
                this.tests[edition] = await response.json();
            } catch (error) { this.tests[edition] = { ok: false, message: String(error) }; }
        } }">
        <x-status-message />

        @if (session('plainToken'))
            <div class="ak-alert ak-alert-warn" role="alert" data-plain-token x-data="{ copied: false }">
                <strong>New API token — copy it now, it is shown only once:</strong>
                <div class="flex flex-wrap items-center gap-2 mt-2">
                    <code class="cb-code" x-ref="token">{{ session('plainToken') }}</code>
                    <button type="button" class="ak-btn ak-btn-sm ak-btn-outline" @click="navigator.clipboard.writeText($refs.token.textContent); copied = true" x-text="copied ? 'Copied' : 'Copy'">Copy</button>
                </div>
            </div>
        @endif

        @if ($errors->any())
            <div class="ak-alert ak-alert-error" role="alert">
                <ul class="list-disc ps-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        {{-- Status of both systems --}}
        <section class="ak-kpis" aria-label="Core banking status">
            @foreach ($editions as $key => $edition)
                @php($done = $counts[$key] ?? collect())
                <div class="ak-kpi" data-cbs-status="{{ $key }}">
                    <span class="ak-kpi-icon {{ $summary['enabled'] && $edition['enabled'] && $edition['effective_endpoint'] ? 'ak-tone-green' : 'ak-tone-amber' }}" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 21v-8.25M15.75 21v-8.25M8.25 21v-8.25M3 9l9-6 9 6m-1.5 12V10.332A48.36 48.36 0 0 0 12 9.75c-2.551 0-5.056.2-7.5.582V21M3 21h18" /></svg></span>
                    <span class="ak-kpi-body">
                        <span class="ak-kpi-label">{{ $edition['label'] }}</span>
                        <span class="ak-kpi-value ak-kpi-value-sm">
                            @if (! $summary['enabled'] || ! $edition['enabled']) Switched off
                            @elseif (! $edition['effective_endpoint']) No endpoint
                            @elseif ($edition['uses_sandbox']) Sandbox
                            @else Live endpoint @endif
                        </span>
                        <span class="ak-kpi-hint">{{ ucfirst($key) }} form · accepted {{ $done['acknowledged'] ?? 0 }} · waiting {{ $done['sent'] ?? 0 }} · failed {{ $done['failed'] ?? 0 }}</span>
                    </span>
                </div>
            @endforeach
            <div class="ak-kpi">
                <span class="ak-kpi-icon ak-tone-navy" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 0 1 3 3m3 0a6 6 0 0 1-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1 1 21.75 8.25Z" /></svg></span>
                <span class="ak-kpi-body">
                    <span class="ak-kpi-label">Pull API tokens</span>
                    <span class="ak-kpi-value">{{ $tokens->count() }}</span>
                    <span class="ak-kpi-hint">for the core banking side to read and confirm</span>
                </span>
            </div>
        </section>

        <form method="POST" action="{{ route('settings.core-banking.update') }}" class="mt-5" data-cbs-settings-form>
            @csrf
            @method('PUT')

            {{-- General --}}
            <div class="ak-card p-5 mb-5">
                <h2 class="text-base font-bold text-gray-900 flex items-center gap-2">General <x-help.info topic="general" label="Master switch and attachment limit" /></h2>
                <div class="grid gap-4 sm:grid-cols-2 mt-3">
                    <div>
                        <input type="hidden" name="enabled" value="0">
                        <label class="cb-switch"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $summary['enabled']))> Hand-off to core banking is on</label>
                        <p class="cb-hint">Master switch. Off: nothing is sent to either system (the requests wait on the operations desk).</p>
                    </div>
                    <div>
                        <label class="cb-label" for="attachment_max_kb">Largest attachment sent inside the document (KB) <x-help.info topic="attachments" label="Attachments" /></label>
                        <input id="attachment_max_kb" name="attachment_max_kb" type="number" min="64" max="102400" step="1" required inputmode="numeric" class="cb-input" value="{{ old('attachment_max_kb', $summary['attachment_max_kb']) }}">
                        <p class="cb-hint">64 – 102,400 KB. A larger file is always sent as a download link with its SHA-256.</p>
                    </div>
                </div>
            </div>

            {{-- One card per system --}}
            <div class="cb-grid">
                @foreach ($editions as $key => $edition)
                    <div class="ak-card p-5" data-edition-card="{{ $key }}">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <h2 class="text-base font-bold text-gray-900 flex items-center gap-2">{{ $edition['label'] }} <x-help.info topic="editions" label="Why two systems" /></h2>
                                <p class="text-sm text-gray-600">Receives <strong>{{ $key }} form</strong> requests ({{ $key === 'new' ? 'digital wizard' : 'printed paper form' }}).</p>
                            </div>
                            @if ($edition['uses_sandbox'])
                                <span class="cb-tag bg-amber-100 text-amber-800">Sandbox</span>
                            @elseif ($edition['endpoint'])
                                <span class="cb-tag bg-green-100 text-green-800">Live</span>
                            @else
                                <span class="cb-tag bg-gray-100 text-gray-700">Not set</span>
                            @endif
                        </div>

                        <div class="grid gap-4 mt-4">
                            <div>
                                <input type="hidden" name="{{ $key }}[enabled]" value="0">
                                <label class="cb-switch"><input type="checkbox" name="{{ $key }}[enabled]" value="1" @checked(old("{$key}.enabled", $edition['enabled']))> Send {{ $key }}-form requests to this system</label>
                            </div>
                            <div>
                                <label class="cb-label" for="{{ $key }}-label">Display name</label>
                                <input id="{{ $key }}-label" name="{{ $key }}[label]" type="text" maxlength="80" class="cb-input" value="{{ old("{$key}.label", $edition['label']) }}">
                            </div>
                            <div>
                                <label class="cb-label" for="{{ $key }}-endpoint">Endpoint URL <x-help.info topic="endpoint" label="Endpoint" /></label>
                                <input id="{{ $key }}-endpoint" name="{{ $key }}[endpoint]" type="url" maxlength="490" inputmode="url" pattern="https?://.+" placeholder="https://cbs.example.bank/api/account-openings" class="cb-input" value="{{ old("{$key}.endpoint", $edition['endpoint']) }}" data-endpoint="{{ $key }}">
                                <p class="cb-hint">Empty: the built-in sandbox receives them (when the sandbox is on). Now: <span class="cb-code">{{ $edition['effective_endpoint'] ?? 'nowhere — nothing can be sent' }}</span></p>
                            </div>
                            <div x-data="{ show: false }">
                                <label class="cb-label" for="{{ $key }}-token">Bearer token <x-help.info topic="token" label="Token" /></label>
                                <div class="flex gap-2">
                                    <input id="{{ $key }}-token" name="{{ $key }}[token]" :type="show ? 'text' : 'password'" type="password" maxlength="2000" autocomplete="new-password" class="cb-input" placeholder="{{ $edition['has_token'] ? '•••••••• saved (leave blank to keep)' : 'Not set' }}">
                                    <button type="button" class="ak-btn ak-btn-sm ak-btn-outline" @click="show = !show" x-text="show ? 'Hide' : 'Show'">Show</button>
                                </div>
                                <p class="cb-hint">Stored encrypted and never shown again. @if ($edition['has_token'])<label class="inline-flex items-center gap-1 ms-2"><input type="checkbox" name="{{ $key }}[token_clear]" value="1"> remove the saved token</label>@endif</p>
                            </div>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label class="cb-label" for="{{ $key }}-timeout">Timeout (seconds) <x-help.info topic="timeout" label="Timeout" /></label>
                                    <input id="{{ $key }}-timeout" name="{{ $key }}[timeout]" type="number" min="1" max="300" required inputmode="numeric" class="cb-input" value="{{ old("{$key}.timeout", $edition['timeout']) }}">
                                </div>
                                <div>
                                    <label class="cb-label" for="{{ $key }}-attachments">Attachments <x-help.info topic="attachments" label="Attachments" /></label>
                                    <select id="{{ $key }}-attachments" name="{{ $key }}[attachments]" class="cb-input">
                                        <option value="inline" @selected(old("{$key}.attachments", $edition['attachments']) === 'inline')>Inside the document (base64)</option>
                                        <option value="reference" @selected(old("{$key}.attachments", $edition['attachments']) === 'reference')>Download links only</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4 border-t pt-4 flex flex-wrap items-center gap-3">
                            <button type="button" class="ak-btn ak-btn-outline" @click="test('{{ $key }}')" :disabled="tests['{{ $key }}']?.busy" data-test-connection="{{ $key }}">
                                <span x-show="! tests['{{ $key }}']?.busy">Test connection</span><span x-show="tests['{{ $key }}']?.busy" x-cloak>Testing…</span>
                            </button>
                            <x-help.info topic="test" label="Test connection" />
                            <template x-if="tests['{{ $key }}'] && ! tests['{{ $key }}'].busy">
                                <div class="text-sm w-full" data-test-result="{{ $key }}">
                                    <span class="cb-tag" :class="tests['{{ $key }}'].ok ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'" x-text="tests['{{ $key }}'].ok ? 'Reachable' : 'Not reachable'"></span>
                                    <span class="ms-2 text-gray-600" x-text="'HTTP ' + (tests['{{ $key }}'].status ?? '–') + ' · ' + (tests['{{ $key }}'].ms ?? 0) + ' ms'"></span>
                                    <div class="cb-code mt-2" x-text="tests['{{ $key }}'].message"></div>
                                </div>
                            </template>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Sandbox --}}
            <div class="ak-card p-5 mt-5" data-sandbox-card>
                <h2 class="text-base font-bold text-gray-900 flex items-center gap-2">Sandbox receivers <x-help.info topic="sandbox" label="Sandbox" /></h2>
                <p class="text-sm text-gray-600">Built-in stand-ins for the two systems, for testing end to end before the bank's endpoints are ready. Each checks the schema, checksum, approval, customers and every attachment hash, and refuses the other edition's requests.</p>
                <div class="grid gap-4 sm:grid-cols-2 mt-3">
                    <div>
                        <input type="hidden" name="sandbox_enabled" value="0">
                        <label class="cb-switch"><input type="checkbox" name="sandbox_enabled" value="1" @checked(old('sandbox_enabled', $summary['sandbox_enabled']))> Sandbox is on</label>
                        @if (app()->isProduction())
                            <label class="flex items-center gap-2 text-sm text-red-700 mt-2"><input type="checkbox" name="sandbox_confirm" value="1"> This is production: I confirm switching the sandbox on.</label>
                        @endif
                        <ul class="cb-hint mt-2 space-y-1">
                            <li>New: <span class="cb-code">{{ route('api.core-banking.sandbox.receive', ['edition' => 'new']) }}</span></li>
                            <li>Old: <span class="cb-code">{{ route('api.core-banking.sandbox.receive', ['edition' => 'old']) }}</span></li>
                        </ul>
                    </div>
                    <div>
                        <label class="cb-label" for="sandbox_token">Sandbox token</label>
                        <input id="sandbox_token" name="sandbox_token" type="password" maxlength="500" autocomplete="new-password" class="cb-input" placeholder="{{ $summary['has_sandbox_token'] ? '•••••••• saved (leave blank to keep)' : 'Not set: any token is accepted' }}">
                        @if ($summary['has_sandbox_token'])<label class="cb-hint inline-flex items-center gap-1"><input type="checkbox" name="sandbox_token_clear" value="1"> remove the saved sandbox token</label>@endif
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-2 mt-5">
                <a href="{{ route('settings.index') }}" class="ak-btn ak-btn-outline">Cancel</a>
                <button type="submit" class="ak-btn ak-btn-primary" data-save-cbs>Save settings</button>
            </div>
        </form>

        {{-- Pull API --}}
        <div class="ak-card p-5 mt-6" data-pull-api>
            <h2 class="text-base font-bold text-gray-900 flex items-center gap-2">Pull API and tokens <x-help.info topic="pull-api" label="Pull API" /></h2>
            <p class="text-sm text-gray-600">The core banking side may instead read approved requests itself and confirm each one. A token reads only the edition it was issued for.</p>
            <ul class="text-sm mt-3 space-y-1">
                <li><span class="cb-tag bg-blue-100 text-blue-800">GET</span> <span class="cb-code">{{ route('api.core-banking.account-openings.index') }}?edition=new|old&amp;cbs_status=pending</span></li>
                <li><span class="cb-tag bg-blue-100 text-blue-800">GET</span> <span class="cb-code">{{ url('api/v1/core-banking/account-openings/{id}') }}</span></li>
                <li><span class="cb-tag bg-blue-100 text-blue-800">GET</span> <span class="cb-code">{{ url('api/v1/core-banking/account-openings/{id}/attachments/{attachment}') }}</span></li>
                <li><span class="cb-tag bg-green-100 text-green-800">POST</span> <span class="cb-code">{{ url('api/v1/core-banking/account-openings/{id}/acknowledge') }}</span> <span class="text-gray-500">{"reference": "…"}</span></li>
            </ul>

            <form method="POST" action="{{ route('settings.core-banking.tokens.store') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5 items-end mt-4" data-issue-token>
                @csrf
                <div class="lg:col-span-2">
                    <label class="cb-label" for="token-user">Integration user</label>
                    <select id="token-user" name="user_id" class="cb-input" required>
                        <option value="">Choose…</option>
                        @foreach ($integrationUsers as $integrationUser)
                            <option value="{{ $integrationUser->id }}" @selected(old('user_id') == $integrationUser->id)>{{ $integrationUser->name }} ({{ $integrationUser->email }})</option>
                        @endforeach
                    </select>
                    <p class="cb-hint">Needs "push account openings to core banking"; reads only the offices this user sees.</p>
                </div>
                <div>
                    <label class="cb-label" for="token-name">Token name</label>
                    <input id="token-name" name="name" type="text" maxlength="100" required class="cb-input" value="{{ old('name', 'cbs-pull') }}">
                </div>
                <div>
                    <label class="cb-label" for="token-ability">System</label>
                    <select id="token-ability" name="ability" class="cb-input">
                        <option value="cbs:new">New CBS only</option>
                        <option value="cbs:old">Old CBS only</option>
                        <option value="cbs:all">Both</option>
                    </select>
                </div>
                <div>
                    <label class="cb-label" for="token-expires">Expires in (days)</label>
                    <input id="token-expires" name="expires_in_days" type="number" min="1" max="3650" inputmode="numeric" class="cb-input" value="{{ old('expires_in_days', 365) }}">
                </div>
                <div class="sm:col-span-2 lg:col-span-5"><button type="submit" class="ak-btn ak-btn-primary">Issue token</button></div>
            </form>

            <div class="overflow-x-auto mt-4">
                <table class="min-w-full text-sm" data-token-list>
                    <thead><tr class="text-left text-xs uppercase tracking-wide text-gray-500 border-b"><th class="py-2 pr-3">Name</th><th class="py-2 pr-3">User</th><th class="py-2 pr-3">System</th><th class="py-2 pr-3">Last used</th><th class="py-2 pr-3">Expires</th><th class="py-2"></th></tr></thead>
                    <tbody>
                        @forelse ($tokens as $token)
                            <tr class="border-b border-gray-100">
                                <td class="py-2 pr-3 font-semibold">{{ $token->name }}</td>
                                <td class="py-2 pr-3">{{ $token->tokenable?->name ?? '–' }}</td>
                                <td class="py-2 pr-3">{{ collect($token->abilities)->map(fn ($a) => ['cbs:new' => 'New', 'cbs:old' => 'Old', 'cbs:all' => 'Both'][$a] ?? $a)->implode(', ') }}</td>
                                <td class="py-2 pr-3">{{ $token->last_used_at?->bank()->format('d.m.Y H:i') ?? 'never' }}</td>
                                <td class="py-2 pr-3">{{ $token->expires_at?->bank()->format('d.m.Y') ?? 'never' }}</td>
                                <td class="py-2 text-right">
                                    <form method="POST" action="{{ route('settings.core-banking.tokens.destroy', $token->id) }}" x-data @submit="if (! confirm('Revoke this token? The core banking side can no longer use it.')) $event.preventDefault()">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="ak-btn ak-btn-sm ak-btn-danger-outline">Revoke</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-3 text-gray-500">No tokens issued.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Latest transmissions --}}
        <div class="ak-card p-5 mt-6">
            <h2 class="text-base font-bold text-gray-900 flex items-center gap-2">Latest hand-offs <x-help.info topic="log" label="Transmission log" /></h2>
            <div class="overflow-x-auto mt-3">
                <table class="min-w-full text-sm" data-transmissions>
                    <thead><tr class="text-left text-xs uppercase tracking-wide text-gray-500 border-b"><th class="py-2 pr-3">When</th><th class="py-2 pr-3">Request</th><th class="py-2 pr-3">System</th><th class="py-2 pr-3">Result</th><th class="py-2 pr-3">HTTP</th><th class="py-2 pr-3">Reference</th><th class="py-2 pr-3">By</th><th class="py-2">Time</th></tr></thead>
                    <tbody>
                        @forelse ($transmissions as $transmission)
                            <tr class="border-b border-gray-100 align-top">
                                <td class="py-2 pr-3 whitespace-nowrap">{{ $transmission->created_at?->bank()->format('d.m.Y H:i:s') }}</td>
                                <td class="py-2 pr-3">@if ($transmission->accountOpeningRequest)<a class="ak-primary-link" href="{{ route('account-openings.show', $transmission->accountOpeningRequest) }}">{{ $transmission->accountOpeningRequest->request_number }}</a>@else – @endif</td>
                                <td class="py-2 pr-3">{{ $transmission->edition ? ucfirst($transmission->edition).' CBS' : '–' }}</td>
                                <td class="py-2 pr-3"><span class="cb-tag {{ $cbsTone[$transmission->status] ?? 'bg-gray-100' }}">{{ ucfirst($transmission->status) }}</span>
                                    @if ($transmission->error)<div class="text-xs text-red-700 mt-1 break-words">{{ \Illuminate\Support\Str::limit($transmission->error, 140) }}</div>@endif</td>
                                <td class="py-2 pr-3">{{ $transmission->http_status ?? '–' }}</td>
                                <td class="py-2 pr-3">{{ $transmission->cbs_reference ?? '–' }}</td>
                                <td class="py-2 pr-3">{{ $transmission->user?->name ?? 'Core banking' }}</td>
                                <td class="py-2">{{ $transmission->duration_ms !== null ? $transmission->duration_ms.' ms' : '–' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="py-3 text-gray-500">Nothing sent yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
