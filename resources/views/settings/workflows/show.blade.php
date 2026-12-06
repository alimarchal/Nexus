{{--
    Settings > Workflows > one version: the flow chart, the stages and the routes between them. On a draft every row can
    be edited, stages and routes added or deleted, the draft checked and published with a change note.
--}}
@php
    $editable = $version->isDraft();
    $check = session('workflow_check', $check);
    $stageOptions = $stages->mapWithKeys(fn ($stage) => [$stage->id => $stage->name.' ('.$stage->key.')']);
    $describe = function (?array $node) use (&$describe, $fields, $operators): string {
        if (empty($node)) {
            return '';
        }
        foreach (['all' => ' and ', 'any' => ' or '] as $group => $joiner) {
            if (array_key_exists($group, $node)) {
                return implode($joiner, array_map(fn ($child) => $describe((array) $child), (array) $node[$group]));
            }
        }
        $value = $node['value'] ?? null;
        $value = is_array($value) ? implode(', ', $value) : (is_bool($value) ? ($value ? 'yes' : 'no') : (string) $value);

        return trim(($fields[$node['field'] ?? '']['label'] ?? ($node['field'] ?? '?')).' '.($operators[$node['op'] ?? ''] ?? ($node['op'] ?? '')).' '.$value);
    };
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('settings.index') }}">Settings</a><span aria-hidden="true">›</span>
                    <a href="{{ route('settings.workflows.index') }}">Workflows</a><span aria-hidden="true">›</span><span>Version {{ $version->number }}</span>
                </nav>
                <h1 class="ak-title">{{ $version->definition->name }} · version {{ $version->number }}
                    <span class="ak-status {{ ['published' => 'ak-status-green', 'draft' => 'ak-status-amber'][$version->status] ?? 'ak-status-slate' }} align-middle text-sm">{{ ucfirst($version->status) }}</span>
                </h1>
                <p class="ak-sub">{{ $editable ? 'Draft: change it freely. The published version keeps running until you publish this one.' : 'Read-only. To change the route, open a draft from the Workflows page.' }}</p>
            </div>
            <div class="ak-head-actions">
                <x-help.button topic="editor" />
                @if ($editable)
                    <form method="POST" action="{{ route('settings.workflows.draft.destroy', $version) }}" x-data @submit="if (! confirm('Delete this draft and all its changes?')) $event.preventDefault()">
                        @csrf @method('DELETE')
                        <button type="submit" class="ak-btn ak-btn-outline">Delete draft</button>
                    </form>
                @endif
                <a href="{{ route('settings.workflows.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Workflows</a>
            </div>
        </div>
    </x-slot>

    <x-help.window guide="account-opening-workflow" topic="editor" />

    @include('settings.partials.ui-style')
    <style>
        .wf-input { width: 100%; border: 1px solid #cbd5e1; border-radius: 8px; padding: 6px 8px; font-size: 13px; background: #fff; }
        .wf-label { display: block; font-size: 12px; font-weight: 600; color: #334155; margin-bottom: 2px; }
        .wf-chart { overflow-x: auto; background: #f8fafc; border-radius: 12px; padding: 8px; }
    </style>

    <div class="ak-page space-y-4">
        <x-status-message />
        @if ($errors->any())
            <div class="rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                <b>Not saved:</b>
                <ul class="list-disc ps-5">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
            </div>
        @endif

        {{-- Checks --}}
        <section class="ak-card p-4" data-workflow-check>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-base font-bold">Checks</h2>
                @if ($editable)
                    <form method="POST" action="{{ route('settings.workflows.validate', $version) }}">
                        @csrf
                        <button type="submit" class="ak-btn ak-btn-sm ak-btn-outline">Run the publish checks</button>
                    </form>
                @endif
            </div>
            @if (empty($check['errors']) && empty($check['warnings']))
                <p class="mt-2 text-sm text-green-800">No problems found.</p>
            @endif
            @if (! empty($check['errors']))
                <ul class="mt-2 list-disc space-y-1 ps-5 text-sm text-red-800" data-check-errors>@foreach ($check['errors'] as $message)<li>{{ $message }}</li>@endforeach</ul>
            @endif
            @if (! empty($check['warnings']))
                <ul class="mt-2 list-disc space-y-1 ps-5 text-sm text-amber-800" data-check-warnings>@foreach ($check['warnings'] as $message)<li>{{ $message }}</li>@endforeach</ul>
            @endif
        </section>

        {{-- Chart --}}
        <section class="ak-card p-4">
            <h2 class="text-base font-bold mb-2">Flow chart</h2>
            <div class="wf-chart">{!! $chart !!}</div>
            <p class="mt-2 text-xs text-gray-500">Blue: start. White: a person acts. Grey: the system. Green / red rounded: end (completed / declined). Dashed orange arrows go back to an earlier stage. "(if…)" marks a route with a condition.</p>
        </section>

        {{-- Stages --}}
        <section class="ak-card p-4">
            <h2 class="text-base font-bold">Stages</h2>
            <div class="mt-2 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead><tr class="text-left text-xs uppercase tracking-wide text-gray-500 border-b bg-gray-50">
                        <th class="py-2 px-2">Order</th><th class="py-2 px-2">Stage</th><th class="py-2 px-2">Kind</th><th class="py-2 px-2">Who acts</th><th class="py-2 px-2">Scope / queue</th><th class="py-2 px-2">Form editable</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($stages as $stage)
                            <tr class="border-b border-gray-100 align-top" data-stage-row="{{ $stage->key }}">
                                <td class="py-2 px-2">{{ $stage->sort }}</td>
                                <td class="py-2 px-2"><b>{{ $stage->name }}</b><div class="text-xs text-gray-500">{{ $stage->key }}</div>
                                    @if ($editable)
                                        <details class="mt-1">
                                            <summary class="cursor-pointer text-xs font-semibold text-blue-800">Edit</summary>
                                            <div class="mt-2 w-[min(90vw,46rem)] rounded-md border border-gray-200 bg-gray-50 p-3">
                                                @include('settings.workflows._stage-form', ['stage' => $stage, 'action' => route('settings.workflows.stages.update', [$version, $stage]), 'method' => 'PUT'])
                                                <form method="POST" action="{{ route('settings.workflows.stages.destroy', [$version, $stage]) }}" class="mt-2" x-data @submit="if (! confirm('Delete the stage {{ addslashes($stage->name) }} and every route to or from it?')) $event.preventDefault()">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="text-xs font-semibold text-red-700">Delete this stage</button>
                                                </form>
                                            </div>
                                        </details>
                                    @endif
                                </td>
                                <td class="py-2 px-2">{{ ucfirst($stage->kind) }}{{ $stage->terminal_outcome ? ' ('.$stage->terminal_outcome.')' : '' }}</td>
                                <td class="py-2 px-2">{{ $stage->actor_permission ?? '—' }}</td>
                                <td class="py-2 px-2">{{ $stage->scope }}<div class="text-xs text-gray-500">{{ $stage->queue_mode }}</div></td>
                                <td class="py-2 px-2">{{ $stage->form_editable ? 'Yes' : 'No' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($editable)
                <details class="mt-3 rounded-md border border-blue-200 bg-blue-50/40 p-3" data-stage-form>
                    <summary class="cursor-pointer text-sm font-bold text-blue-900">Add a stage</summary>
                    <div class="mt-2">@include('settings.workflows._stage-form', ['stage' => null, 'action' => route('settings.workflows.stages.store', $version), 'method' => 'POST'])</div>
                </details>
            @endif
        </section>

        {{-- Routes --}}
        <section class="ak-card p-4">
            <h2 class="text-base font-bold">Routes (actions between stages)</h2>
            <p class="text-xs text-gray-500">Routes with the same action from one stage are tried in priority order (lowest first); the first whose condition holds is taken. One of them must have no condition (the catch-all).</p>
            <div class="mt-2 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead><tr class="text-left text-xs uppercase tracking-wide text-gray-500 border-b bg-gray-50">
                        <th class="py-2 px-2">From</th><th class="py-2 px-2">Action</th><th class="py-2 px-2">To</th><th class="py-2 px-2">Condition</th><th class="py-2 px-2">Rules</th><th class="py-2 px-2">Priority</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($transitions as $transition)
                            <tr class="border-b border-gray-100 align-top" data-transition-row="{{ $transition->id }}">
                                <td class="py-2 px-2">{{ $transition->from?->name }}</td>
                                <td class="py-2 px-2"><b>{{ $transition->label }}</b><div class="text-xs text-gray-500">{{ $transition->action }}</div>
                                    @if ($editable)
                                        <details class="mt-1">
                                            <summary class="cursor-pointer text-xs font-semibold text-blue-800">Edit</summary>
                                            <div class="mt-2 w-[min(90vw,52rem)] rounded-md border border-gray-200 bg-gray-50 p-3">
                                                @include('settings.workflows._transition-form', ['transition' => $transition, 'action' => route('settings.workflows.transitions.update', [$version, $transition]), 'method' => 'PUT'])
                                                <form method="POST" action="{{ route('settings.workflows.transitions.destroy', [$version, $transition]) }}" class="mt-2" x-data @submit="if (! confirm('Delete this route?')) $event.preventDefault()">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="text-xs font-semibold text-red-700">Delete this route</button>
                                                </form>
                                            </div>
                                        </details>
                                    @endif
                                </td>
                                <td class="py-2 px-2">{{ $transition->to?->name }}</td>
                                <td class="py-2 px-2">{{ $describe($transition->condition) ?: 'Always (catch-all)' }}</td>
                                <td class="py-2 px-2 text-xs">
                                    @if ($transition->requires_reason)<div>Reason required</div>@endif
                                    @if ($transition->requires_observations !== 'none')<div>{{ $observationRules[$transition->requires_observations] ?? $transition->requires_observations }}</div>@endif
                                    @if ($transition->requires_fields)<div>Needs: {{ implode(', ', $transition->requires_fields) }}</div>@endif
                                    @if ($transition->exclude_actors)<div>Not by whoever did: {{ implode(', ', $transition->exclude_actors) }}</div>@endif
                                </td>
                                <td class="py-2 px-2">{{ $transition->priority }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($editable)
                <details class="mt-3 rounded-md border border-blue-200 bg-blue-50/40 p-3" data-transition-form>
                    <summary class="cursor-pointer text-sm font-bold text-blue-900">Add a route</summary>
                    <div class="mt-2">@include('settings.workflows._transition-form', ['transition' => null, 'action' => route('settings.workflows.transitions.store', $version), 'method' => 'POST'])</div>
                </details>
            @endif
        </section>

        @if ($editable)
            {{-- Publish --}}
            <section class="ak-card p-4" data-publish-form>
                <h2 class="text-base font-bold">Publish this draft</h2>
                <p class="text-sm text-gray-600">The published version retires and every running case moves to this one, stage by stage. A case's holder keeps it only if they may still act in its stage.</p>
                <form method="POST" action="{{ route('settings.workflows.publish', $version) }}" class="mt-3 space-y-3">
                    @csrf
                    @foreach ($removedInUse as $key => $count)
                        <label class="block text-sm"><span class="wf-label">Cases at "{{ $key }}" ({{ $count }} running): this draft has no such stage. Move them to</span>
                            <select name="stage_map[{{ $key }}]" required class="wf-input max-w-md">
                                <option value="">Choose…</option>
                                @foreach ($stages->reject->isTerminal() as $stage)<option value="{{ $stage->key }}" @selected(old('stage_map.'.$key) === $stage->key)>{{ $stage->name }}</option>@endforeach
                            </select></label>
                    @endforeach
                    <label class="block text-sm"><span class="wf-label">Change note <span class="text-red-600">*</span></span>
                        <textarea name="note" rows="3" maxlength="2000" class="wf-input" placeholder="What changed and why (for the record)">{{ old('note') }}</textarea></label>
                    <button type="submit" class="ak-btn ak-btn-primary" @disabled(! empty($check['errors']))>Publish version {{ $version->number }}</button>
                    @if (! empty($check['errors']))<p class="text-xs text-red-700">Fix the problems listed under Checks first.</p>@endif
                </form>
            </section>
        @endif
    </div>

    @once
        <script>
            function wfCondition(initial, fields, operators) {
                return {
                    fields, operators, mode: 'all', rows: [], raw: null,
                    init() {
                        if (! initial || typeof initial !== 'object' || Array.isArray(initial)) { return; }
                        const group = initial.all ? 'all' : (initial.any ? 'any' : null);
                        const list = group ? initial[group] : [initial];
                        if (Array.isArray(list) && list.every(c => c && typeof c === 'object' && c.field !== undefined)) {
                            this.mode = group || 'all';
                            this.rows = list.map(c => ({ field: c.field, op: c.op, value: Array.isArray(c.value) ? c.value.join(', ') : (c.value === true ? 'true' : (c.value === false ? 'false' : (c.value ?? ''))) }));
                        } else {
                            this.raw = JSON.stringify(initial);
                        }
                    },
                    add() { this.rows.push({ field: Object.keys(this.fields)[0] || '', op: '=', value: '' }); },
                    remove(index) { this.rows.splice(index, 1); },
                    typeOf(row) { return this.fields[row.field]?.type || 'text'; },
                    optionsOf(row) { return this.fields[row.field]?.options || null; },
                    cast(row) {
                        const type = this.typeOf(row);
                        const one = v => (type === 'number' && v !== '' && ! isNaN(v)) ? Number(v) : (type === 'boolean' ? (v === 'true' || v === true) : v);
                        if (['is_set', 'is_not_set'].includes(row.op)) { return undefined; }
                        if (['in', 'not_in'].includes(row.op)) { return String(row.value).split(',').map(v => v.trim()).filter(Boolean).map(one); }
                        return one(row.value);
                    },
                    json() {
                        if (this.raw !== null) { return this.raw; }
                        const rows = this.rows.filter(r => r.field);
                        if (! rows.length) { return ''; }
                        return JSON.stringify({ [this.mode]: rows.map(r => { const clause = { field: r.field, op: r.op }; const value = this.cast(r); if (value !== undefined) { clause.value = value; } return clause; }) });
                    },
                };
            }
        </script>
    @endonce
</x-app-layout>
