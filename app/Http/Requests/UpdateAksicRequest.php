<?php

namespace App\Http\Requests;

use App\Models\Aksic;
use App\Models\AksicRule;
use App\Support\AksicDate;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAksicRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_startup_business' => $this->input('business_type') === 'New',
        ]);

        // Only an Existing business can be approved as Fresh.
        if ($this->has('approved_as_fresh')) {
            $this->merge(['approved_as_fresh' => $this->boolean('approved_as_fresh') && $this->input('business_type') === 'Existing']);
        }

        // Change #7: dates are typed as D.M.Y; store them as Y-m-d.
        foreach (['disbursement_date', 'site_visit_date', 'consent_date', 'cnic_issue_date', 'dob'] as $field) {
            if ($this->has($field)) {
                $this->merge([$field => AksicDate::toDatabase($this->input($field))]);
            }
        }
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $aksic = $this->route('aksic');

        return [
            'name' => ['required', 'string', 'max:255'],
            'father_name' => ['nullable', 'string', 'max:255'],
            'cnic' => ['required', 'string', 'max:255', Rule::unique('aksics', 'cnic')->ignore($aksic)],
            'application_no' => ['required', 'string', 'max:255', Rule::unique('aksics', 'application_no')->ignore($aksic)],
            'cnic_issue_date' => ['nullable', 'date'],
            'dob' => ['nullable', 'date'],
            'phone' => ['nullable', 'string', 'max:255'],
            'business_name' => ['nullable', 'string', 'max:255'],
            'business_type' => ['required', Rule::in(['Existing', 'New'])],
            'is_startup_business' => ['required', 'boolean'],
            'approved_as_fresh' => ['sometimes', 'boolean'],
            'quota' => ['required', Rule::in(['Male', 'Female', 'Disabled', 'Special Person', 'Transgender'])],
            'gender' => ['nullable', 'required_if:quota,Disabled,Special Person', Rule::in(['Male', 'Female'])],
            'business_address' => ['nullable', 'string'],
            'permanent_address' => ['nullable', 'string'],
            'business_category_id' => ['nullable', 'integer', 'exists:aksic_business_categories,id'],
            'business_sub_category_id' => ['nullable', 'integer', 'exists:aksic_business_categories,id'],
            'tier' => ['nullable', 'integer', 'min:1'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'district_id' => ['required', 'integer', 'exists:districts,id'],
            'tehsil_id' => ['nullable', 'integer', 'min:1'],
            'applicant_choosed_branch_id' => ['nullable', 'string', 'max:255'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'challan_branch_id' => ['nullable', 'string', 'max:255'],
            'applicant_choosed_branch_code' => ['nullable', 'string', 'max:255'],
            'challan_branch_code' => ['nullable', 'string', 'max:255'],
            'challan_fee' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', Rule::in(['Pending'])],
            'bank_status' => ['nullable', 'string', 'max:255'],
            'fee_branch_code' => ['nullable', 'string', 'max:255'],
            'district_name' => ['nullable', 'string', 'max:255'],
            'tehsil_name' => ['nullable', 'string', 'max:255'],
            'principal_amount' => ['required', 'numeric', 'gt:0'],
            'tenure' => ['required', 'integer', 'min:1', 'max:600'],
            // Blank = not disbursed, but only until a schedule exists: a scheduled
            // (approved) case must keep its date so it stays consistent with claims.
            'disbursement_date' => [Rule::requiredIf(fn (): bool => (bool) $this->route('aksic')?->amortizations()->exists()), 'nullable', 'date'],
            'site_visit_completed' => ['required', 'boolean'],
            'site_visit_date' => ['nullable', 'date'],
            'consent_entry' => ['nullable', Rule::in(['Yes', 'No'])],
            'consent_date' => ['nullable', 'date'],
            'liquid_security' => ['nullable', 'string'],
            'personal_guarantees' => ['nullable', 'string'],
            'mortgage' => ['nullable', 'string', 'max:5000'],
            'account_no' => ['nullable', 'string', 'max:50'],
            'kibor_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'spread_rate' => ['required', 'numeric', 'min:0', 'max:100'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $this->validateAksicRules($validator);
        });
    }

    private function validateAksicRules($validator): void
    {
        if (! $this->filled('district_id') || ! $this->filled('quota')) {
            return;
        }

        $aksic = $this->route('aksic');
        $rule = AksicRule::query()
            ->where('district_id', $this->integer('district_id'))
            ->where('is_active', true)
            ->first();

        if (! $rule) {
            $validator->errors()->add('district_id', 'No active AKSIC rule exists for the selected district.');

            return;
        }

        if ($rule->requires_business_nature && ! in_array($this->input('business_type'), ['Existing', 'New'], true)) {
            $validator->errors()->add('business_type', 'Business nature must be Existing or New.');
        }

        if ($rule->requires_site_visit && $this->input('status') === 'Approved') {
            if (! $this->boolean('site_visit_completed')) {
                $validator->errors()->add('site_visit_completed', 'Site visit must be completed before approving AKSIC loan.');
            }

            if (! $this->filled('site_visit_date')) {
                $validator->errors()->add('site_visit_date', 'Site visit date is required before approving AKSIC loan.');
            }
        }

        if (config('aksic.allow_over_quota')) {
            return;
        }

        $districtUsage = Aksic::query()
            ->countsTowardQuota()
            ->where('district_id', $rule->district_id)
            ->whereKeyNot($aksic?->getKey())
            ->count();

        if (($districtUsage + 1) > $rule->proposed_beneficiaries) {
            $validator->errors()->add('district_id', "Selected district quota is full. Limit: {$rule->proposed_beneficiaries} beneficiaries.");
        }

        $totalBeneficiaries = (int) AksicRule::query()->where('is_active', true)->sum('proposed_beneficiaries');
        $quotaPercentage = (float) $rule->quotaPercentageFor($this->input('quota'));
        $quotaLimit = (int) floor($totalBeneficiaries * ($quotaPercentage / 100));

        $quotaUsage = Aksic::query()
            ->countsTowardQuota()
            ->whereIn('quota', $this->quotaAliases($this->input('quota')))
            ->whereKeyNot($aksic?->getKey())
            ->count();

        if ($quotaLimit > 0 && ($quotaUsage + 1) > $quotaLimit) {
            $validator->errors()->add('quota', "Selected quota is full. Limit: {$quotaLimit} beneficiaries.");
        }
    }

    /**
     * @return array<int, string>
     */
    private function quotaAliases(string $quota): array
    {
        return $quota === 'Disabled' || $quota === 'Special Person'
            ? ['Disabled', 'Special Person']
            : [$quota];
    }
}
