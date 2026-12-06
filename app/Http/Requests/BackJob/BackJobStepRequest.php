<?php

namespace App\Http\Requests\BackJob;

use App\Enums\BackJobProcessStatus;
use App\Enums\BackJobScope;
use App\Services\BackJobStatusRules;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Every other back-job step, each reading the fields it needs: a cancel's
 * reason, a scope, a hand-off note, a visit's times, a decision's note, a
 * process move. Which fields are required is the route's (`step` default).
 */
class BackJobStepRequest extends FormRequest
{
    /** The route middleware and BackJobPolicy decide access. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $note = ['string', 'max:'.BackJobStatusRules::NOTE_MAX_LENGTH];

        return match ($this->route()?->defaults['step'] ?? null) {
            'cancel' => ['reason' => ['required', ...$note]],
            'scope' => ['scope' => ['required', Rule::in(BackJobScope::values())], 'note' => ['nullable', ...$note]],
            'propose' => [
                'startsAt' => ['required', 'date'],
                'endsAt' => ['nullable', 'date'],
                'note' => ['nullable', ...$note],
            ],
            'process' => ['to' => ['required', Rule::in(BackJobProcessStatus::values())], 'note' => ['required', ...$note]],
            default => ['note' => ['nullable', ...$note]],
        };
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.required' => 'Say why the back job is cancelled.',
            'scope.required' => 'Choose in scope or out of scope.',
            'startsAt.required' => 'Choose when the visit starts.',
            'note.required' => 'Add a note on what changed.',
        ];
    }

    public function text(string $key): ?string
    {
        $value = $this->validated($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public function scope(): BackJobScope
    {
        return BackJobScope::from((string) $this->validated('scope'));
    }

    public function processTo(): BackJobProcessStatus
    {
        return BackJobProcessStatus::from((string) $this->validated('to'));
    }

    public function time(string $key): ?CarbonImmutable
    {
        $value = $this->validated($key);

        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value) : null;
    }
}
