{{-- One stage of a draft workflow version: add ($stage null) or edit. --}}
@php
    $formId = 'stage-'.($stage?->id ?? 'new');
    $mine = old('_form') === $formId;
    $value = fn (string $field, mixed $default = null) => $mine ? old($field, $default) : ($stage?->{$field} ?? $default);
    $scopeChoices = ['own_branch' => 'The branch of the case', 'region_desk' => 'The desk queue of the branch\'s region', 'all' => 'Anyone with the permission', 'system' => 'System (no person)'];
    $currentScope = (string) $value('scope', 'all');
@endphp
<form method="POST" action="{{ $action }}" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4" x-data="{ kind: @js((string) $value('kind', 'work')) }">
    @csrf
    @if ($method !== 'POST') @method($method) @endif
    <input type="hidden" name="_form" value="{{ $formId }}">
    <label><span class="wf-label">Key <span class="text-red-600">*</span></span>
        <input name="key" required maxlength="60" pattern="[a-z][a-z0-9_]{1,59}" value="{{ $value('key') }}" class="wf-input" placeholder="audit_review"></label>
    <label><span class="wf-label">Name <span class="text-red-600">*</span></span>
        <input name="name" required maxlength="120" value="{{ $value('name') }}" class="wf-input" placeholder="Internal audit"></label>
    <label><span class="wf-label">Kind</span>
        <select name="kind" x-model="kind" class="wf-input">
            @foreach (\App\Models\WorkflowStage::KINDS as $kind)<option value="{{ $kind }}" @selected($value('kind', 'work') === $kind)>{{ ucfirst($kind) }}</option>@endforeach
        </select></label>
    <label><span class="wf-label">Order</span>
        <input type="number" name="sort" min="0" max="1000" required value="{{ $value('sort', ($stages->max('sort') ?? 0) + 1) }}" class="wf-input"></label>
    <label x-show="kind === 'start' || kind === 'work'" class="sm:col-span-2"><span class="wf-label">Permission a user needs to act here</span>
        <select name="actor_permission" class="wf-input">
            <option value="">—</option>
            @foreach ($permissions as $permission)<option value="{{ $permission }}" @selected($value('actor_permission') === $permission)>{{ $permission }}</option>@endforeach
        </select></label>
    <label class="sm:col-span-2"><span class="wf-label">Scope: who among them</span>
        <input name="scope" required maxlength="60" list="wf-scopes-{{ $formId }}" value="{{ $currentScope }}" class="wf-input">
        <datalist id="wf-scopes-{{ $formId }}">@foreach ($scopeChoices as $scope => $hint)<option value="{{ $scope }}">{{ $hint }}</option>@endforeach<option value="queue:desk:compliance">The Compliance desk queue</option></datalist>
        <span class="text-[11px] text-gray-500">own_branch, region_desk, all, system, or queue:&lt;name&gt; (e.g. queue:desk:compliance)</span></label>
    <label><span class="wf-label">Queue</span>
        <select name="queue_mode" class="wf-input">
            @foreach (['creator' => 'Creator only', 'shared' => 'Shared (anyone eligible acts)', 'shared_pick' => 'Shared, pick first'] as $mode => $label)<option value="{{ $mode }}" @selected($value('queue_mode', 'shared') === $mode)>{{ $label }}</option>@endforeach
        </select></label>
    <label x-show="kind === 'terminal'"><span class="wf-label">End outcome</span>
        <select name="terminal_outcome" class="wf-input">
            <option value="">—</option>
            @foreach (\App\Models\WorkflowStage::OUTCOMES as $outcome)<option value="{{ $outcome }}" @selected($value('terminal_outcome') === $outcome)>{{ ucfirst($outcome) }}</option>@endforeach
        </select></label>
    <label class="flex items-center gap-2 self-end pb-2 text-sm"><input type="hidden" name="form_editable" value="0"><input type="checkbox" name="form_editable" value="1" @checked($value('form_editable'))> The form can be edited here</label>
    <label class="sm:col-span-2 lg:col-span-4"><span class="wf-label">Description</span>
        <input name="description" maxlength="500" value="{{ $value('description') }}" class="wf-input"></label>
    <div class="sm:col-span-2 lg:col-span-4"><button type="submit" class="ak-btn ak-btn-sm ak-btn-primary">{{ $stage ? 'Save stage' : 'Add stage' }}</button></div>
</form>
