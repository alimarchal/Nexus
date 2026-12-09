{{-- One field of the old paper form, drawn from PaperFormSchema. Needs $field; $label (shorter, inside a group) and $number are optional. --}}
@php
    $name = $field['name'];
    $shown = rtrim(rtrim($label ?? $field['label'], '*'));
    $number ??= null;
    $isRequired = (bool) ($field['required'] ?? false);
    $current = $values[$name] ?? null;
    $id = 'paper_'.$name;
    // The error of the field itself, or of one of its ticked boxes or repeater cells (data.x.0, data.x.0.name).
    $error = $errors->first('data.'.$name) ?: $errors->first('data.'.$name.'.*');
    $control = 'mt-1 block w-full rounded-md shadow-sm '.($error ? '!border-red-500 focus:!border-red-500 focus:!ring-red-500' : 'border-gray-300');
    $group = $error ? 'rounded-md p-2 ring-1 ring-red-500' : '';
    $show = $field['show'] ?? [];
    // What the box may hold (CNIC, phone, NTN, name …): browser pattern, keyboard, length and the typing mask.
    $formats = \App\Support\PaperForm\PaperFieldFormats::FORMATS;
    $byAnswer = $field['type'] === 'text' ? \App\Support\PaperForm\PaperFieldFormats::byAnswer($name) : null;
    $format = $field['type'] === 'text' && ! $byAnswer ? \App\Support\PaperForm\PaperFieldFormats::forField($name) : null;
    $spec = $format ? $formats[$format] : null;
    $maxLength = $spec ? min($spec['max'], $field['max'] ?? 150) : ($field['max'] ?? 150);
@endphp

<div @class(['md:col-span-2' => in_array($field['type'], ['textarea', 'repeater', 'heading', 'terms'], true) || str_starts_with($name, 'docs_')]) data-field="{{ $name }}" @if ($error) data-invalid @endif
    @if ($show !== []) x-show="holds(@js($show))" x-cloak @endif>
    @if ($field['type'] === 'heading')
        <h4 class="mt-2 border-b border-gray-200 pb-1 text-sm font-bold text-gray-800">{{ rtrim(rtrim($field['label'], '*')) }}@if (str_ends_with($field['label'], '*')) <span class="font-bold text-red-600">*</span>@endif</h4>
    @elseif ($field['type'] === 'terms')
        @include('account-openings.paper._terms')
    @elseif ($field['type'] === 'checkbox')
        <div class="flex items-center justify-between gap-3">
            <label @class(['inline-flex items-center gap-2 text-sm', $group])>
                @if ($number) <span class="paper-num" aria-hidden="true">{{ $number }}</span> @endif
                <input type="hidden" name="data[{{ $name }}]" value="0">
                <input type="checkbox" name="data[{{ $name }}]" value="1" @checked((bool) $current) x-model="d.{{ $name }}" class="mt-0.5 h-5 w-5 rounded border-gray-300">
                <span>{{ $shown }}@if ($isRequired) <span class="font-bold text-red-600" title="Mandatory">*</span>@endif</span>
            </label>
            @include('account-openings.paper._help_button')
        </div>
    @else
        <div class="flex items-center justify-between gap-3">
            <label for="{{ $id }}" class="flex items-center gap-2 text-sm font-semibold text-gray-800">
                @if ($number) <span class="paper-num" aria-hidden="true">{{ $number }}</span> @endif
                <span>{{ $shown }}@if ($isRequired) <span class="font-bold text-red-600" title="Mandatory">*</span>@endif</span>
            </label>
            @include('account-openings.paper._help_button')
        </div>

        @switch($field['type'])
            @case('text')
                @if ($field['readonly'] ?? false)
                    <input id="{{ $id }}" name="data[{{ $name }}]" type="text" value="{{ $current }}" readonly aria-readonly="true" tabindex="-1"
                        class="mt-1 block w-full cursor-not-allowed rounded-md border-gray-200 bg-gray-100 text-gray-700 shadow-sm" aria-describedby="{{ $id }}_hint">
                    <p id="{{ $id }}_hint" class="mt-1 text-xs text-gray-500">Taken from the branch chosen when the request was started. It cannot be changed here.</p>
                @elseif ($byAnswer)
                    {{-- The identification number follows the identification type: CNIC, passport or registration card. --}}
                    @php($specs = collect($byAnswer['map'])->map(fn ($f) => ['mask' => $f] + \Illuminate\Support\Arr::only($formats[$f], ['pattern', 'inputmode', 'max', 'placeholder']))->all())
                    <input id="{{ $id }}" name="data[{{ $name }}]" type="text" autocomplete="off" value="{{ $current }}" class="{{ $control }} border-gray-300 focus:border-indigo-500 focus:ring-indigo-500"
                        x-model="d.{{ $name }}" x-data="{ specs: @js($specs) }" x-bind:data-mask="(specs[d.{{ $byAnswer['field'] }}] || {}).mask || 'code'"
                        x-bind:pattern="(specs[d.{{ $byAnswer['field'] }}] || {}).pattern || @js($formats['code']['pattern'])" x-bind:inputmode="(specs[d.{{ $byAnswer['field'] }}] || {}).inputmode || 'text'"
                        x-bind:maxlength="(specs[d.{{ $byAnswer['field'] }}] || {}).max || 40" x-bind:placeholder="(specs[d.{{ $byAnswer['field'] }}] || {}).placeholder || ''"
                        aria-describedby="{{ $id }}_hint">
                    <p id="{{ $id }}_hint" class="mt-1 text-xs text-gray-500" x-text="d.{{ $byAnswer['field'] }} === 'cnic' ? 'CNIC: 13 digits, the dashes are added for you.' : (d.{{ $byAnswer['field'] }} === 'passport' ? 'Passport: 6 to 15 letters and digits.' : 'Letters, digits, - and /.')"></p>
                @else
                    <x-input :id="$id" :name="'data['.$name.']'" type="{{ $format === 'phone' ? 'tel' : 'text' }}" autocomplete="off"
                        :maxlength="$maxLength" :value="$current" class="{{ $control }}" x-model="d.{{ $name }}"
                        :pattern="$spec['pattern'] ?? null" :inputmode="$spec['inputmode'] ?? null" :placeholder="$spec['placeholder'] ?? null" :data-mask="$format"
                        :title="$spec ? \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Str::after($spec['message'], 'must be ')) : null" />
                    @if ($format && $format !== 'name')
                        <p class="mt-1 text-xs text-gray-500">{{ \App\Support\PaperForm\PaperFormHelp::HINTS[$format] }}</p>
                    @endif
                @endif
                @break

            @case('email')
            @case('secret')
                <x-input :id="$id" :name="'data['.$name.']'" type="{{ $field['type'] === 'email' ? 'email' : 'text' }}" autocomplete="off"
                    :maxlength="$field['max'] ?? 150" :value="$current" class="{{ $control }}" x-model="d.{{ $name }}" />
                @break

            @case('textarea')
                <textarea id="{{ $id }}" name="data[{{ $name }}]" rows="3" maxlength="{{ $field['max'] ?? 2000 }}" class="{{ $control }}" x-model="d.{{ $name }}">{{ $current }}</textarea>
                @break

            @case('date')
                <input id="{{ $id }}" type="date" name="data[{{ $name }}]" max="{{ \App\Support\PaperForm\PaperFormSchema::latestDate($field) }}" value="{{ $current }}" class="{{ $control }}" x-model="d.{{ $name }}">
                @break

            @case('number')
                <input id="{{ $id }}" type="number" step="0.01" min="0" name="data[{{ $name }}]" value="{{ $current }}" class="{{ $control }}" x-model="d.{{ $name }}">
                @break

            @case('select')
            @case('radio')
                @if (\App\Support\PaperForm\PaperFormLayout::isDropdown($field))
                    {{-- One answer from a long list: a searchable drop-down (Select2). --}}
                    <div class="mt-1">
                        <select id="{{ $id }}" name="data[{{ $name }}]" class="{{ $control }}" x-model="d.{{ $name }}" data-search="always" data-placeholder="Select…" data-paper-dropdown>
                            <option value="">Select…</option>
                            @foreach ($field['options'] as $value => $optionLabel)
                                <option value="{{ $value }}" @selected((string) $current === (string) $value)>{{ $optionLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    @break
                @endif
                {{-- One answer from a short list: radio buttons, every choice in view. --}}
                <div @class(['mt-2 flex flex-wrap gap-2', $group]) role="radiogroup" aria-label="{{ $field['label'] }}">
                    @foreach ($field['options'] as $value => $optionLabel)
                        <label class="inline-flex cursor-pointer items-center gap-2 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm hover:bg-blue-50 has-[:checked]:border-blue-900 has-[:checked]:bg-blue-50 has-[:checked]:font-semibold">
                            <input type="radio" name="data[{{ $name }}]" value="{{ $value }}" @checked((string) $current === (string) $value) x-model="d.{{ $name }}" class="border-gray-300">
                            <span>{{ $optionLabel }}</span>
                        </label>
                    @endforeach
                </div>
                @break

            @case('checks')
                @if (str_starts_with($name, 'docs_'))
                    @include('account-openings.paper._document_checklist')
                    @break
                @endif
                @php($single = isset($field['single']) ? \App\Support\PaperForm\PaperFormSchema::singleChoiceFields($field['single']) : null)
                <div @class(['mt-2 flex flex-wrap gap-2', $group]) @if ($single) data-single-choice="{{ $field['single'] }}" @endif>
                    @foreach ($field['options'] as $value => $optionLabel)
                        <label class="inline-flex cursor-pointer items-center gap-2 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm hover:bg-blue-50 has-[:checked]:border-blue-900 has-[:checked]:bg-blue-50 has-[:checked]:font-semibold">
                            <input type="checkbox" name="data[{{ $name }}][]" value="{{ $value }}" @checked(in_array((string) $value, array_map('strval', (array) $current), true)) x-model="d.{{ $name }}"
                                @if ($single)
                                    {{-- One tick in the whole group: ticking one clears every other tick in it (issues #294, #299). --}}
                                    x-on:change="if ($event.target.checked) { @foreach ($single as $member) d.{{ $member }} = []; @endforeach d.{{ $name }} = [@js((string) $value)]; }"
                                @endif
                                @class(['border-gray-300', 'rounded-full' => $single, 'rounded' => ! $single])>
                            <span>{{ $optionLabel }}</span>
                        </label>
                    @endforeach
                </div>
                @if ($single && $name === $single[0])
                    {{-- Said once, under the first box of the group. --}}
                    <p class="mt-1 text-xs text-gray-500">
                        @if ($field['single'] === 'account_type')
                            Tick one account type only: a Pak Rupee account or a Foreign Currency account.
                        @else
                            Tick one only. Untick it to clear the choice.
                        @endif
                    </p>
                @endif
                @break

            @case('repeater')
                @php($rows = $values[$name] ?? [])
                <div @class(['mt-1 overflow-x-auto', $group])>
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-gray-100 text-left">
                                <th class="px-2 py-1">S.No.</th>
                                @foreach ($field['columns'] as $column)
                                    <th class="px-2 py-1">{{ $column['label'] }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @for ($row = 0; $row < $field['rows']; $row++)
                                <tr class="border-b border-gray-100">
                                    <td class="px-2 py-1">{{ $row + 1 }}</td>
                                    @foreach ($field['columns'] as $column)
                                        <td class="px-2 py-1">
                                            @if (($column['type'] ?? 'text') === 'checkbox')
                                                <input type="hidden" name="data[{{ $name }}][{{ $row }}][{{ $column['name'] }}]" value="0">
                                                <input type="checkbox" name="data[{{ $name }}][{{ $row }}][{{ $column['name'] }}]" value="1" @checked($rows[$row][$column['name']] ?? false)
                                                    aria-label="{{ $column['label'] }} {{ $row + 1 }}" class="rounded border-gray-300">
                                            @else
                                                @php($cellFormat = \App\Support\PaperForm\PaperFieldFormats::forColumn($column['name']))
                                                @php($cellSpec = $cellFormat ? $formats[$cellFormat] : null)
                                                <input type="{{ $cellFormat === 'phone' ? 'tel' : 'text' }}" name="data[{{ $name }}][{{ $row }}][{{ $column['name'] }}]" maxlength="{{ $cellSpec ? min($cellSpec['max'], $column['max'] ?? 150) : ($column['max'] ?? 150) }}"
                                                    @if ($cellSpec) pattern="{{ $cellSpec['pattern'] }}" inputmode="{{ $cellSpec['inputmode'] }}" data-mask="{{ $cellFormat }}" @endif
                                                    value="{{ $rows[$row][$column['name']] ?? '' }}" aria-label="{{ $column['label'] }} {{ $row + 1 }}"
                                                    class="block w-full rounded-md border-gray-300 text-sm shadow-sm">
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endfor
                        </tbody>
                    </table>
                </div>
                @break
        @endswitch

        @if (isset($field['other']))
            <div class="mt-2" x-show="picked('{{ $name }}', @js((array) $field['other']))" x-cloak>
                <x-input :name="'data['.$name.'_other]'" type="text" maxlength="150" :value="$values[$name.'_other'] ?? ''" placeholder="Other (specify)" aria-label="Other (specify)"
                    class="{{ $control }}" x-model="d.{{ $name }}_other" />
                <x-input-error :for="'data.'.$name.'_other'" class="mt-1" />
            </div>
        @endif

        @if (! empty($field['help']))
            <p class="mt-1 text-xs text-gray-500">{{ $field['help'] }}</p>
        @endif
    @endif

    @if ($error && ! in_array($field['type'], ['heading', 'terms'], true))
        <p class="mt-1 text-sm text-red-600" role="alert">{{ $error }}</p>
    @endif
</div>
