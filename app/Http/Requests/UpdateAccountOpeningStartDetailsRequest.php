<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\AccountOpeningRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Corrects the start page answers of a new form (Category Code & Desc., the "Others" text and the Economic Sector
 * Code), with the start page's own rules. Step 1 shows them read-only; this is the one place to change them (#324).
 * The printed form, branch and customer category are not included: they decide the request number, the CIF number
 * and which sections the form has.
 */
class UpdateAccountOpeningStartDetailsRequest extends FormRequest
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
        return [
            'customer_category_other' => [Rule::requiredIf(fn (): bool => $this->categoryIsOther()), 'nullable', 'string', 'max:150'],
            'category_code_description' => ['nullable', 'string', 'max:200'],
            'economic_sector_code' => [
                Rule::requiredIf(fn (): bool => $this->isEntityForm()),
                'nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9.\-]+$/',
            ],
        ];
    }

    public function categoryIsOther(): bool
    {
        return (bool) $this->accountOpeningRequest()?->customer?->customerCategory?->is_other;
    }

    public function isEntityForm(): bool
    {
        return $this->accountOpeningRequest()?->aof_form_type === AccountOpeningRequest::FORM_ENTITY;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'economic_sector_code.required' => 'Please enter the Economic Sector Code for a Government / organisation account.',
            'economic_sector_code.regex' => 'The Economic Sector Code may contain only letters, numbers, dots and dashes.',
            'customer_category_other.required' => 'Please specify the customer category when Others is chosen.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'economic_sector_code' => 'economic sector code',
            'category_code_description' => 'category code & description',
        ];
    }

    private function accountOpeningRequest(): ?AccountOpeningRequest
    {
        $request = $this->route('accountOpeningRequest');

        return $request instanceof AccountOpeningRequest ? $request : null;
    }
}
