<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Exceptions\AccountOpeningWorkflowException;
use App\Models\AccountOpeningRequest;
use App\Models\AccountPurpose;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\DocumentRequirement;
use App\Models\IdentificationDocumentType;
use App\Models\IncomeSource;
use App\Models\SpecialCategory;
use App\Services\AccountOpeningWorkflow;
use App\Support\AccountOpeningCompleteness;
use App\Support\AccountOpeningFiles;
use App\Support\BankTime;
use App\Support\MobileNumber;
use App\Support\PaperForm\PaperFieldFormats;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validation for one wizard step of the Account Opening Form.
 *
 * The step is taken from the route, so a single request class keeps all six
 * rule sets together and they stay readable next to each other.
 */
class UpdateAccountOpeningStepRequest extends FormRequest
{
    /** The image fields of each applicant row on the Applicants & Signatures step. */
    private const HOLDER_IMAGES = ['signature_image', 'thumb_image', 'stamp_image'];

    /** The most an amount box takes (#340): inside the decimal(18,2) columns, and small enough to be kept exactly as typed. */
    public const MAX_AMOUNT = '999999999999.99';

    /** The most a "how many a month" or "how many employees" box takes. */
    public const MAX_COUNT = 9999999;

    public function authorize(): bool
    {
        return $this->user()?->can('make account openings') ?? false;
    }

    /**
     * Validation runs before the controller, so a locked or submitted request is turned away
     * here with the maker-checker message instead of a validation redirect or a bare 403.
     */
    protected function prepareForValidation(): void
    {
        $request = $this->route('accountOpeningRequest');

        if ($request instanceof AccountOpeningRequest && ! $request->isEditable()) {
            try {
                app(AccountOpeningWorkflow::class)->assertEditable($request);
            } catch (AccountOpeningWorkflowException $exception) {
                throw new HttpResponseException(
                    redirect()->route('account-openings.show', $request)->with('error', $exception->getMessage())
                );
            }
        }

        $this->normalizeIdentityNumbers();
        $this->pinFirstApplicantToTheRequestCustomer();
    }

    /**
     * Applicant (1) is always the request's own customer (#324): the screen shows it read-only, and whatever the
     * browser sends for that row's customer is replaced, so it can be neither swapped nor emptied.
     */
    private function pinFirstApplicantToTheRequestCustomer(): void
    {
        $customerId = $this->route('accountOpeningRequest')?->customer_id;

        if ((string) $this->route('step') !== 'holders' || $customerId === null || ! is_array($this->input('holders'))) {
            return;
        }

        $holders = $this->input('holders');
        $first = is_array($holders[0] ?? null) ? $holders[0] : [];
        $holders[0] = ['customer_id' => (string) $customerId] + $first + ['holder_role' => 'primary'];

        $this->merge(['holders' => $holders]);
    }

    /**
     * Identity numbers of NADRA documents (CNIC, NICOP, POC, B-Form) typed as 13 digits get their dashes,
     * so 8210112345671 is kept as 82101-1234567-1 and matches the same customer either way.
     */
    private function normalizeIdentityNumbers(): void
    {
        $codes = $this->documentCodes();
        $merge = [];

        foreach (['identifications' => 'document_number', 'next_of_kin' => 'identification_number', 'ubos' => 'identification_number'] as $list => $column) {
            $rows = $this->input($list);
            if (! is_array($rows)) {
                continue;
            }
            foreach ($rows as $index => $row) {
                if (is_array($row) && PaperFieldFormats::forDocumentCode($codes[$row['identification_document_type_id'] ?? ''] ?? null) === 'cnic') {
                    $rows[$index][$column] = PaperFieldFormats::dashCnic($row[$column] ?? null);
                }
            }
            $merge[$list] = $rows;
        }

        if ($this->has('witness_cnic')) {
            $merge['witness_cnic'] = PaperFieldFormats::dashCnic($this->input('witness_cnic'));
        }

        $this->merge($merge);
    }

    /** @return array<string, string> document type id => code */
    private function documentCodes(): array
    {
        return once(fn (): array => IdentificationDocumentType::query()->pluck('code', 'id')->all());
    }

    /**
     * What each typed box may hold: names, CNIC, NTN, phone, post code and identity numbers by document type.
     */
    private function validateFormats(Validator $validator): void
    {
        $check = function (string $key, mixed $value, string $format) use ($validator): void {
            if (! is_string($value) || $value === '' || $validator->errors()->has($key)) {
                return;
            }
            $definition = PaperFieldFormats::FORMATS[$format];
            if (! preg_match($definition['regex'], $value)) {
                $validator->errors()->add($key, 'The '.($this->attributes()[$key] ?? str_replace('_', ' ', Str::afterLast($key, '.'))).' '.$definition['message']);
            }
        };
        $codes = $this->documentCodes();
        $rows = fn (string $list): array => is_array($this->input($list)) ? $this->input($list) : [];

        switch ((string) $this->route('step')) {
            case 'cif':
                foreach (['full_name', 'parent_or_spouse_name', 'mother_maiden_name', 'guardian_name', 'witness_name'] as $name) {
                    $check($name, $this->input($name), 'name');
                }
                $check('ntn', $this->input('ntn'), 'ntn');
                $check('business_ntn', $this->input('business_ntn'), 'ntn');
                $check('witness_cnic', $this->input('witness_cnic'), 'cnic');
                break;
            case 'identification':
                foreach ($rows('identifications') as $i => $row) {
                    $check("identifications.{$i}.document_number", $row['document_number'] ?? null, PaperFieldFormats::forDocumentCode($codes[$row['identification_document_type_id'] ?? ''] ?? null));
                }
                foreach ($rows('addresses') as $type => $row) {
                    $check("addresses.{$type}.postal_code", $row['postal_code'] ?? null, 'postal');
                }
                foreach ($rows('contacts') as $kind => $numbers) {
                    // The mobile has its own, stricter check (MobileNumber): digits only, length per country.
                    if ($kind === 'mobile' || str_contains((string) $kind, 'email') || ! is_array($numbers)) {
                        continue;
                    }
                    foreach ($numbers as $n => $contact) {
                        $check("contacts.{$kind}.{$n}.value", $contact['value'] ?? null, 'local_phone');
                    }
                }
                foreach ($rows('next_of_kin') as $i => $row) {
                    $check("next_of_kin.{$i}.name", $row['name'] ?? null, 'name');
                    $check("next_of_kin.{$i}.identification_number", $row['identification_number'] ?? null, PaperFieldFormats::forDocumentCode($codes[$row['identification_document_type_id'] ?? ''] ?? null));
                    $check("next_of_kin.{$i}.postal_code", $row['postal_code'] ?? null, 'postal');
                }
                break;
            case 'cdd':
                foreach ($rows('ubos') as $i => $row) {
                    $check("ubos.{$i}.identification_number", $row['identification_number'] ?? null, PaperFieldFormats::forDocumentCode($codes[$row['identification_document_type_id'] ?? ''] ?? null));
                }
                break;
            case 'account':
                $check('name_on_card', $this->input('name_on_card'), 'name');
                break;
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return match ((string) $this->route('step')) {
            'cif' => $this->cifRules(),
            'identification' => $this->identificationRules(),
            'compliance' => $this->complianceRules(),
            'account' => $this->accountRules(),
            'holders' => $this->holderRules(),
            'cdd' => $this->dueDiligenceRules(),
            default => [],
        };
    }

    /**
     * Plain-language messages for the fields staff most often miss, so the form
     * never shows a raw rule key such as "contacts.mobile.1.value".
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'contacts.mobile.1.value.required' => 'Please enter at least one contact number to continue.',
            'contacts.mobile.1.country_code.required' => 'Please enter the country code for the mobile number, for example +92.',
            'special_category_other.required' => 'Please specify the special category when Others is chosen.',
            'income_sources.required' => 'Choose the source of income.',
            'income_sources.min' => 'Choose the source of income.',
            'income_sources.max' => 'Choose one source of income only.',
            'initial_deposit.min' => 'The initial deposit cannot be negative.',
            'initial_deposit.decimal' => 'The initial deposit can have at most 2 decimal places.',
            'initial_deposit.numeric' => 'Enter the initial deposit as an amount, for example '.number_format((float) config('account_opening.minimum_initial_deposit'), 2, '.', '').'.',
            ...$this->amountMessages(),
            'terms_and_conditions_accepted.accepted' => 'Please review and accept the Terms and Conditions before continuing.',
            'date_of_birth.before' => 'The date of birth must be a date before today.',
            '*.before_or_equal' => 'The :attribute cannot be a future date.',
            'identifications.*.issue_date.before_or_equal' => 'The issued date cannot be a future date.',
            'identifications.*.identification_document_type_id.required_with' => 'Please select the document type for the identification number you entered.',
            ...$this->signatoryImageMessages(),
            'photograph.uploaded' => 'The photograph could not be uploaded. Please choose a JPG or PNG image under 2 MB.',
            'photograph.mimes' => 'The photograph must be a JPG or PNG image.',
            'photograph.max' => 'The photograph must be under 2 MB.',
            'witness_signature.uploaded' => 'The witness signature could not be uploaded. Please choose a JPG or PNG image under 2 MB.',
            'witness_signature.mimes' => 'The witness signature must be a JPG or PNG image.',
            'witness_signature.max' => 'The witness signature must be under 2 MB.',
        ];
    }

    /** @return array<string, string> */
    private function amountMessages(): array
    {
        return collect(['initial_deposit', 'monthly_income', 'monthly_net_income', 'expected_monthly_credit_amount', 'expected_monthly_debit_amount', 'expected_iftt_amount', 'expected_oftt_amount'])
            ->mapWithKeys(fn (string $field): array => ["{$field}.max" => 'The amount is too large. The most you can enter is '.number_format((float) self::MAX_AMOUNT, 2).'.'])
            ->all();
    }

    /**
     * Readable field names, so a message shown under its field says "The tehsil /
     * district field ..." instead of "The next_of_kin.0.tehsil_district field ...".
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $addressFields = [
            'house_office_no' => 'house / office no.',
            'street_area' => 'street / area',
            'tehsil_district' => 'tehsil / district',
            'nearest_landmark' => 'nearest landmark',
            'city' => 'city',
            'country_id' => 'country',
            'postal_code' => 'postal code',
        ];

        $attributes = [];
        foreach ($addressFields as $field => $label) {
            $attributes["addresses.*.{$field}"] = $label;
            $attributes["next_of_kin.*.{$field}"] = $label;
        }

        return [
            ...$attributes,
            'next_of_kin.*.postal_code' => 'post code',
            'next_of_kin.*.name' => 'next of kin name',
            'next_of_kin.*.relationship_id' => 'relationship',
            'next_of_kin.*.identification_number' => 'CNIC / NICOP / POC no.',
            'next_of_kin.*.address' => 'address',
            'next_of_kin.*.telephone' => 'telephone',
            'next_of_kin.*.email' => 'email',
            'identifications.*.identification_document_type_id' => 'document type',
            'identifications.*.document_number' => 'document number',
            'identifications.*.issue_date' => 'issued date',
            'identifications.*.expiry_date' => 'expiry date',
            'identifications.*.place_of_issuance' => 'place of issuance',
            'identifications.*.nadra_token_number' => 'NADRA token no.',
            'contacts.mobile.1.value' => 'mobile no.',
            'contacts.mobile.1.country_code' => 'mobile country code',
            'contacts.email_personal_office.1.value' => 'e-mail',
            'contacts.*.*.value' => 'contact number',
            'contacts.*.*.country_code' => 'country code',
        ];
    }

    /**
     * A file over the server's upload limit never reaches validation, so Laravel
     * would only say "holders.0.signature_image failed to upload". These name
     * the image and say what to choose instead.
     *
     * @return array<string, string>
     */
    private function signatoryImageMessages(): array
    {
        $images = [
            'signature_image' => 'specimen signature',
            'thumb_image' => 'thumb impression',
            'stamp_image' => 'organisation stamp',
        ];

        $messages = [];

        foreach ($images as $field => $label) {
            $hint = 'Please choose a JPG or PNG image of 2 MB or less.';

            $messages["holders.*.{$field}.uploaded"] = "The {$label} image could not be uploaded. {$hint}";
            $messages["holders.*.{$field}.max"] = "The {$label} image is larger than 2 MB. {$hint}";
            $messages["holders.*.{$field}.mimes"] = "The {$label} must be an image file. {$hint}";
            $messages["holders.*.{$field}.file"] = "The {$label} must be an image file. {$hint}";
        }

        return $messages;
    }

    /**
     * When a step fails validation, the files chosen on it that are fine themselves are held, so the inputter does not
     * have to choose them again (issue #330): the images of Customer Information and Applicants & Signatures, and the
     * checklist files of Customer Due Diligence. Their paths go back with the typed input, as "{field}_held".
     */
    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator): void
    {
        $this->holdChosenFiles($validator);

        parent::failedValidation($validator);
    }

    /**
     * The file fields of this step, as dot keys.
     *
     * @return array<int, string>
     */
    private function fileFieldsOfStep(): array
    {
        return match ((string) $this->route('step')) {
            'cif' => ['photograph', 'witness_signature'],
            'holders' => collect(array_keys((array) $this->input('holders', [])))
                ->flatMap(fn (int|string $index): array => array_map(fn (string $field): string => "holders.{$index}.{$field}", self::HOLDER_IMAGES))
                ->all(),
            'cdd' => array_map(fn (int|string $documentTypeId): string => "documents.{$documentTypeId}.file", array_keys((array) $this->input('documents', []))),
            default => [],
        };
    }

    private function holdChosenFiles(\Illuminate\Contracts\Validation\Validator $validator): void
    {
        $accountOpeningRequest = $this->route('accountOpeningRequest');
        if (! $accountOpeningRequest instanceof AccountOpeningRequest) {
            return;
        }

        $changes = [];
        foreach ($this->fileFieldsOfStep() as $key) {
            $file = $this->file($key);
            if (! $file instanceof UploadedFile || ! $file->isValid() || $validator->errors()->has($key)) {
                continue;
            }

            $top = Str::before($key, '.') === $key ? "{$key}_held" : Str::before($key, '.');
            $changes[$top] ??= $this->input($top);
            Arr::set($changes, "{$key}_held", AccountOpeningFiles::hold($accountOpeningRequest, $file));
            Arr::set($changes, "{$key}_held_name", Str::limit($file->getClientOriginalName(), 250, ''));
        }

        if ($changes === []) {
            return;
        }

        // The redirect back flashes the incoming request's input, so the held paths are offered again with it.
        $this->merge($changes);
        request()->merge($changes);
    }

    /** Whether an applicant row has this image: chosen now, or held from a save that failed validation. */
    private function hasImage(int $index, string $field): bool
    {
        $accountOpeningRequest = $this->route('accountOpeningRequest');

        return $this->hasFile("holders.{$index}.{$field}")
            || ($accountOpeningRequest instanceof AccountOpeningRequest && AccountOpeningFiles::isHeld($accountOpeningRequest, $this->input("holders.{$index}.{$field}_held")));
    }

    /**
     * The mobile number must suit its country code: exactly 10 digits for +92,
     * digits only and within the international limit for any other code.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $validator) => $this->validateFormats($validator));
        $validator->after(function (Validator $validator): void {
            match ((string) $this->route('step')) {
                'cif' => [$this->validateMinorMatchesDateOfBirth($validator), $this->validateDistinctNationalities($validator)],
                'identification' => $this->validateIdentificationStep($validator),
                'account' => $this->validateMinimumInitialDeposit($validator),
                'holders' => [$this->validateDistinctHolders($validator), $this->validateApplicantRows($validator)],
                'cdd' => $this->validateDueDiligenceOptions($validator),
                default => null,
            };
        });

        if ((string) $this->route('step') === 'compliance') {
            $this->validateTaxResidency($validator);
            $this->validateUsPerson($validator);
        }

        if ((string) $this->route('step') === 'holders') {
            $this->validateSignatoryImages($validator);
        }
    }

    private function validateIdentificationStep(Validator $validator): void
    {
        $this->validateDistinctIdentifications($validator);
        $this->validateIdentificationRows($validator);

        if ($validator->errors()->has('contacts.mobile.1.value')) {
            return;
        }

        $problem = MobileNumber::problem(
            $this->input('contacts.mobile.1.country_code'),
            $this->input('contacts.mobile.1.value'),
        );

        if ($problem !== null) {
            $validator->errors()->add('contacts.mobile.1.value', $problem);
        }
    }

    /**
     * An individual needs at least one identification document; every expiry date must fall after its
     * issue date, and a document that has already expired needs the "expired accepted" tick.
     */
    private function validateIdentificationRows(Validator $validator): void
    {
        $customer = $this->route('accountOpeningRequest')?->customer;
        $rows = collect((array) $this->input('identifications', []));

        if (! $this->boolean('save_and_exit') && ($customer?->needsIndividualProfile() ?? true) && $rows->doesntContain(fn ($row): bool => filled($row['document_number'] ?? null))) {
            $validator->errors()->add('identifications.0.document_number', 'Enter at least one identification document.');

            return;
        }

        if ($this->boolean('save_and_exit')) {
            return;
        }

        foreach ($rows as $index => $row) {
            if (blank($row['document_number'] ?? null) || blank($row['expiry_date'] ?? null)) {
                continue;
            }

            if (filled($row['issue_date'] ?? null) && $this->dateOrNull($row['expiry_date'])?->lte($this->dateOrNull($row['issue_date']))) {
                $validator->errors()->add("identifications.{$index}.expiry_date", 'The expiry date must be after the issue date.');

                continue;
            }

            if ($this->dateOrNull($row['expiry_date'])?->isPast() && ! ($row['is_expired_accepted'] ?? false)) {
                $validator->errors()->add("identifications.{$index}.is_expired_accepted", 'This document has expired. Tick "expired accepted" to continue with it.');
            }
        }
    }

    private function dateOrNull(mixed $value): ?Carbon
    {
        try {
            return filled($value) ? Carbon::parse((string) $value)->startOfDay() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * A repeated nationality is flagged on the later box only, so the first choice stays valid.
     */
    private function validateDistinctNationalities(Validator $validator): void
    {
        $seen = [];

        foreach ((array) $this->input('nationalities', []) as $index => $countryId) {
            if (! is_string($countryId) || $countryId === '') {
                continue;
            }

            if (in_array($countryId, $seen, true)) {
                $validator->errors()->add("nationalities.{$index}", __('Each nationality must be a different country.'));
            }

            $seen[] = $countryId;
        }
    }

    /**
     * The "Minor" tick and the date of birth must agree: a minor is under 18.
     */
    private function validateMinorMatchesDateOfBirth(Validator $validator): void
    {
        $dateOfBirth = $this->dateOrNull($this->input('date_of_birth'));

        if ($dateOfBirth === null || $validator->errors()->has('date_of_birth')) {
            return;
        }

        $isUnderEighteen = $dateOfBirth->diffInYears(BankTime::date(now()), true) < 18;

        if ($this->boolean('is_minor') && ! $isUnderEighteen) {
            $validator->errors()->add('is_minor', 'The date of birth shows the customer is 18 or older, so "Minor" cannot be ticked.');
        }

        if (! $this->boolean('is_minor') && $isUnderEighteen) {
            $validator->errors()->add('is_minor', 'The date of birth shows the customer is under 18. Tick "Minor" and enter the guardian.');
        }
    }

    /**
     * The minimum opening deposit applies to local currency accounts only, and is checked on the Account step only.
     */
    private function validateMinimumInitialDeposit(Validator $validator): void
    {
        $deposit = $this->input('initial_deposit');

        if (blank($deposit) || $validator->errors()->has('initial_deposit') || ! is_numeric($deposit)) {
            return;
        }

        $isLocal = Currency::query()->whereKey($this->input('currency_id'))->value('is_local');
        $minimum = (float) config('account_opening.minimum_initial_deposit');

        if ($isLocal && (float) $deposit < $minimum) {
            $validator->errors()->add('initial_deposit', 'The initial deposit must be at least '.number_format($minimum, 2).'.');
        }
    }

    /**
     * One applicant row per customer and role: the same customer in the same role twice would share one holder record.
     */
    private function validateDistinctHolders(Validator $validator): void
    {
        $seen = [];

        foreach ((array) $this->input('holders', []) as $index => $row) {
            if (blank($row['customer_id'] ?? null)) {
                continue;
            }

            $key = $row['customer_id'].'|'.($row['holder_role'] ?? '');

            if (isset($seen[$key])) {
                $validator->errors()->add("holders.{$index}.customer_id", 'This customer is already entered with the same role. Enter each applicant once per role.');
            }

            $seen[$key] = true;
        }
    }

    /**
     * A row with details or images but no customer would be dropped on save, images and all, so it is an error on
     * that row instead (#321). And an account has one primary account holder at most.
     */
    private function validateApplicantRows(Validator $validator): void
    {
        $primaryFound = false;

        foreach ((array) $this->input('holders', []) as $index => $row) {
            $number = (int) $index + 1;

            if (blank($row['customer_id'] ?? null)) {
                $hasDetails = collect(['designation', 'signing_order', 'ss_card_number', 'relationship_id'])->contains(fn (string $field): bool => filled($row[$field] ?? null));
                $hasImages = collect(self::HOLDER_IMAGES)->contains(fn (string $field): bool => $this->hasImage((int) $index, $field));

                if ($hasDetails || $hasImages) {
                    $validator->errors()->add("holders.{$index}.customer_id", "Select the customer for applicant {$number}, or clear this row.");
                }

                continue;
            }

            if (($row['holder_role'] ?? null) === 'primary') {
                if ($primaryFound) {
                    $validator->errors()->add("holders.{$index}.holder_role", 'Only one applicant can be the primary account holder. Choose another role for applicant '.$number.'.');
                }

                $primaryFound = true;
            }
        }
    }

    /**
     * Documents, income sources and account purposes must be the ones the server offers for this customer category / form.
     */
    private function validateDueDiligenceOptions(Validator $validator): void
    {
        $accountOpeningRequest = $this->route('accountOpeningRequest');
        $formType = $accountOpeningRequest?->aof_form_type === AccountOpeningRequest::FORM_ENTITY ? 'entity' : 'individual';

        $requiredTypeIds = DocumentRequirement::query()
            ->where('customer_category_id', $accountOpeningRequest?->customer?->customer_category_id)
            ->pluck('document_type_id')
            ->map(fn ($id): string => (string) $id)
            ->all();

        foreach (array_keys((array) $this->input('documents', [])) as $documentTypeId) {
            if (! in_array((string) $documentTypeId, $requiredTypeIds, true)) {
                $validator->errors()->add("documents.{$documentTypeId}", 'This document type is not part of the checklist for the customer category.');
            }
        }

        foreach ([['income_sources', IncomeSource::class], ['account_purposes', AccountPurpose::class]] as [$field, $model]) {
            $offered = $model::query()->active()->forForm($formType)->pluck('id')->map(fn ($id): string => (string) $id)->all();

            foreach ((array) $this->input($field, []) as $index => $id) {
                if (! in_array((string) $id, $offered, true) && ! $validator->errors()->has("{$field}.{$index}")) {
                    $validator->errors()->add("{$field}.{$index}", 'This option is not available for the selected account opening form.');
                }
            }
        }
    }

    /**
     * The same document type with the same number cannot be entered twice for one customer.
     */
    private function validateDistinctIdentifications(Validator $validator): void
    {
        $seen = [];

        foreach ((array) $this->input('identifications', []) as $index => $row) {
            if (blank($row['document_number'] ?? null)) {
                continue;
            }

            $key = ($row['identification_document_type_id'] ?? '').'|'.mb_strtolower(trim((string) $row['document_number']));

            if (isset($seen[$key])) {
                $validator->errors()->add("identifications.{$index}.document_number", 'This document number is already entered above. Enter each identification document once.');
            }

            $seen[$key] = true;
        }
    }

    /**
     * Every authorised signatory needs a specimen signature and a thumb
     * impression before the wizard moves on. An image saved earlier counts, so a
     * later edit does not have to upload it again. "Save & exit" keeps a draft.
     */
    private function validateSignatoryImages(Validator $validator): void
    {
        if ($this->boolean('save_and_exit')) {
            return;
        }

        $validator->after(function (Validator $validator): void {
            $account = $this->route('accountOpeningRequest')?->account;

            foreach ((array) $this->input('holders', []) as $index => $row) {
                if (blank($row['customer_id'] ?? null) || ! ($row['is_signatory'] ?? false)) {
                    continue;
                }

                $saved = $account?->holders()
                    ->where('customer_id', $row['customer_id'])
                    ->where('holder_role', $row['holder_role'] ?? null)
                    ->first()
                    ?->specimenSignatures()
                    ->where('is_active', true)
                    ->latest('effective_from')
                    ->first();

                $number = (int) $index + 1;

                if (! $this->hasImage((int) $index, 'signature_image') && blank($saved?->signature_image_path) && ! $validator->errors()->has("holders.{$index}.signature_image")) {
                    $validator->errors()->add("holders.{$index}.signature_image", "Please upload the specimen signature for applicant {$number} before continuing.");
                }

                if (! $this->hasImage((int) $index, 'thumb_image') && blank($saved?->thumb_left_image_path) && ! $validator->errors()->has("holders.{$index}.thumb_image")) {
                    $validator->errors()->add("holders.{$index}.thumb_image", "Please upload the thumb impression for applicant {$number} before continuing.");
                }
            }
        });
    }

    /**
     * Tax residency details apply only to a country other than Pakistan and the
     * USA: when the box is ticked at least one such country is needed.
     */
    private function validateTaxResidency(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->boolean('is_tax_resident_other_country')) {
                return;
            }

            $countryIds = collect($this->input('tax_residencies', []))
                ->pluck('country_id')
                ->filter()
                ->values();

            if ($countryIds->isEmpty()) {
                $validator->errors()->add('tax_residencies', 'Select the country of tax residence, or untick "Tax resident of a country other than Pakistan & USA".');

                return;
            }

            $excluded = Country::query()->whereIn('iso2', ['PK', 'US'])->whereIn('id', $countryIds)->exists();

            if ($excluded) {
                $validator->errors()->add('tax_residencies', 'Pakistan and the USA are covered elsewhere on this form; choose a different country of tax residence.');
            }

            if ($this->boolean('save_and_exit')) {
                return;
            }

            foreach ((array) $this->input('tax_residencies', []) as $index => $row) {
                if (filled($row['country_id'] ?? null) && blank($row['tin'] ?? null) && blank($row['no_tin_reason'] ?? null)) {
                    $validator->errors()->add("tax_residencies.{$index}.tin", 'Enter the TIN for '.(Country::query()->whereKey($row['country_id'])->value('name') ?? 'each country').', or choose the reason there is none.');
                }
            }
        });
    }

    /**
     * Initial deposit: optional, but when entered it must reach the configured
     * minimum and carry at most two decimals.
     *
     * @return array<int, string>
     */
    private function initialDepositRules(): array
    {
        return $this->amountRules();
    }

    /**
     * FATCA (issue #337): a "Yes" to any U.S. question needs a signed W-9 or W-8 BEN, and the country of birth answer
     * must agree with step 1. "Save & exit" may still keep a draft; submit checks the same again.
     */
    private function validateUsPerson(Validator $validator): void
    {
        $customer = $this->route('accountOpeningRequest')?->customer;

        if ($this->boolean('save_and_exit') || ! $customer?->needsIndividualProfile()) {
            return;
        }

        $validator->after(function (Validator $validator) use ($customer): void {
            $answers = array_map(fn (string $question): bool => $this->boolean($question), array_combine(AccountOpeningCompleteness::US_QUESTIONS, AccountOpeningCompleteness::US_QUESTIONS));

            if (in_array(true, $answers, true) && ! $this->boolean('form_w9_signed') && ! $this->boolean('form_w8_ben_signed')) {
                $validator->errors()->add('form_w9_signed', AccountOpeningCompleteness::US_FORM_MESSAGE);
            }

            $mismatch = AccountOpeningCompleteness::birthCountryMismatch($customer, $answers['q2_country_of_birth_us']);
            if ($mismatch !== null) {
                $validator->errors()->add('q2_country_of_birth_us', $mismatch);
            }
        });
    }

    /** @return array<int, string> */
    private function amountRules(): array
    {
        return ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:'.self::MAX_AMOUNT];
    }

    /**
     * AOF #04 to #06 -- Customer Category plus the Individual / Business detail blocks.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    private function cifRules(): array
    {
        $customerType = $this->route('accountOpeningRequest')?->customer?->customer_type;
        $nameRequired = in_array($customerType, [Customer::TYPE_INDIVIDUAL, Customer::TYPE_SOLE_PROPRIETOR], true);
        $businessNameRequired = in_array($customerType, [Customer::TYPE_ENTITY, Customer::TYPE_SOLE_PROPRIETOR], true);

        // Category Code & Desc., "Others" and Economic Sector Code are not taken here: they are start page answers,
        // corrected only through UpdateAccountOpeningStartDetailsRequest (#324).
        return [
            // Customer Details For Individuals
            'title' => ['nullable', 'string', 'max:10'],
            'full_name' => [$nameRequired ? 'required' : 'nullable', 'string', 'max:150'],
            'full_name_ur' => ['nullable', 'string', 'max:150'],
            'parentage_relationship_id' => ['nullable', 'uuid', 'exists:relationships,id'],
            'parent_or_spouse_name' => ['nullable', 'string', 'max:150'],
            'mother_maiden_name' => ['nullable', 'string', 'max:150'],
            'gender_id' => ['nullable', 'uuid', 'exists:genders,id'],
            'marital_status_id' => ['nullable', 'uuid', 'exists:marital_statuses,id'],
            'marital_status_other' => ['nullable', 'string', 'max:80'],
            'education_level_id' => ['nullable', 'uuid', 'exists:education_levels,id'],
            'education_other' => ['nullable', 'string', 'max:80'],
            'date_of_birth' => ['nullable', 'required_with:full_name', 'date', 'before:'.BankTime::today()],
            'birth_country_id' => ['nullable', 'uuid', 'exists:countries,id'],
            'birth_city' => ['nullable', 'string', 'max:100'],
            'residence_country_id' => ['nullable', 'uuid', 'exists:countries,id'],
            'profession_id' => ['nullable', 'uuid', 'exists:professions,id'],
            'profession_other' => ['nullable', 'string', 'max:120'],
            'designation' => ['nullable', 'string', 'max:120'],
            'ntn' => ['nullable', 'string', 'max:30'],
            'is_minor' => ['nullable', 'boolean'],
            'guardian_name' => ['nullable', 'required_if:is_minor,1', 'string', 'max:150'],
            'guardian_relationship_id' => ['nullable', 'uuid', 'exists:relationships,id'],
            'employer_institution_name' => ['nullable', 'string', 'max:200'],
            'employer_institution_address' => ['nullable', 'string', 'max:500'],
            'has_availed_mnp' => ['nullable', 'boolean'],
            'mnp_new_provider' => ['nullable', 'string', 'max:100'],
            'requires_witness' => ['nullable', 'boolean'],
            'witness_name' => ['nullable', 'required_if:requires_witness,1', 'string', 'max:150'],
            'witness_relation' => ['nullable', 'string', 'max:100'],
            'witness_cnic' => ['nullable', 'string', 'max:25'],

            // Customer Details For Business
            'business_name' => [$businessNameRequired ? 'required' : 'nullable', 'string', 'max:200'],
            'business_name_ur' => ['nullable', 'string', 'max:200'],
            'other_business_of_proprietor' => ['nullable', 'string', 'max:200'],
            'business_nature_id' => ['nullable', 'uuid', 'exists:business_natures,id'],
            'business_nature_other' => ['nullable', 'string', 'max:150'],
            'business_registration_number' => ['nullable', 'string', 'max:60'],
            'issued_date' => ['nullable', 'date', 'before_or_equal:'.BankTime::today()],
            'expiry_date' => ['nullable', 'date', 'after_or_equal:issued_date'],
            'business_commencement_date' => ['nullable', 'date', 'before_or_equal:'.BankTime::today()],
            'business_incorporation_date' => ['nullable', 'date', 'before_or_equal:'.BankTime::today()],
            'years_in_business' => ['nullable', 'integer', 'min:0', 'max:200'],
            'incorporation_country_id' => ['nullable', 'uuid', 'exists:countries,id'],
            'business_ntn' => ['nullable', 'string', 'max:30'],
            'sales_tax_registration_number' => ['nullable', 'string', 'max:40'],
            'chamber_membership_number' => ['nullable', 'string', 'max:60'],
            'tax_exempt_on_cash_withdrawal' => ['nullable', 'boolean'],
            'tax_exempt_on_profit' => ['nullable', 'boolean'],
            'parent_company_name' => ['nullable', 'string', 'max:200'],
            'group_companies' => ['nullable', 'string', 'max:1000'],
            'main_geographic_area' => ['nullable', 'string', 'max:200'],
            'outside_pakistan_country' => ['nullable', 'string', 'max:100'],
            'outside_pakistan_province' => ['nullable', 'string', 'max:100'],
            'number_of_employees' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_COUNT],
            'is_dnfbp' => ['nullable', 'boolean'],

            'photograph' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:2048'],
            'thumb_impression_taken' => ['nullable', 'boolean'],
            'witness_signature' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:2048'],
            'photograph_held' => ['nullable', 'string', 'max:255'],
            'witness_signature_held' => ['nullable', 'string', 'max:255'],

            'nationalities' => ['nullable', 'array', 'max:3'],
            'nationalities.*' => ['nullable', 'uuid', 'exists:countries,id'],
            'special_category_id' => ['nullable', 'uuid', 'exists:special_categories,id'],
            'special_category_value' => ['nullable', 'string', 'max:100'],
            'special_category_other' => [
                Rule::requiredIf(fn (): bool => filled($this->input('special_category_id'))
                    && (bool) SpecialCategory::whereKey($this->input('special_category_id'))->value('is_other')),
                'nullable', 'string', 'max:150',
            ],
        ];
    }

    /**
     * AOF #07 to #11 -- Identification, addresses, contacts, zakat, next of kin.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    private function identificationRules(): array
    {
        return [
            'identifications' => ['nullable', 'array'],
            'identifications.*.identification_document_type_id' => ['required_with:identifications.*.document_number', 'nullable', 'uuid', 'exists:identification_document_types,id'],
            'identifications.*.document_number' => ['nullable', 'string', 'max:50'],
            'identifications.*.issue_date' => ['nullable', 'date', 'before_or_equal:'.BankTime::today()],
            'identifications.*.expiry_date' => ['nullable', 'date'],
            'identifications.*.place_of_issuance' => ['nullable', 'string', 'max:120'],
            'identifications.*.nadra_token_number' => ['nullable', 'string', 'max:60'],
            'identifications.*.is_expired_accepted' => ['nullable', 'boolean'],
            'identifications.*.verisys_verified' => ['nullable', 'boolean'],
            'identifications.*.is_attested' => ['nullable', 'boolean'],

            'addresses' => ['required', 'array'],
            'addresses.*.house_office_no' => ['nullable', 'string', 'max:100'],
            'addresses.*.street_area' => ['nullable', 'string', 'max:150'],
            'addresses.*.tehsil_district' => ['nullable', 'string', 'max:255'],
            'addresses.*.nearest_landmark' => ['nullable', 'string', 'max:255'],
            'addresses.*.city' => ['nullable', 'string', 'max:100'],
            'addresses.*.country_id' => ['nullable', 'uuid', 'exists:countries,id'],
            'addresses.*.postal_code' => ['nullable', 'string', 'max:20'],

            'contacts' => ['nullable', 'array'],
            'contacts.mobile.1.value' => ['required', 'string', 'max:30'],
            'contacts.mobile.1.country_code' => ['required', 'string', 'max:8'],
            'contacts.email_personal_office.1.value' => ['nullable', 'email', 'max:150'],
            'contacts.*.*.value' => ['nullable', 'string', 'max:150'],
            'contacts.*.*.country_code' => ['nullable', 'string', 'max:8'],

            'is_zakat_exempt' => ['nullable', 'boolean'],
            'zakat_exemption_reason_id' => ['nullable', 'required_if:is_zakat_exempt,1', 'uuid', 'exists:zakat_exemption_reasons,id'],
            'zakat_exemption_other' => ['nullable', 'string', 'max:150'],
            'cz50_submitted_on' => ['nullable', 'date', 'before_or_equal:'.BankTime::today()],

            'next_of_kin' => ['nullable', 'array'],
            'next_of_kin.*.name' => ['nullable', 'string', 'max:150'],
            'next_of_kin.*.relationship_id' => ['nullable', 'uuid', 'exists:relationships,id'],
            'next_of_kin.*.identification_document_type_id' => ['nullable', 'uuid', 'exists:identification_document_types,id'],
            'next_of_kin.*.identification_number' => ['nullable', 'string', 'max:50'],
            'next_of_kin.*.address' => ['nullable', 'string', 'max:255'],
            'next_of_kin.*.tehsil_district' => ['nullable', 'string', 'max:255'],
            'next_of_kin.*.nearest_landmark' => ['nullable', 'string', 'max:255'],
            'next_of_kin.*.city' => ['nullable', 'string', 'max:100'],
            'next_of_kin.*.country_id' => ['nullable', 'uuid', 'exists:countries,id'],
            'next_of_kin.*.postal_code' => ['nullable', 'string', 'max:20'],
            'next_of_kin.*.telephone' => ['nullable', 'string', 'max:30'],
            'next_of_kin.*.email' => ['nullable', 'email', 'max:150'],
        ];
    }

    /**
     * AOF #12 to #15 -- FATCA, CRS classification, tax residency and PEP.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    private function complianceRules(): array
    {
        return [
            'q1_is_us_person' => ['nullable', 'boolean'],
            'q2_country_of_birth_us' => ['nullable', 'boolean'],
            'q3_has_us_address_or_phone' => ['nullable', 'boolean'],
            'q4_has_us_mandate_or_links' => ['nullable', 'boolean'],
            'form_w9_signed' => ['nullable', 'boolean'],
            'form_w8_ben_signed' => ['nullable', 'boolean'],
            'us_nationality_revoked' => ['nullable', 'boolean'],

            'entity_incorporated_in_us' => ['nullable', 'boolean'],
            'incorporation_country_id' => ['nullable', 'uuid', 'exists:countries,id'],
            'nfe_type' => ['nullable', Rule::in(['active', 'passive'])],
            'form_w8_ben_e_signed' => ['nullable', 'boolean'],
            'crs_entity_classification_id' => ['nullable', 'uuid', 'exists:crs_entity_classifications,id'],
            'giin' => ['nullable', 'string', 'max:30'],
            'listed_stock_exchange' => ['nullable', 'string', 'max:150'],

            'is_tax_resident_other_country' => ['nullable', 'boolean'],
            'self_certification_date' => ['nullable', 'date', 'before_or_equal:'.BankTime::today()],

            'tax_residencies' => ['nullable', 'array'],
            'tax_residencies.*.country_id' => ['nullable', 'uuid', 'exists:countries,id'],
            'tax_residencies.*.tin' => ['nullable', 'string', 'max:50'],
            'tax_residencies.*.no_tin_reason' => ['nullable', Rule::in(['A', 'B', 'C'])],
            'tax_residencies.*.reason_b_explanation' => ['nullable', 'required_if:tax_residencies.*.no_tin_reason,B', 'string', 'max:1000'],

            'controlling_persons' => ['nullable', 'array', 'max:20'],
            'controlling_persons.*.person_name' => ['nullable', 'string', 'max:150'],
            'controlling_persons.*.designation' => ['nullable', 'string', 'max:120'],
            'controlling_persons.*.shareholding_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'controlling_persons.*.controlling_person_type_id' => ['nullable', 'uuid', 'exists:controlling_person_types,id'],
            'controlling_persons.*.declaration_basis' => ['nullable', Rule::in(['fatca_10_percent', 'crs_20_percent', 'both'])],

            'is_pep' => ['nullable', 'boolean'],
            'pep_form_attached' => ['nullable', 'boolean'],
        ];
    }

    /**
     * AOF #16 to #26 -- Products, operating instructions, services, cheque book, card.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    private function accountRules(): array
    {
        return [
            'title_of_account' => ['required', 'string', 'max:200'],
            'opening_date' => ['required', 'date', 'before_or_equal:'.BankTime::today()],
            'profit_center' => ['nullable', 'string', 'max:20'],
            'account_product_id' => ['required', 'uuid', 'exists:account_products,id'],
            'product_other' => ['nullable', 'string', 'max:150'],
            'currency_id' => ['required', 'uuid', 'exists:currencies,id'],
            'currency_other' => ['nullable', 'string', 'max:60'],
            'operating_instruction_id' => ['required', 'uuid', 'exists:operating_instructions,id'],
            'operating_instruction_other' => ['nullable', 'string', 'max:150'],
            'special_instructions' => ['nullable', 'string', 'max:2000'],
            'sms_alerts_subscribed' => ['nullable', 'boolean'],
            'digital_channels_opted' => ['nullable', 'boolean'],
            'digital_channels_biometric_verified' => ['nullable', 'boolean'],
            'statement_delivery_mode_id' => ['nullable', 'uuid', 'exists:statement_delivery_modes,id'],
            'statement_frequency_id' => ['nullable', 'uuid', 'exists:statement_frequencies,id'],
            'initial_deposit' => $this->initialDepositRules(),

            'cheque_book_required' => ['nullable', 'boolean'],
            'cheque_book_quantity' => ['nullable', 'required_if:cheque_book_required,1', 'integer', 'min:1', 'max:100'],
            'cheque_book_leaves' => ['nullable', 'required_if:cheque_book_required,1', 'integer', Rule::in([10, 25, 50, 100])],
            'cheque_book_leaves_other' => ['nullable', 'string', 'max:60'],

            'card_type_id' => ['nullable', 'uuid', 'exists:card_types,id'],
            'name_on_card' => ['nullable', 'required_with:card_type_id', 'string', 'max:19'],

            // Terms must be accepted to move on; "Save & exit" may still keep a draft.
            'terms_and_conditions_accepted' => $this->boolean('save_and_exit') ? ['nullable', 'boolean'] : ['accepted'],
            'indemnity_undertaking_accepted' => ['nullable', 'boolean'],
            'aof_copy_received_by_customer' => ['nullable', 'boolean'],
            'shariah_compliant_investment_authorized' => ['nullable', 'boolean'],
        ];
    }

    /**
     * AOF #02 and #30 -- Applicants, roles and specimen signatures.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    private function holderRules(): array
    {
        return [
            'holders' => ['required', 'array', 'min:1'],
            'holders.*.customer_id' => ['nullable', 'uuid', 'exists:customers,id'],
            'holders.*.holder_role' => ['required_with:holders.*.customer_id', 'nullable', Rule::in([
                'primary', 'joint', 'sole_proprietor', 'minor', 'guardian', 'authorized_signatory',
                'mandate_holder', 'agent', 'executor', 'trustee', 'office_bearer',
            ])],
            'holders.*.is_signatory' => ['nullable', 'boolean'],
            'holders.*.signing_order' => ['nullable', 'integer', 'min:1', 'max:20'],
            'holders.*.relationship_id' => ['nullable', 'uuid', 'exists:relationships,id'],
            'holders.*.designation' => ['nullable', 'string', 'max:120'],
            'holders.*.ss_card_number' => ['nullable', 'string', 'max:40'],
            'holders.*.signature_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:2048'],
            'holders.*.thumb_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:2048'],
            'holders.*.stamp_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:2048'],
            // Images held after a failed save (issue #330); only one held for this request counts (hasImage, saveHolders).
            'holders.*.signature_image_held' => ['nullable', 'string', 'max:255'],
            'holders.*.thumb_image_held' => ['nullable', 'string', 'max:255'],
            'holders.*.stamp_image_held' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * AOF #31 to #34 -- Due diligence, UBO, documentation checklist, recommendation.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    private function dueDiligenceRules(): array
    {
        return [
            'customer_source' => ['nullable', Rule::in(['walk_in', 'marketed', 'referred'])],
            'referred_by' => ['nullable', 'required_if:customer_source,referred', 'string', 'max:150'],
            'physical_verification_conducted' => ['nullable', 'boolean'],
            'proscribed_list_cleared' => ['nullable', 'boolean'],

            'income_sources' => ['required', 'array', 'min:1', 'max:1'],
            'income_sources.*' => ['uuid', 'exists:income_sources,id'],
            'source_of_income_other' => ['nullable', 'string', 'max:200'],
            'wealth_sources' => ['nullable', 'array'],
            'wealth_sources.*' => ['uuid', 'exists:wealth_sources,id'],
            'source_of_wealth_other' => ['nullable', 'string', 'max:200'],

            'employer_name' => ['nullable', 'string', 'max:200'],
            'employer_designation' => ['nullable', 'string', 'max:120'],
            'employer_address' => ['nullable', 'string', 'max:500'],
            'fund_provider_employer' => ['nullable', 'string', 'max:200'],
            'fund_provider_id_number' => ['nullable', 'string', 'max:50'],
            'fund_provider_relationship_id' => ['nullable', 'uuid', 'exists:relationships,id'],
            'is_dnfbp' => ['nullable', 'boolean'],
            'business_name' => ['nullable', 'string', 'max:200'],
            'business_nature_text' => ['nullable', 'string', 'max:200'],
            'business_address' => ['nullable', 'string', 'max:500'],
            'type_of_channels' => ['nullable', 'string', 'max:200'],
            'type_of_counterparties' => ['nullable', 'string', 'max:200'],
            'geographies_involved' => ['nullable', 'string', 'max:200'],
            'nature_of_work' => ['nullable', 'string', 'max:200'],
            'home_remittance_country_id' => ['nullable', 'uuid', 'exists:countries,id'],
            'home_remittance_relationship' => ['nullable', 'string', 'max:120'],
            'monthly_income' => $this->amountRules(),
            'monthly_net_income' => $this->amountRules(),
            'number_of_employees' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_COUNT],

            'credit_modes' => ['nullable', 'array'],
            'credit_modes.*' => ['uuid', 'exists:transaction_modes,id'],
            'debit_modes' => ['nullable', 'array'],
            'debit_modes.*' => ['uuid', 'exists:transaction_modes,id'],
            'credit_mode_other' => ['nullable', 'string', 'max:120'],
            'debit_mode_other' => ['nullable', 'string', 'max:120'],

            'account_purposes' => ['required', 'array', 'min:1'],
            'account_purposes.*' => ['uuid', 'exists:account_purposes,id'],
            'purpose_of_account_other' => ['nullable', 'string', 'max:200'],
            'counter_party_types' => ['nullable', 'array'],
            'counter_party_types.*' => ['uuid', 'exists:counter_party_types,id'],
            'counter_party_other' => ['nullable', 'string', 'max:120'],

            'initial_deposit' => $this->initialDepositRules(),
            'expected_monthly_credit_amount' => $this->amountRules(),
            'expected_monthly_credit_count' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_COUNT],
            'expected_monthly_debit_amount' => $this->amountRules(),
            'expected_monthly_debit_count' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_COUNT],
            'expected_iftt_amount' => $this->amountRules(),
            'expected_oftt_amount' => $this->amountRules(),
            'currency_symbol' => ['nullable', 'string', 'max:10'],

            'ubos' => ['nullable', 'array'],
            'ubos.*.name' => ['nullable', 'string', 'max:150'],
            'ubos.*.relationship_id' => ['nullable', 'uuid', 'exists:relationships,id'],
            'ubos.*.identification_document_type_id' => ['nullable', 'uuid', 'exists:identification_document_types,id'],
            'ubos.*.identification_number' => ['nullable', 'string', 'max:50'],
            'ubos.*.declaration_form_received' => ['nullable', 'boolean'],

            'documents' => ['nullable', 'array'],
            'documents.*.status' => ['nullable', Rule::in(['pending', 'received', 'verified', 'waived', 'rejected'])],
            'documents.*.is_attested' => ['nullable', 'boolean'],
            'documents.*.remarks' => ['nullable', 'string', 'max:500'],
            'documents.*.file' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,doc,docx'],
            'documents.*.file_held' => ['nullable', 'string', 'max:255'],
            'documents.*.file_held_name' => ['nullable', 'string', 'max:255'],

            'sales_staff_name_1' => ['nullable', 'string', 'max:150'],
            'sales_staff_employee_no_1' => ['nullable', 'string', 'max:30'],
            'sales_staff_name_2' => ['nullable', 'string', 'max:150'],
            'sales_staff_employee_no_2' => ['nullable', 'string', 'max:30'],
        ];
    }
}
