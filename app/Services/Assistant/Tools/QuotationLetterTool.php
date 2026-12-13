<?php

namespace App\Services\Assistant\Tools;

use App\Enums\Permission;
use App\Models\Inquiry;
use App\Models\QuotationLetter;
use App\Models\User;
use App\Services\QuotationLetter\QuotationLetterService;

/**
 * What the quotation letter lookups share: they are sales' (whoever may move
 * an inquiry's sales status), they find inquiries and letters only within
 * what the person may see, and they answer with the whole letter, its sums
 * and what it still needs, linked as a card under the reply.
 */
abstract class QuotationLetterTool implements AssistantTool
{
    public function __construct(protected readonly QuotationLetterService $letters) {}

    public function availableTo(User $user): bool
    {
        return $user->can(Permission::InquiriesStatusSales->value);
    }

    protected function inquiry(User $user, string $reference): ?Inquiry
    {
        return Inquiry::query()
            ->visibleTo($user)
            ->whereRaw('upper(inquiries.reference) = ?', [mb_strtoupper($reference)])
            ->first();
    }

    protected function letter(User $user, int $id): ?QuotationLetter
    {
        return QuotationLetterService::visibleTo($user)->whereKey($id)->first();
    }

    /** @param array<string, mixed> $input */
    protected function reference(array $input): string
    {
        return ToolInput::text($input, 'reference', 40)
            ?? throw new ToolInputException('`reference` is required, like INQ-1048.');
    }

    /** @param array<string, mixed> $input */
    protected function letterId(array $input): int
    {
        $id = $input['letter_id'] ?? null;

        if (! is_int($id) && ! (is_string($id) && ctype_digit($id))) {
            throw new ToolInputException('`letter_id` must be the number the letter was given.');
        }

        return (int) $id;
    }

    protected function result(QuotationLetter $letter, User $user, string $message): ToolResult
    {
        $letter->loadMissing('inquiry:id,reference,name');

        return new ToolResult(
            data: [
                'found' => true,
                'message' => $message,
                'letter_id' => $letter->id,
                'reference' => $letter->inquiry->reference,
                'project' => $letter->inquiry->name,
                'version' => $letter->version,
                'pdf_ready' => $letter->pdf_path !== null,
                'letter' => $this->letters->data($letter),
                'totals' => $this->letters->totals($letter),
                'missing' => $this->letters->missing($letter),
                // Who `owner_id` may name.
                'owners' => array_map(fn (array $owner): array => ['id' => $owner['id'], 'name' => $owner['name']], $this->letters->ownerOptions()),
            ],
            sources: [self::source($letter, $user)],
        );
    }

    /**
     * The card under the reply: the letter, linked to its editor while the
     * person may open it.
     *
     * @return array{kind: string, title: string, href: string|null, reference: string}
     */
    public static function source(QuotationLetter $letter, User $user): array
    {
        return [
            'kind' => 'quotation',
            'title' => "Quotation letter · {$letter->inquiry->reference} · v{$letter->version}",
            'reference' => (string) $letter->id,
            'href' => $user->can('view', $letter) ? route('assistant.quotations.show', $letter, absolute: false) : null,
        ];
    }
}
