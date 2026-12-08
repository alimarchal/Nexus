<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\PaperForm\PaperFieldFormats;
use App\Support\PaperForm\PaperFormSchema;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Saving the old BAJK paper Account Opening Form. The rules come from PaperFormSchema, so only the fields
 * that apply to the chosen nature of account are checked.
 */
class UpdatePaperAccountOpeningRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('make account openings') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_array($this->input('data'))) {
            $this->merge(['data' => PaperFieldFormats::normalize($this->input('data'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return PaperFormSchema::rules((array) $this->input('data', []));
    }

    /**
     * Every key a message can name, including each ticked box (data.x.0), each "Other (specify)" box and each
     * repeater cell, maps to the label on the form, so no message shows a raw key.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = ['data' => 'form'];

        foreach (PaperFormSchema::labelsFor((array) $this->input('data', [])) as $name => $label) {
            $attributes['data.'.$name] = $label;
            $attributes['data.'.$name.'.*'] = $label;
            $attributes['data.'.$name.'_other'] = $label.' (Other, specify)';
        }

        foreach (PaperFormSchema::repeaterColumnLabels() as $name => $columns) {
            foreach ($columns as $column => $columnLabel) {
                $attributes['data.'.$name.'.*.'.$column] = $attributes['data.'.$name].': '.$columnLabel;
            }
        }

        return $attributes;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'data.*.in' => ':attribute: the selected option is not valid.',
            'data.*.*.in' => ':attribute: the selected option is not valid.',
            'data.*.before_or_equal' => ':attribute cannot be a future date.',
            'data.*.before' => ':attribute must be a date before today.',
        ];
    }
}
