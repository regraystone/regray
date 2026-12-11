<?php

namespace App\Http\Requests\Assistant;

use App\Models\QuotationLetter;
use App\Services\QuotationLetter\QuotationLetterRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The letter editor's save and preview: the whole letter, checked by the
 * same rules as the AI Assistant's save (QuotationLetterRules), against the
 * letter's own inquiry.
 *
 * @phpstan-import-type LetterData from QuotationLetterRules
 */
class SaveQuotationLetterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return QuotationLetterRules::rules($this->inquiryId());
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return QuotationLetterRules::messages();
    }

    /** @return LetterData */
    public function letter(): array
    {
        return QuotationLetterRules::normalize($this->validated());
    }

    private function inquiryId(): int
    {
        $letter = $this->route('letter');

        return $letter instanceof QuotationLetter ? $letter->inquiry_id : 0;
    }
}
