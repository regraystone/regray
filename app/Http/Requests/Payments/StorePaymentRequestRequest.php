<?php

namespace App\Http\Requests\Payments;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A payment request accounting sends: the amount in pesos (up to two
 * decimals), what it is for ("50% down payment") and an optional note for
 * the client. Whether it can be asked for now is PaymentRequestService's.
 */
class StorePaymentRequestRequest extends FormRequest
{
    /** The route middleware and InquiryPolicy::requestPayment() decide access. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'label' => ['required', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'amount.required' => 'Enter the amount to request.',
            'amount.decimal' => 'Enter the amount in pesos, with up to two decimals.',
            'amount.gt' => 'Enter an amount above 0.',
            'label.required' => 'Say what this payment is for, such as "50% down payment".',
        ];
    }

    public function amountCentavos(): int
    {
        return (int) round((float) $this->validated('amount') * 100);
    }

    public function label(): string
    {
        return (string) $this->validated('label');
    }

    public function note(): ?string
    {
        $note = $this->validated('note');

        return is_string($note) ? $note : null;
    }
}
