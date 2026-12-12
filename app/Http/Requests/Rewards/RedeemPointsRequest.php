<?php

namespace App\Http\Requests\Rewards;

use App\Enums\RewardKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A client asking to redeem points, from the Redeem dialog on Rewards. */
class RedeemPointsRequest extends FormRequest
{
    /** The route middleware decides access before this request is resolved. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'reward' => ['required', Rule::enum(RewardKind::class)],
            'points' => ['required', 'integer', 'min:1', 'max:100000000'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reward.required' => 'Choose a reward.',
            'points.required' => 'Enter the points to redeem.',
        ];
    }
}
