<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AccountHolder;
use App\Models\AccountOpeningRequest;
use App\Models\Customer;
use App\Models\DocumentRequirement;
use Illuminate\Support\Collection;

/**
 * What a new (digital) form still needs before it can go to the branch checker (issue #332): the fields marked with a
 * red *, the accepted Terms, each signatory's images and the mandatory documents of the customer category.
 *
 * "Save & Exit" keeps an unfinished draft, so a step having been saved does not mean it is complete.
 */
final class AccountOpeningCompleteness
{
    /** A checklist condition the form can answer itself, e.g. "profession IN (HOUSEWIFE, UNEMPLOYED)". */
    private const CONDITION = '/^(profession|income_source)\s*(?:=|IN)\s*\(?([A-Z0-9_,\s]+)\)?$/';

    /** The FATCA questions on step 3; a "Yes" to any of them needs a signed W-9 or W-8 BEN. */
    public const US_QUESTIONS = ['q1_is_us_person', 'q2_country_of_birth_us', 'q3_has_us_address_or_phone', 'q4_has_us_mandate_or_links'];

    public const US_FORM_MESSAGE = 'A "Yes" to any U.S. question needs a signed Form W-9 or Form W-8 BEN. Tick the one the customer signed.';

    /**
     * The missing items, by step. A step that was never saved is not described here: the step list already shows it.
     *
     * @return array<string, array<string, string>> step => field => what is missing
     */
    public static function missing(AccountOpeningRequest $request): array
    {
        return array_filter([
            'cif' => self::missingCustomerFields($request->customer),
            'compliance' => self::missingTaxDetails($request->customer),
            'account' => $request->account !== null && ! $request->terms_and_conditions_accepted
                ? ['terms_and_conditions_accepted' => 'Terms & Conditions not accepted']
                : [],
            'holders' => self::missingSignatures($request),
            'cdd' => self::missingDocuments($request),
        ]);
    }

    /**
     * The missing items as one sentence per step, e.g. "Customer Information: Profession, Nationality".
     *
     * @param  array<string, array<string, string>>  $missing
     * @param  array<string, string>  $steps  step => label
     */
    public static function describe(array $missing, array $steps): string
    {
        return collect($missing)
            ->map(fn (array $items, string $step): string => ($steps[$step] ?? $step).': '.implode(', ', $items))
            ->implode('. ').'.';
    }

    /**
     * Whether this document must be on the form: always, or because the condition on the checklist is true. A condition
     * written for people ("Unregistered partnership ...") cannot be checked here, so such a document may be waived.
     */
    public static function requiresDocument(DocumentRequirement $requirement, AccountOpeningRequest $request): bool
    {
        if (preg_match(self::CONDITION, trim((string) $requirement->applies_when), $matches) !== 1) {
            return $requirement->is_mandatory;
        }

        $codes = array_map(trim(...), explode(',', $matches[2]));
        $answers = $matches[1] === 'profession'
            ? [$request->customer?->individual?->profession?->code]
            : ($request->account?->dueDiligences->flatMap->incomeSources->pluck('code')->all() ?? []);

        return array_intersect($codes, array_filter($answers)) !== [];
    }

    /** Whether a mandatory document may be marked Waived instead of attached: only when its condition is for people to judge. */
    public static function mayWaive(DocumentRequirement $requirement): bool
    {
        return filled($requirement->applies_when) && preg_match(self::CONDITION, trim($requirement->applies_when)) !== 1;
    }

    /** @return array<string, string> */
    private static function missingCustomerFields(?Customer $customer): array
    {
        $missing = [];

        if ($customer?->needsIndividualProfile() && ($individual = $customer->individual) !== null) {
            $missing += collect([
                'full_name' => 'Name (as per CNIC)',
                'parentage_relationship_id' => 'S/o, D/o, W/o',
                'mother_maiden_name' => "Mother's Maiden Name",
                'gender_id' => 'Gender',
                'marital_status_id' => 'Marital Status',
                'date_of_birth' => 'Date of Birth',
                'residence_country_id' => 'Country of Residence',
                'profession_id' => 'Profession',
            ])->filter(fn (string $label, string $field): bool => blank($individual->{$field}))->all();

            if ($customer->nationalities->isEmpty()) {
                $missing['nationalities.0'] = 'Nationality (1)';
            }

            if ($individual->is_minor && blank($individual->guardian_name)) {
                $missing['guardian_name'] = 'Name of Guardian';
            }
        }

        if ($customer?->needsOrganizationProfile() && ($organization = $customer->organization) !== null) {
            $missing += collect(['business_name' => 'Company / Business Name', 'business_nature_id' => 'Nature of Business'])
                ->filter(fn (string $label, string $field): bool => blank($organization->{$field}))
                ->all();
        }

        return $missing;
    }

    /** Why the FATCA birth answer and the country of birth on step 1 disagree, or null when they agree. */
    public static function birthCountryMismatch(Customer $customer, bool $saysBornInUs): ?string
    {
        $country = $customer->individual?->birthCountry;

        if ($country === null || ($country->iso2 === 'US') === $saysBornInUs) {
            return null;
        }

        return "Step 1 says the country of birth is {$country->name}, but the U.S. country of birth question is answered ".($saysBornInUs ? 'Yes' : 'No').'. Correct one of them.';
    }

    /** @return array<string, string> */
    private static function missingTaxDetails(?Customer $customer): array
    {
        $fatca = $customer?->fatcaDetail;

        if ($fatca === null) {
            return [];
        }

        $missing = [];

        if ($customer->needsIndividualProfile()) {
            $isUsPerson = collect(self::US_QUESTIONS)->contains(fn (string $question): bool => (bool) $fatca->{$question});

            if ($isUsPerson && ! $fatca->form_w9_signed && ! $fatca->form_w8_ben_signed) {
                $missing['form_w9_signed'] = 'Signed Form W-9 or W-8 BEN (a U.S. question is answered Yes)';
            }

            if (($mismatch = self::birthCountryMismatch($customer, (bool) $fatca->q2_country_of_birth_us)) !== null) {
                $missing['q2_country_of_birth_us'] = rtrim($mismatch, '.');
            }
        }

        if ($fatca->is_tax_resident_other_country) {
            if ($customer->taxResidencies->isEmpty()) {
                $missing['tax_residencies'] = 'Country of tax residence';
            }

            foreach ($customer->taxResidencies as $residency) {
                if (blank($residency->tin) && blank($residency->no_tin_reason)) {
                    $missing["tax_residencies.{$residency->id}"] = 'TIN, or the reason there is none, for '.($residency->country?->name ?? 'a country of tax residence');
                }
            }
        }

        return $missing;
    }

    /** @return array<string, string> */
    private static function missingSignatures(AccountOpeningRequest $request): array
    {
        $holders = $request->account?->holders ?? collect();

        if ($holders->isEmpty()) {
            return [];
        }

        $signatories = $holders->where('is_signatory', true);

        if ($signatories->isEmpty()) {
            return ['holders' => 'No applicant is marked as a signatory'];
        }

        return $signatories->flatMap(function (AccountHolder $holder): array {
            $specimen = $holder->specimenSignatures->where('is_active', true)->sortByDesc('effective_from')->first();
            $name = $holder->customer?->displayName() ?: 'applicant '.$holder->applicant_number;

            return array_filter([
                "holders.{$holder->id}.signature_image" => blank($specimen?->signature_image_path) ? "Specimen signature of {$name}" : null,
                "holders.{$holder->id}.thumb_image" => blank($specimen?->thumb_left_image_path) ? "Thumb impression of {$name}" : null,
            ]);
        })->all();
    }

    /** @return array<string, string> */
    private static function missingDocuments(AccountOpeningRequest $request): array
    {
        if ($request->account === null || $request->account->dueDiligences->isEmpty()) {
            return [];
        }

        $onFile = $request->documents->keyBy('document_type_id');

        return self::requirements($request)
            ->filter(fn (DocumentRequirement $requirement): bool => self::requiresDocument($requirement, $request))
            ->reject(function (DocumentRequirement $requirement) use ($onFile): bool {
                $document = $onFile->get($requirement->document_type_id);

                return filled($document?->file_path) || ($document?->status === 'waived' && self::mayWaive($requirement));
            })
            ->mapWithKeys(fn (DocumentRequirement $requirement): array => [
                "documents.{$requirement->document_type_id}.file" => $requirement->documentType->name
                    .(self::mayWaive($requirement) ? ' (attach it, or mark it Waived if it does not apply)' : ''),
            ])
            ->all();
    }

    /** @return Collection<int, DocumentRequirement> */
    private static function requirements(AccountOpeningRequest $request): Collection
    {
        return DocumentRequirement::with('documentType')
            ->where('customer_category_id', $request->customer?->customer_category_id)
            ->orderBy('sort_order')
            ->get();
    }
}
