<?php

namespace App\Http\Requests\Inquiry;

use App\Services\InquiryStatusRules;
use Illuminate\Foundation\Http\FormRequest;

/** The service coordinator to give a closed inquiry (`coordinatorId`). */
class AssignCoordinatorRequest extends FormRequest
{
    /** The route middleware and InquiryPolicy::assignCoordinator() decide access. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            InquiryStatusRules::COORDINATOR => ['required', 'integer'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            InquiryStatusRules::COORDINATOR.'.required' => 'Choose the service coordinator who will look after this client.',
        ];
    }

    public function coordinatorId(): int
    {
        return (int) $this->validated(InquiryStatusRules::COORDINATOR);
    }
}
