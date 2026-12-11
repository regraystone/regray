<?php

namespace App\Services\Assistant\Tools;

use App\Models\AssistantConversation;
use App\Models\QuotationLetter;
use App\Models\User;

/**
 * Drafts a quotation letter from an inquiry: the client's name, the service,
 * the place, its sales handlers and its stones (photos turned to landscape).
 * Prices and Ms./Mr. start blank; the answer lists what is missing.
 */
class CreateQuotationLetterTool extends QuotationLetterTool
{
    public function name(): string
    {
        return 'create_quotation_letter';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Drafts a new quotation letter for one project, by its reference (INQ-1048), from the studio\'s template: the client\'s name, the service as the subject, the city, the assigned sales person, then the technical person, on the By: line, and an area for each project of the inquiry (its photo, a card for each stone with origin, size and thickness, and a price table with a row per stone, plus installation rows for an installed service), then the fees of the cost summary. Regray keeps no prices, so prices start blank, and Ms./Mr. is blank. Returns the whole letter, its letter_id, its totals and what is still missing. Use it once per letter; to change a letter, use get_quotation_letter and save_quotation_letter.',
            'inputSchema' => ToolInput::schema([
                'reference' => ['type' => 'string', 'description' => 'The project\'s reference, like INQ-1048.'],
            ]),
            'strict' => true,
            'eagerInputStreaming' => true,
        ];
    }

    public function label(array $input): string
    {
        $reference = is_string($input['reference'] ?? null) ? strtoupper(trim($input['reference'])) : '';

        return $reference === '' ? 'Drafted a quotation letter' : "Drafted the quotation letter for {$reference}";
    }

    public function run(User $user, array $input, ?AssistantConversation $conversation = null): ToolResult
    {
        $reference = $this->reference($input);
        $inquiry = $this->inquiry($user, $reference);

        if ($inquiry === null || ! $user->can('create', [QuotationLetter::class, $inquiry])) {
            return new ToolResult(['found' => false, 'message' => "No project matches {$reference}."]);
        }

        $letter = $this->letters->draft($user, $inquiry, $conversation);

        return $this->result($letter, $user, 'Drafted. Show the person the card, then ask only for what is missing.');
    }
}
