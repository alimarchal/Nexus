<?php

declare(strict_types=1);

namespace App\Support;

use App\Http\Controllers\AccountOpeningController;
use App\Models\AccountOpeningRequest;
use App\Support\PaperForm\PaperFormSchema;

/**
 * Where the inputter edits a form that came back to them (issue #298): the whole form from its first step, or the
 * step that an observation was raised on. The old form opens at a section of its one page, the new form at a step of
 * the wizard; both come back to the request page once saved, where the observations are still shown.
 */
final class AccountOpeningEditTarget
{
    /**
     * The sections of the new form's request page (by the slug of their heading, as the observation pins key them)
     * and the wizard step each one is edited in.
     */
    private const NEW_FORM_SECTIONS = [
        'customer_information_cif' => 'cif',
        'account' => 'account',
        'customer_due_diligence' => 'cdd',
        'documentation' => 'cdd',
    ];

    /**
     * The form from its first step.
     *
     * @return array{url: string, label: string}
     */
    public static function form(AccountOpeningRequest $request): array
    {
        return self::to($request, null);
    }

    /**
     * The step an observation (or review comment) was raised on, or the first step when it is about the whole form.
     *
     * @return array{url: string, label: string}
     */
    public static function forField(AccountOpeningRequest $request, ?string $fieldKey): array
    {
        return self::to($request, $request->isOldEdition() ? self::paperSection($fieldKey) : self::newFormStep($fieldKey));
    }

    /**
     * @return array{url: string, label: string}
     */
    private static function to(AccountOpeningRequest $request, ?string $place): array
    {
        if ($request->isOldEdition()) {
            $section = collect(PaperFormSchema::sections())->firstWhere('key', $place ?? 'header');

            return [
                'url' => route('account-openings.paper.edit', $request).'#'.$section['key'],
                'label' => $section['number'].'. '.$section['title'],
            ];
        }

        $step = $place ?? array_key_first(AccountOpeningController::STEPS);

        return [
            'url' => route('account-openings.steps.edit', [$request, $step, 'return' => 'form']),
            'label' => AccountOpeningController::STEPS[$step],
        ];
    }

    /**
     * The old form's section of a field: the key names the field itself ("a1_name") or starts with its section
     * ("nature.nature_of_account").
     */
    private static function paperSection(?string $fieldKey): ?string
    {
        if ($fieldKey === null || $fieldKey === '') {
            return null;
        }

        $prefix = strstr($fieldKey, '.', true) ?: $fieldKey;

        foreach (PaperFormSchema::sections() as $section) {
            if ($section['key'] === $prefix) {
                return $section['key'];
            }

            foreach ($section['fields'] as $field) {
                if ($field['name'] === $fieldKey) {
                    return $section['key'];
                }
            }
        }

        return null;
    }

    private static function newFormStep(?string $fieldKey): ?string
    {
        $prefix = strstr((string) $fieldKey, '.', true) ?: (string) $fieldKey;

        return self::NEW_FORM_SECTIONS[$prefix] ?? (array_key_exists($prefix, AccountOpeningController::STEPS) ? $prefix : null);
    }
}
