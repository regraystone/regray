<?php

namespace App\Http\Requests\Inquiry;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The admin replacing one of an inquiry's assigned staff: who leaves
 * (`fromUserId`) and who takes their place (`toUserId`).
 */
class ReassignInquiryStaffRequest extends FormRequest
{
    /** InquiryPolicy::reassignStaff(), asked by InquiryStaffReassignService, decides access: the admin alone. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'fromUserId' => ['required', 'integer'],
            'toUserId' => ['required', 'integer', 'different:fromUserId'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'fromUserId.required' => 'Choose whom to replace.',
            'toUserId.required' => 'Choose who takes their place.',
            'toUserId.different' => 'Choose someone else to take their place.',
        ];
    }

    public function fromUserId(): int
    {
        return (int) $this->validated('fromUserId');
    }

    public function toUserId(): int
    {
        return (int) $this->validated('toUserId');
    }
}
