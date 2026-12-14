<?php

namespace App\Http\Requests\Payments;

use App\Enums\OnlinePaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A client paying online: how (`method`), and either the payment request
 * they are paying (`paymentRequestId`) or an amount in pesos toward the
 * balance (`amount`). The amount charged is always the server's
 * (OnlinePaymentService).
 */
class StartOnlinePaymentRequest extends FormRequest
{
    /** OnlinePaymentRules::canPay() decides access, in the controller. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'method' => ['required', Rule::enum(OnlinePaymentMethod::class)],
            'paymentRequestId' => ['nullable', 'integer'],
            'amount' => ['required_without:paymentRequestId', 'nullable', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'method.required' => 'Choose how to pay.',
            'method.enum' => 'Choose how to pay.',
            'amount.required_without' => 'Enter how much to pay.',
            'amount.decimal' => 'Enter the amount in pesos, with up to two decimals.',
        ];
    }

    public function paymentMethod(): OnlinePaymentMethod
    {
        return OnlinePaymentMethod::from((string) $this->validated('method'));
    }

    public function paymentRequestId(): ?int
    {
        $id = $this->validated('paymentRequestId');

        return $id === null ? null : (int) $id;
    }

    public function amountCentavos(): ?int
    {
        $amount = $this->validated('amount');

        return $amount === null ? null : (int) round((float) $amount * 100);
    }
}
