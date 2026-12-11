<?php

namespace App\Services\Assistant\Tools;

use App\Models\AssistantConversation;
use App\Models\User;
use App\Services\QuotationLetter\QuotationLetterService;

/**
 * Reads a quotation letter as it is now: by its id, or the newest one for a
 * project. Always read before changing one, as the person may have edited it
 * on its page since.
 */
class GetQuotationLetterTool extends QuotationLetterTool
{
    public function name(): string
    {
        return 'get_quotation_letter';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Reads a quotation letter as it is now: the whole letter, its totals and what is still missing. Give its letter_id when you know it; otherwise the newest letter for the project\'s reference. Read it again before every change: the person may have edited it on its page.',
            'inputSchema' => ToolInput::schema([
                // No nullable fields: strict schemas share a small budget of them per request.
                'reference' => ['type' => 'string', 'description' => 'The project\'s reference, like INQ-1048; empty when giving letter_id.'],
                'letter_id' => ['type' => 'integer', 'description' => 'The letter\'s id; 0 for the newest letter of the reference.'],
            ]),
            'strict' => true,
            'eagerInputStreaming' => true,
        ];
    }

    public function label(array $input): string
    {
        $reference = is_string($input['reference'] ?? null) ? strtoupper(trim($input['reference'])) : '';

        return $reference === '' ? 'Opened the quotation letter' : "Opened the quotation letter for {$reference}";
    }

    public function run(User $user, array $input, ?AssistantConversation $conversation = null): ToolResult
    {
        if (! in_array($input['letter_id'] ?? null, [null, 0, '0', ''], true)) {
            $letter = $this->letter($user, $this->letterId($input));
            $asked = 'that id';
        } else {
            $reference = $this->reference($input);
            $asked = $reference;
            $letter = QuotationLetterService::visibleTo($user)
                ->whereHas('inquiry', fn ($inquiry) => $inquiry->whereRaw('upper(inquiries.reference) = ?', [mb_strtoupper($reference)]))
                ->orderByDesc('updated_at')
                ->first();
        }

        if ($letter === null) {
            return new ToolResult(['found' => false, 'message' => "No quotation letter matches {$asked}."]);
        }

        return $this->result($letter, $user, 'This is the letter as it is now.');
    }
}
