{{-- One route of a draft workflow version: add ($transition null) or edit. The condition is built from rows. --}}
@php
    $formId = 'route-'.($transition?->id ?? 'new');
    $mine = old('_form') === $formId;
    $value = fn (string $field, mixed $default = null) => $mine ? old($field, $default) : ($transition?->{$field} ?? $default);
    $listValue = fn (string $field) => $mine ? old($field) : implode(', ', (array) ($transition?->{$field} ?? []));
    $condition = $mine ? json_decode((string) old('condition'), true) : $transition?->condition;
@endphp
<form method="POST" action="{{ $action }}" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
    @csrf
    @if ($method !== 'POST') @method($method) @endif
    <input type="hidden" name="_form" value="{{ $formId }}">
    <label class="sm:col-span-2"><span class="wf-label">From stage <span class="text-red-600">*</span></span>
        <select name="from_stage_id" required class="wf-input">@foreach ($stageOptions as $id => $label)<option value="{{ $id }}" @selected((int) $value('from_stage_id') === (int) $id)>{{ $label }}</option>@endforeach</select></label>
    <label class="sm:col-span-2"><span class="wf-label">To stage <span class="text-red-600">*</span></span>
        <select name="to_stage_id" required class="wf-input">@foreach ($stageOptions as $id => $label)<option value="{{ $id }}" @selected((int) $value('to_stage_id') === (int) $id)>{{ $label }}</option>@endforeach</select></label>
    <label><span class="wf-label">Action <span class="text-red-600">*</span></span>
        <select name="action" required class="wf-input">@foreach ($actions as $key => $label)<option value="{{ $key }}" @selected($value('action') === $key)>{{ $label }} ({{ $key }})</option>@endforeach</select></label>
    <label><span class="wf-label">Button label <span class="text-red-600">*</span></span>
        <input name="label" required maxlength="120" value="{{ $value('label') }}" class="wf-input"></label>
    <label><span class="wf-label">Priority</span>
        <input type="number" name="priority" min="0" max="1000" required value="{{ $value('priority', 100) }}" class="wf-input"></label>
    <label><span class="wf-label">Button style</span>
        <select name="style" class="wf-input">@foreach ($styles as $key => $label)<option value="{{ $key }}" @selected($value('style', 'primary') === $key)>{{ $label }}</option>@endforeach</select></label>
    <label><span class="wf-label">Observations</span>
        <select name="requires_observations" class="wf-input">@foreach ($observationRules as $key => $label)<option value="{{ $key }}" @selected($value('requires_observations', 'none') === $key)>{{ $label }}</option>@endforeach</select></label>
    <label class="flex items-center gap-2 self-end pb-2 text-sm"><input type="hidden" name="requires_reason" value="0"><input type="checkbox" name="requires_reason" value="1" @checked($value('requires_reason'))> A reason is required</label>
    <label class="sm:col-span-2"><span class="wf-label">Fields that must be filled (comma separated)</span>
        <input name="requires_fields" maxlength="500" value="{{ $listValue('requires_fields') }}" class="wf-input" placeholder="risk_category.code"></label>
    <label class="sm:col-span-2 lg:col-span-4"><span class="wf-label">Not by whoever did (maker-checker; stage_key:action, comma separated)</span>
        <input name="exclude_actors" maxlength="500" value="{{ $listValue('exclude_actors') }}" class="wf-input" placeholder="maker, maker_correction (or stage:action)"></label>

    <fieldset class="sm:col-span-2 lg:col-span-4 rounded-md border border-gray-200 bg-white p-2" x-data="wfCondition(@js($condition), @js($fields), @js($operators))" x-init="init()" data-condition-builder>
        <legend class="px-1 text-xs font-bold text-gray-700">Condition (empty = always)</legend>
        <input type="hidden" name="condition" :value="json()">
        <template x-if="raw !== null">
            <div><p class="text-xs text-amber-800">This condition has nested groups; edit it as JSON.</p><textarea x-model="raw" rows="3" class="wf-input font-mono"></textarea></div>
        </template>
        <template x-if="raw === null">
            <div class="space-y-2">
                <div class="flex flex-wrap items-center gap-2 text-sm" x-show="rows.length > 1">
                    <span>Take this route when</span>
                    <select x-model="mode" class="wf-input w-auto"><option value="all">all rows hold</option><option value="any">any row holds</option></select>
                </div>
                <template x-for="(row, index) in rows" :key="index">
                    <div class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_minmax(0,10rem)_minmax(0,1fr)_auto] items-center">
                        <select x-model="row.field" class="wf-input" aria-label="Field"><template x-for="(field, key) in fields" :key="key"><option :value="key" x-text="field.label + ' (' + key + ')'" :selected="key === row.field"></option></template></select>
                        <select x-model="row.op" class="wf-input" aria-label="Operator"><template x-for="(label, op) in operators" :key="op"><option :value="op" x-text="label" :selected="op === row.op"></option></template></select>
                        <div x-show="! ['is_set', 'is_not_set'].includes(row.op)">
                            <template x-if="optionsOf(row) && ! ['in', 'not_in'].includes(row.op)">
                                <select x-model="row.value" class="wf-input" aria-label="Value"><option value="">Choose…</option><template x-for="(label, key) in optionsOf(row)" :key="key"><option :value="key" x-text="label" :selected="String(key) === String(row.value)"></option></template></select>
                            </template>
                            <template x-if="typeOf(row) === 'boolean' && ! optionsOf(row)">
                                <select x-model="row.value" class="wf-input" aria-label="Value"><option value="true">Yes</option><option value="false">No</option></select>
                            </template>
                            <template x-if="(! optionsOf(row) || ['in', 'not_in'].includes(row.op)) && typeOf(row) !== 'boolean'">
                                <input x-model="row.value" class="wf-input" aria-label="Value" :placeholder="['in', 'not_in'].includes(row.op) ? 'comma separated, e.g. HIGH, PEP' : 'value'">
                            </template>
                        </div>
                        <button type="button" class="text-xs font-semibold text-red-700" @click="remove(index)">Remove</button>
                    </div>
                </template>
                <button type="button" class="ak-btn ak-btn-sm ak-btn-outline" @click="add()">+ Add a condition row</button>
            </div>
        </template>
    </fieldset>

    <div class="sm:col-span-2 lg:col-span-4"><button type="submit" class="ak-btn ak-btn-sm ak-btn-primary">{{ $transition ? 'Save route' : 'Add route' }}</button></div>
</form>
