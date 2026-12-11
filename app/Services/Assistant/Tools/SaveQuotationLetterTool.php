<?php

namespace App\Services\Assistant\Tools;

use App\Models\AssistantConversation;
use App\Models\User;
use App\Services\QuotationLetter\QuotationLetterRules;
use Illuminate\Validation\ValidationException;

/**
 * Saves a quotation letter with the person's changes: the whole letter comes
 * back, checked by the same rules as its page's form, and becomes a new
 * version (its PDF written again).
 */
class SaveQuotationLetterTool extends QuotationLetterTool
{
    public function name(): string
    {
        return 'save_quotation_letter';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Saves changes to a quotation letter: send the whole letter as get_quotation_letter or create_quotation_letter returned it, with only the changes the person asked for. Lines left out are removed. Totals are worked out by Regray; never send them. Returns the saved letter, its new version and what is still missing.',
            'inputSchema' => ToolInput::schema([
                'letter_id' => ['type' => 'integer', 'description' => 'The letter\'s id.'],
                'letter' => QuotationLetterRules::schema(),
            ]),
            // Not strict: the API caps nullable and anyOf fields across a request's
            // strict schemas, and the letter has many. QuotationLetterRules checks
            // it here instead, and a bad one goes back to the model to correct.
            'strict' => false,
            'eagerInputStreaming' => true,
        ];
    }

    public function label(array $input): string
    {
        return 'Updated the quotation letter';
    }

    public function run(User $user, array $input, ?AssistantConversation $conversation = null): ToolResult
    {
        $letter = $this->letter($user, $this->letterId($input));

        if ($letter === null || ! $user->can('update', $letter)) {
            return new ToolResult(['found' => false, 'message' => 'No quotation letter matches that id.']);
        }

        if (! is_array($input['letter'] ?? null)) {
            throw new ToolInputException('`letter` must be the whole letter.');
        }

        try {
            $data = QuotationLetterRules::validate($input['letter'], $letter->inquiry_id);
        } catch (ValidationException $e) {
            throw new ToolInputException('The letter was not saved: '.implode(' ', array_slice($e->validator->errors()->all(), 0, 8)));
        }

        $letter = $this->letters->save($letter, $data);

        return $this->result($letter, $user, 'Saved.');
    }
}
