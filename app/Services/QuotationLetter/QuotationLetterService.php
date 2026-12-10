<?php

namespace App\Services\QuotationLetter;

use App\Enums\Fulfillment;
use App\Enums\Role;
use App\Models\AssistantConversation;
use App\Models\Inquiry;
use App\Models\InquiryHandler;
use App\Models\InquiryStone;
use App\Models\QuotationLetter;
use App\Models\User;
use App\Services\ScheduleService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Drafting a quotation letter from an inquiry and saving changes to it, the
 * one path for the letter editor and the AI Assistant.
 *
 * A draft takes what the inquiry knows: the client's name, the service, the
 * place, who is assigned (sales, then technical, as the template's By: lines
 * read) and its stones. Regray keeps no prices, so every
 * price starts blank for the person to give, and Ms./Mr. stays blank until
 * they say which (missing() lists what is left).
 *
 * @phpstan-import-type LetterData from QuotationLetterRules
 */
class QuotationLetterService
{
    public function __construct(private readonly QuotationLetterRenderer $renderer) {}

    /**
     * The letters `$user` may open: those on inquiries they see, for whoever
     * may move sales (QuotationLetterPolicy).
     *
     * @return Builder<QuotationLetter>
     */
    public static function visibleTo(User $user): Builder
    {
        return QuotationLetter::query()->whereHas('inquiry', fn (Builder $inquiry) => $inquiry->visibleTo($user));
    }

    public function draft(User $user, Inquiry $inquiry, ?AssistantConversation $conversation = null): QuotationLetter
    {
        $letter = new QuotationLetter;
        $letter->forceFill([
            'inquiry_id' => $inquiry->id,
            'created_by' => $user->id,
            'assistant_conversation_id' => $conversation?->id,
        ]);

        return $this->write($letter, $this->defaults($inquiry));
    }

    /** @param LetterData $data */
    public function save(QuotationLetter $letter, array $data): QuotationLetter
    {
        return $this->write($letter, $data);
    }

    /**
     * What the inquiry gives a new letter.
     *
     * @return LetterData
     */
    public function defaults(Inquiry $inquiry): array
    {
        $inquiry->loadMissing([
            'clientRecord:id,full_name', 'client:id,name', 'service:id,name,fulfillment', 'application:id,name',
            'stones.stone:id,name,origin,thumbnail_path',
        ]);

        $name = trim($inquiry->clientRecord->full_name ?? $inquiry->client->name ?? '');
        $address = $inquiry->address();
        $installs = $inquiry->service?->fulfillment === Fulfillment::Installed;
        $rows = $inquiry->stones->sortBy('sort_order')->filter(fn (InquiryStone $row): bool => $row->stone !== null)->values();
        $service = $inquiry->service->name ?? 'natural stone';

        $items = [];

        foreach ($rows as $row) {
            $items[] = $this->item('stone', $row->stone->name ?? '', $row->quantity ?? 1, 'slab');

            if ($installs) {
                $items[] = $this->item('installation', 'Installation and fabrication', $row->quantity ?? 1, 'slab');
            }
        }

        return [
            'to_name' => $name,
            'title' => null,
            'first_name' => explode(' ', $name)[0],
            'subject' => $inquiry->serviceLabel() ?? $inquiry->name,
            'letter_date' => now(ScheduleService::timezone())->format('Y-m-d'),
            'location' => $address === null
                ? ($inquiry->name ?: 'To be confirmed')
                : implode(', ', array_filter([$address->cityName, $address->provinceName])),
            'opening_message' => 'Thank you for the opportunity to present our proposal for the '.mb_strtolower($service).'. We approach every project with a flexible, adaptable and client-focused mindset, ensuring that each solution is tailored to meet your specific needs. Our team has carefully developed this proposal to offer the best possible value in the market, combining competitive pricing with the superior quality, craftsmanship and refined aesthetics that define our products and services.',
            'prepared_by' => $this->assignedNames($inquiry),
            'stones' => array_values($rows->unique('stone_id')->map(fn (InquiryStone $row): array => [
                'stone_id' => $row->stone_id,
                'name' => $row->stone->name ?? '',
                'origin' => $row->stone?->origin,
                'size' => $row->slabSizeLabel(),
            ])->all()),
            'areas' => $items === [] ? [] : [[
                'name' => mb_strtoupper($inquiry->application->name ?? $service),
                'items' => $items,
            ]],
            'delivery_fee' => null,
            'delivery_is_free' => false,
            'hauling_fee' => null,
        ];
    }

    /**
     * What the letter still needs before it goes to the client, in words.
     * Of a saved letter, or of the editor's unsaved data.
     *
     * @param  QuotationLetter|LetterData  $letter
     * @return list<string>
     */
    public function missing(QuotationLetter|array $letter): array
    {
        $data = $letter instanceof QuotationLetter ? $this->data($letter) : $letter;
        $missing = [];

        if ($data['title'] === null) {
            $missing[] = "Ms. or Mr. for {$data['first_name']}";
        }

        if ($data['prepared_by'] === []) {
            $missing[] = 'Who prepared it (the By: line)';
        }

        if ($data['stones'] === []) {
            $missing[] = 'The stones (no stone cards yet)';
        }

        if ($data['areas'] === []) {
            $missing[] = 'The price table (no areas yet)';
        }

        foreach ($data['areas'] as $area) {
            foreach ($area['items'] as $row => $item) {
                if ($item['unit_price'] === null && $item['discounted_price'] === null) {
                    $missing[] = sprintf('A price for %s (%s, row %d)', $item['description'], $area['name'], $row + 1);
                }
            }
        }

        if (! $data['delivery_is_free'] && $data['delivery_fee'] === null) {
            $missing[] = 'The delivery fee (or FREE)';
        }

        if ($data['hauling_fee'] === null) {
            $missing[] = 'The hauling fee';
        }

        return $missing;
    }

    /**
     * The letter in the shape a save takes (QuotationLetterRules), as the
     * form starts from and the AI Assistant reads it.
     *
     * @return LetterData
     */
    public function data(QuotationLetter $letter): array
    {
        return QuotationLetterRules::fromLetter($letter);
    }

    /**
     * Its sums as the letter prints them: each area's subtotal and the grand
     * total. Of a saved letter, or of the editor's unsaved data.
     *
     * @param  QuotationLetter|LetterData  $letter
     * @return array{areas: list<array{name: string, subtotal: string}>, grand_total: string}
     */
    public function totals(QuotationLetter|array $letter): array
    {
        $data = $letter instanceof QuotationLetter ? $this->data($letter) : $letter;
        $totals = QuotationLetterTotals::of($data);

        return [
            'areas' => array_map(fn (array $area, string $subtotal): array => [
                'name' => $area['name'],
                'subtotal' => $subtotal,
            ], $data['areas'], $totals->areas),
            'grand_total' => $totals->grandTotal,
        ];
    }

    /** @param LetterData $data */
    private function write(QuotationLetter $letter, array $data): QuotationLetter
    {
        DB::transaction(function () use ($letter, $data): void {
            $letter->fill([
                'to_name' => $data['to_name'],
                'title' => $data['title'],
                'first_name' => $data['first_name'],
                'subject' => $data['subject'],
                'letter_date' => $data['letter_date'],
                'location' => $data['location'],
                'opening_message' => $data['opening_message'],
                'delivery_fee' => $data['delivery_is_free'] ? null : $data['delivery_fee'],
                'delivery_is_free' => $data['delivery_is_free'],
                'hauling_fee' => $data['hauling_fee'],
            ]);
            $letter->version = $letter->version + 1;
            $letter->save();

            $letter->preparers()->delete();
            $letter->stones()->delete();
            $letter->areas()->delete();

            foreach ($data['prepared_by'] as $position => $name) {
                $letter->preparers()->create(['position' => $position, 'name' => $name]);
            }

            foreach ($data['stones'] as $position => $stone) {
                $letter->stones()->create(['position' => $position, ...$stone]);
            }

            foreach ($data['areas'] as $position => $area) {
                $row = $letter->areas()->create(['position' => $position, 'name' => $area['name']]);

                foreach ($area['items'] as $itemPosition => $item) {
                    $row->items()->create(['position' => $itemPosition, ...$item]);
                }
            }

            // In the transaction: a letter whose PDF cannot be written is not saved.
            $letter->unsetRelation('preparers')->unsetRelation('stones')->unsetRelation('areas');
            $this->renderer->render($letter);
        });

        return $letter;
    }

    /**
     * The By: line's names: its sales handlers (Inquiry::salesHandlers()),
     * then the technical staff assigned to it, each once.
     *
     * @return list<string>
     */
    private function assignedNames(Inquiry $inquiry): array
    {
        $technical = User::query()
            ->role(Role::Technical->value)
            ->whereIn('users.id', InquiryHandler::query()->where('inquiry_id', $inquiry->id)->select('user_id'))
            ->orderBy('name')
            ->pluck('name');

        return array_values(array_unique([
            ...$inquiry->salesHandlers()->pluck('name')->all(),
            ...$technical->all(),
        ]));
    }

    /** @return array{kind: string, description: string, remarks: null, unit_price: null, discounted_price: null, quantity: string, unit: string} */
    private function item(string $kind, string $description, int $quantity, string $unit): array
    {
        return [
            'kind' => $kind,
            'description' => $description,
            'remarks' => null,
            'unit_price' => null,
            'discounted_price' => null,
            'quantity' => $quantity.'.00',
            'unit' => $unit,
        ];
    }
}
