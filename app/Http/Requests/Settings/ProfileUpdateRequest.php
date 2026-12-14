<?php

namespace App\Http\Requests\Settings;

use App\Concerns\ProfileValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileUpdateRequest extends FormRequest
{
    use ProfileValidationRules;

    /**
     * Get the validation rules that apply to the request: the name and email,
     * the company a client may give and the cellular number a staff member
     * may, each optional (a blank one arrives as null and clears it).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->profileRules($this->user()->id),
            'company' => ['nullable', 'string', 'max:150'],
            // Staff only (ProfileController::update()): the owner's is printed on quotation letters.
            'cellular_number' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]+$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'company.max' => __('A company name can be :max characters at most.'),
            'cellular_number.regex' => __('Use digits, spaces, +, - and brackets only.'),
            'cellular_number.max' => __('Keep the number to 30 characters.'),
        ];
    }
}
