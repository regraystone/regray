<?php

namespace App\Services\Assistant;

use App\Enums\Permission;
use App\Models\Inquiry;
use App\Models\User;
use App\Services\QuotationLetter\QuotationLetterService;

/**
 * The links under a saved reply, decided again each time it is shown: a
 * source links to its page only when the reader may open that page now. A
 * project they were taken off, or a page their role lost, shows as plain
 * text.
 */
class SourceLinks
{
    /**
     * @param  list<array<string, mixed>>  $sources
     * @return list<array{kind: string, title: string, href: string|null}>
     */
    public function resolve(User $user, array $sources): array
    {
        $references = collect($sources)
            ->where('kind', 'project')
            ->pluck('reference')
            ->filter(fn (mixed $reference): bool => is_string($reference))
            ->unique()
            ->values();

        $openable = $references->isEmpty() || ! $user->canAny([Permission::InquiriesView->value, Permission::QuotationsView->value])
            ? collect()
            : Inquiry::query()->visibleTo($user)->whereIn('reference', $references)->pluck('reference')->flip();

        // A quotation letter's `reference` is its id.
        $letterIds = collect($sources)
            ->where('kind', 'quotation')
            ->pluck('reference')
            ->filter(fn (mixed $reference): bool => is_string($reference) && ctype_digit($reference))
            ->map(fn (string $reference): int => (int) $reference)
            ->unique()
            ->values();

        $letters = $letterIds->isEmpty() || ! $user->can(Permission::InquiriesStatusSales->value)
            ? collect()
            : QuotationLetterService::visibleTo($user)->whereKey($letterIds->all())->pluck('id')->flip();

        return array_map(fn (array $source): array => [
            'kind' => (string) ($source['kind'] ?? 'report'),
            'title' => (string) ($source['title'] ?? ''),
            'href' => match ($source['kind'] ?? null) {
                'report', 'payments' => $user->can(Permission::SalesView->value) ? route('sales.index', absolute: false) : null,
                'schedule' => $user->can(Permission::ScheduleView->value) ? route('schedule.index', absolute: false) : null,
                'backlog' => $user->can(Permission::BacklogView->value) ? route('backlog.index', absolute: false) : null,
                'project' => is_string($source['reference'] ?? null) && $openable->has($source['reference'])
                    ? route('inquiry.show', $source['reference'], absolute: false)
                    : null,
                'quotation' => is_string($source['reference'] ?? null) && ctype_digit($source['reference']) && $letters->has((int) $source['reference'])
                    ? route('assistant.quotations.show', (int) $source['reference'], absolute: false)
                    : null,
                default => null,
            },
        ], $sources);
    }
}
