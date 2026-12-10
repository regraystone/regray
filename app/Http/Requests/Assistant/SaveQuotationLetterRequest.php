<?php

namespace App\Http\Requests\Assistant;

use App\Services\QuotationLetter\QuotationLetterRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The letter editor's save and preview: the whole letter, checked by the
 * same rules as the AI Assistant's save (QuotationLetterRules).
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
        return QuotationLetterRules::rules();
    }

    /** @return LetterData */
    public function letter(): array
    {
        return QuotationLetterRules::normalize($this->validated());
    }
}
