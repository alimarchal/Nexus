<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\AccountOpeningRequest;
use App\Models\CustomerCategory;
use App\Support\AccountOpeningForms;
use App\Support\BankTime;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Starts a new Account Opening Form: picks the branch, the printed form
 * variant and the customer category, and opens the CIF record.
 */
class StoreAccountOpeningRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('make account openings') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // The old paper form picks its customer category on the form itself, so only the branch and date are asked here.
        if ($this->input('form_edition') === AccountOpeningRequest::EDITION_OLD) {
            return [
                'form_edition' => ['required', Rule::in([AccountOpeningRequest::EDITION_OLD])],
                'branch_id' => $this->branchRules(),
                'request_date' => ['required', 'date', 'before_or_equal:'.BankTime::today()],
            ];
        }

        return [
            'form_edition' => ['nullable', Rule::in([AccountOpeningRequest::EDITION_NEW])],
            'branch_id' => $this->branchRules(),
            'aof_form_type' => ['required', Rule::in([AccountOpeningRequest::FORM_INDIVIDUAL, AccountOpeningRequest::FORM_ENTITY])],
            'customer_category_id' => ['required', 'uuid', 'exists:customer_categories,id', $this->categoryMatchesForm(...)],
            // Asked only for an "Others" category; the browser hides and clears it for every other category.
            'customer_category_other' => [Rule::requiredIf(fn (): bool => $this->categoryIsOther()), 'nullable', 'string', 'max:150'],
            'category_code_description' => ['nullable', 'string', 'max:200'],
            // Typed, not picked: required for the Government / organisation form, not used for Individual accounts.
            'economic_sector_code' => [
                Rule::requiredIf(fn (): bool => $this->input('aof_form_type') === AccountOpeningRequest::FORM_ENTITY),
                'nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9.\-]+$/',
            ],
            'request_date' => ['required', 'date', 'before_or_equal:'.BankTime::today()],
        ];
    }

    /**
     * A form switched off in Settings > Account opening forms cannot be started.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $edition = $this->input('form_edition') ?: AccountOpeningRequest::EDITION_NEW;

            if (in_array($edition, AccountOpeningForms::EDITIONS, true) && ! AccountOpeningForms::isEnabled($edition)) {
                $validator->errors()->add('form_edition', 'The '.AccountOpeningForms::nameInSentence($edition).' is switched off, so a new request cannot be started on it.');
            }
        });
    }

    /**
     * @return array<int, mixed>
     */
    private function branchRules(): array
    {
        return [
            'required', 'integer', 'exists:branches,id',
            function (string $attribute, mixed $value, \Closure $fail): void {
                $allowed = AccountOpeningRequest::branchIdsStartableBy($this->user());

                if ($allowed !== null && ! in_array((int) $value, $allowed, true)) {
                    $fail('You can only start a request for a branch you are allowed to use.');
                }
            },
        ];
    }

    /**
     * The category must apply to the selected printed form (Individual, Entity or Both).
     */
    private function categoryMatchesForm(string $attribute, mixed $value, \Closure $fail): void
    {
        $appliesTo = CustomerCategory::whereKey($value)->value('applies_to');

        if ($appliesTo === null) {
            return;
        }

        $formAppliesTo = $this->input('aof_form_type') === AccountOpeningRequest::FORM_ENTITY ? 'entity' : 'individual';

        if ($appliesTo !== 'both' && $appliesTo !== $formAppliesTo) {
            $fail('This customer category does not apply to the selected account opening form.');
        }
    }

    /**
     * Whether the picked customer category is an "Others" one, which needs the typed description.
     */
    public function categoryIsOther(): bool
    {
        $categoryId = $this->input('customer_category_id');

        return is_string($categoryId)
            && Str::isUuid($categoryId)
            && CustomerCategory::whereKey($categoryId)->where('is_other', true)->exists();
    }

    public function messages(): array
    {
        return [
            'economic_sector_code.required' => 'Please enter the Economic Sector Code for a Government / organisation account.',
            'economic_sector_code.regex' => 'The Economic Sector Code may contain only letters, numbers, dots and dashes.',
            'request_date.before_or_equal' => 'The date cannot be in the future.',
            'customer_category_other.required' => 'Please specify the customer category when Others is chosen.',
        ];
    }

    public function attributes(): array
    {
        return [
            'economic_sector_code' => 'economic sector code',
            'aof_form_type' => 'account opening form',
            'form_edition' => 'form edition',
            'customer_category_id' => 'customer category',
        ];
    }
}
