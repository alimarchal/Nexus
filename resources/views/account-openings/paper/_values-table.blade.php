{{--
    The saved old paper form on the request page and in the print: each section is a table of label/value pairs, two pairs
    to a row. A one-choice question shows only the chosen answer; the section 19 document checklist keeps every item with
    its tick, as on paper. Needs $values; $printing adds the Terms & Conditions text. Styled by partials/sheet-styles
    inside an .aof-sheet wrapper.
--}}
@php
    $empty = fn (mixed $value): bool => $value === null || $value === '' || $value === [];

    // The labels of the chosen options, with the "Other (specify)" text after the Other option.
    $chosen = function (array $field, mixed $value) use ($values): array {
        $other = $values[$field['name'].'_other'] ?? null;
        $labels = [];

        foreach (array_map('strval', (array) $value) as $key) {
            $label = $field['options'][$key] ?? $key;
            $isOther = in_array($key, array_map('strval', (array) ($field['other'] ?? [])), true);
            $labels[] = $isOther && filled($other) ? preg_replace('/\s*\(specify\)$/i', '', $label).': '.$other : $label;
        }

        return $labels;
    };

    $text = function (array $field, mixed $value) use ($empty, $chosen): string {
        if ($field['type'] === 'checkbox') {
            return $value ? '☑ Yes' : '☐ No';
        }

        if ($empty($value)) {
            return '—';
        }

        return match ($field['type']) {
            'radio', 'select', 'checks' => implode(', ', $chosen($field, $value)),
            'secret' => str_repeat('•', min(mb_strlen((string) $value), 12)),
            'number' => ($field['integer'] ?? false) ? (string) $value : number_format((float) $value, 2),
            'date' => \Illuminate\Support\Carbon::parse($value)->format('d-m-Y'),
            default => (string) $value,
        };
    };

    // A box that needs the whole width of the row: long text, a list of rows, the document checklist and the terms.
    $isWide = fn (array $field): bool => in_array($field['type'], ['textarea', 'repeater', 'terms'], true)
        || ($field['type'] === 'checks' && ! \App\Support\PaperForm\PaperFormLayout::isDropdown($field) && ! \App\Support\PaperForm\PaperFormLayout::isMultiDropdown($field));
@endphp

@foreach (\App\Support\PaperForm\PaperFormSchema::visibleSections($values) as $section)
    @php
        // Rows of the section: a caption, a full-width box, or up to two label/value pairs side by side.
        $rows = [];
        $pairs = [];
        $flush = function () use (&$rows, &$pairs): void {
            if ($pairs !== []) {
                $rows[] = ['kind' => 'pairs', 'pairs' => $pairs];
                $pairs = [];
            }
        };

        foreach (\App\Support\PaperForm\PaperFormLayout::groups($section) as $group) {
            if ($group['legend'] !== null) {
                $flush();
                $rows[] = ['kind' => 'legend', 'text' => $group['legend']];
            }

            foreach ($group['items'] as $item) {
                $field = $item['field'];

                if ($isWide($field)) {
                    $flush();
                    $rows[] = ['kind' => $field['type'] === 'checks' ? 'checklist' : $field['type'], 'field' => $field, 'label' => $item['label']];

                    continue;
                }

                $pairs[] = ['field' => $field, 'label' => rtrim($item['label'], ' *')];

                if (count($pairs) === 2) {
                    $flush();
                }
            }

            // Boxes under a caption stay under it; loose boxes pair up with the next loose box, so no half row is wasted.
            if ($group['legend'] !== null) {
                $flush();
            }
        }

        $flush();
    @endphp

    <section class="paper-section" data-section="{{ $section['key'] }}">
        <h2 class="section">{{ $section['number'] }} &middot; {{ $section['title'] }}</h2>
        <table class="kv kv-fixed">
            <colgroup><col class="label"><col><col class="label"><col></colgroup>
            @foreach ($rows as $row)
                @switch($row['kind'])
                    @case('legend')
                        <tr class="legend"><td colspan="4">{{ $row['text'] }}</td></tr>
                        @break

                    @case('pairs')
                        <tr>
                            @foreach ($row['pairs'] as $pair)
                                <th>{{ $pair['label'] }}</th>
                                <td @if (count($row['pairs']) === 1) colspan="3" @endif data-value="{{ $pair['field']['name'] }}">{{ $text($pair['field'], $values[$pair['field']['name']] ?? null) }}</td>
                            @endforeach
                        </tr>
                        @break

                    @case('textarea')
                        <tr>
                            <th>{{ $row['label'] }}</th>
                            <td colspan="3" class="longtext" data-value="{{ $row['field']['name'] }}">{{ $text($row['field'], $values[$row['field']['name']] ?? null) }}</td>
                        </tr>
                        @break

                    @case('checklist')
                        @php $ticked = array_map('strval', (array) ($values[$row['field']['name']] ?? [])); @endphp
                        <tr>
                            <th>{{ $row['label'] }}</th>
                            <td colspan="3" data-value="{{ $row['field']['name'] }}">
                                <ul class="checklist">
                                    @foreach ($row['field']['options'] as $key => $label)
                                        @php $on = in_array((string) $key, $ticked, true); @endphp
                                        <li{!! $on ? ' class="on"' : '' !!}>{{ $on ? '☑' : '☐' }} {{ $label }}</li>
                                    @endforeach
                                </ul>
                            </td>
                        </tr>
                        @break

                    @case('repeater')
                        <tr class="legend"><td colspan="4">{{ $row['label'] }}</td></tr>
                        <tr>
                            <td colspan="4" class="nested">
                                <table class="list">
                                    <thead><tr><th class="sno">S.No.</th>@foreach ($row['field']['columns'] as $column)<th>{{ $column['label'] }}</th>@endforeach</tr></thead>
                                    <tbody>
                                        @forelse ($values[$row['field']['name']] ?? [] as $entry)
                                            <tr>
                                                <td class="sno">{{ $loop->iteration }}</td>
                                                @foreach ($row['field']['columns'] as $column)
                                                    <td>@if (($column['type'] ?? 'text') === 'checkbox'){{ ($entry[$column['name']] ?? false) ? '☑' : '☐' }}@else{{ filled($entry[$column['name']] ?? null) ? $entry[$column['name']] : '—' }}@endif</td>
                                                @endforeach
                                            </tr>
                                        @empty
                                            <tr><td colspan="{{ count($row['field']['columns']) + 1 }}" class="muted">None recorded.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </td>
                        </tr>
                        @break

                    @case('terms')
                        @if ($printing ?? false)
                            <tr><td colspan="4" class="nested">@include('account-openings.paper._terms', ['printing' => true])</td></tr>
                        @endif
                        @break
                @endswitch
            @endforeach
        </table>
    </section>
@endforeach
