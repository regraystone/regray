<?php

namespace App\Http\Requests\Quotation;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The owner's decision on a quotation sales submitted, or sales withdrawing
 * it: a reject carries its reason (QuotationApprovalService refuses one
 * without), the others nothing.
 */
class DecideQuotationRequest extends FormRequest
{
    /** The route middleware and the policies decide access. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'reason' => [($this->route()?->defaults['decision'] ?? null) === 'reject' ? 'required' : 'nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.required' => 'Say why, so sales can correct the quotation.',
            'reason.max' => 'Keep the reason to 500 characters.',
        ];
    }

    public function reason(): ?string
    {
        $reason = $this->validated('reason');

        return is_string($reason) ? trim($reason) : null;
    }
}
