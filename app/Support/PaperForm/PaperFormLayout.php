<?php

declare(strict_types=1);

namespace App\Support\PaperForm;

/**
 * How a section of the old paper form is laid out on screen, without changing the order of the paper form: the
 * boxes that follow a caption such as "Applicant 1" or "Mailing Address" are framed together under it, their label
 * loses the repeated "Applicant 1:" prefix, and every box that takes an answer gets its number in the section.
 */
final class PaperFormLayout
{
    /**
     * The section's fields in their order, grouped. A group with a legend starts at a caption (heading) and takes
     * the boxes after it whose label starts with "{legend}:" or ends with "({legend})"; every other box is a group
     * of its own with no legend.
     *
     * @param  array<string, mixed>  $section
     * @return list<array{legend: string|null, required: bool, show: array<string, mixed>, items: list<array{field: array<string, mixed>, label: string, number: int|null}>}>
     */
    public static function groups(array $section): array
    {
        $groups = [];
        $open = null;
        $number = 0;

        foreach ($section['fields'] as $field) {
            if ($field['type'] === 'heading') {
                if ($open !== null) {
                    $groups[] = $open;
                }

                $legend = rtrim(rtrim($field['label'], '*'));
                $open = ['legend' => $legend, 'required' => str_ends_with($field['label'], '*'), 'show' => $field['show'] ?? [], 'items' => []];

                continue;
            }

            $carriesValue = $field['type'] !== 'terms';
            $item = ['field' => $field, 'label' => $field['label'], 'number' => $carriesValue ? ++$number : null];

            if ($open !== null && ($short = self::shortLabel($field['label'], $open['legend'])) !== null) {
                $item['label'] = $short;
                $open['items'][] = $item;

                continue;
            }

            if ($open !== null) {
                $groups[] = $open;
                $open = null;
            }

            $groups[] = ['legend' => null, 'required' => false, 'show' => [], 'items' => [$item]];
        }

        if ($open !== null) {
            $groups[] = $open;
        }

        // A caption with no box under it is still shown, as on the paper form.
        return $groups;
    }

    /**
     * Section key => the mandatory boxes of the section with their own condition, for the progress shown beside
     * each section in the list. An "Other (specify)" box is mandatory while Other is chosen.
     *
     * @return array<string, list<array{name: string, show: array<string, mixed>}>>
     */
    public static function requiredBySection(): array
    {
        $required = [];

        foreach (PaperFormSchema::sections() as $section) {
            foreach ($section['fields'] as $field) {
                if (($field['required'] ?? false) && ! in_array($field['type'], ['heading', 'terms'], true)) {
                    $required[$section['key']][] = ['name' => $field['name'], 'show' => $field['show'] ?? []];
                }

                // The "Other (specify)" text is mandatory while Other is chosen.
                if (isset($field['other'])) {
                    $required[$section['key']][] = ['name' => $field['name'].'_other', 'show' => [...($field['show'] ?? []), $field['name'] => array_values((array) $field['other'])]];
                }
            }
        }

        return $required;
    }

    /**
     * A one-choice question is a drop-down (issue #306): every radio and select question, and a tick-box list that takes
     * one tick only (the account type, the special category), which still saves its answer as a list.
     *
     * @param  array<string, mixed>  $field
     */
    public static function isDropdown(array $field): bool
    {
        return in_array($field['type'], ['select', 'radio'], true) || ($field['type'] === 'checks' && isset($field['single']));
    }

    /**
     * A several-choice question is a multi-select drop-down, except the section 19 document checklist, whose ticks each
     * have an upload beside them (issue #300).
     *
     * @param  array<string, mixed>  $field
     */
    public static function isMultiDropdown(array $field): bool
    {
        return $field['type'] === 'checks' && ! isset($field['single']) && ! str_starts_with($field['name'], 'docs_');
    }

    /**
     * Field name => when it applies (its section's condition and its own) and its empty value, so the screen can clear
     * an answer the moment an earlier answer hides it (for example Applicant 2 after switching from Joint to Single),
     * and the "Other (specify)" text once "Other" is no longer chosen. A field defined twice (once per nature of account)
     * applies when either definition does.
     *
     * @return array<string, array{when: list<list<array<string, mixed>>>, empty: mixed, other: list<string>|null}>
     */
    public static function conditions(): array
    {
        $conditions = [];

        foreach (PaperFormSchema::sections() as $section) {
            foreach ($section['fields'] as $field) {
                // A repeater's rows are not tied to the screen state, and a read-only box is never cleared.
                if (in_array($field['type'], ['heading', 'terms', 'repeater'], true) || ($field['readonly'] ?? false)) {
                    continue;
                }

                $name = $field['name'];
                $conditions[$name] ??= [
                    'when' => [],
                    'empty' => match ($field['type']) {
                        'checks' => [],
                        'checkbox' => false,
                        default => '',
                    },
                    'other' => isset($field['other']) ? array_values((array) $field['other']) : null,
                ];
                $conditions[$name]['when'][] = array_values(array_filter([$section['show'] ?? [], $field['show'] ?? []]));
            }
        }

        return $conditions;
    }

    /**
     * "Applicant 1: Name" under "Applicant 1" reads "Name"; "Preferred Language (Applicant 1)" reads "Preferred
     * Language". Null when the label does not belong to the group.
     */
    private static function shortLabel(string $label, string $legend): ?string
    {
        if (str_starts_with($label, $legend.': ')) {
            return substr($label, strlen($legend) + 2);
        }

        if (str_ends_with($label, ' ('.$legend.')')) {
            return substr($label, 0, -strlen(' ('.$legend.')'));
        }

        return null;
    }
}
