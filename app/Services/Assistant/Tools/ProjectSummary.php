<?php

namespace App\Services\Assistant\Tools;

use App\Enums\InquiryStatus;
use App\Enums\Permission;
use App\Models\Inquiry;
use App\Models\User;
use Carbon\CarbonImmutable;

/** How the project lookups word an inquiry, and link to it. */
final class ProjectSummary
{
    /**
     * One line of a list: what it is, for whom, where, when it started and
     * where it stands. Needs `display_status` selected and its client and
     * service loaded.
     *
     * @return array<string, mixed>
     */
    public static function row(Inquiry $inquiry): array
    {
        return [
            'reference' => $inquiry->reference,
            'project' => $inquiry->name,
            // Every project it holds, when there is more than the one it is named after.
            ...($inquiry->projects->count() > 1 ? ['projects' => array_values($inquiry->projects->pluck('name')->all())] : []),
            'client' => self::client($inquiry),
            'service' => $inquiry->serviceLabel(),
            'city' => $inquiry->placeLabel(),
            'started' => ToolInput::day(CarbonImmutable::instance($inquiry->created_at)),
            'status' => self::status($inquiry)?->label(),
            'quotedTotal' => $inquiry->quoted_total,
            'contractTotal' => $inquiry->contract_total,
        ];
    }

    public static function client(Inquiry $inquiry): ?string
    {
        return $inquiry->clientRecord->full_name ?? $inquiry->client->name ?? null;
    }

    public static function status(Inquiry $inquiry): ?InquiryStatus
    {
        $value = $inquiry->getAttribute('display_status');

        return is_string($value) ? InquiryStatus::tryFrom($value) : null;
    }

    /**
     * A source for the reply: the inquiry, linked when the person may open
     * the inquiry page.
     *
     * @return array{kind: string, title: string, href: string|null, reference: string}
     */
    public static function source(Inquiry $inquiry, User $user): array
    {
        return [
            'kind' => 'project',
            'title' => "{$inquiry->reference} · {$inquiry->name}",
            'reference' => $inquiry->reference,
            'href' => $user->canAny([Permission::InquiriesView->value, Permission::QuotationsView->value])
                ? route('inquiry.show', $inquiry->reference, absolute: false)
                : null,
        ];
    }

    /** `%` and `_` in a search, taken literally. */
    public static function like(string $text): string
    {
        return '%'.addcslashes($text, '%_\\').'%';
    }
}
