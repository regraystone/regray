<?php

namespace App\Services\QuotationLetter;

use App\Enums\DeliveryMethod;
use App\Enums\Role;
use App\Models\AssistantConversation;
use App\Models\Inquiry;
use App\Models\InquiryFile;
use App\Models\InquiryHandler;
use App\Models\InquiryProject;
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
 * read) and, for each of its projects, an area: its first photo, a card per
 * stone and a price row per stone (and its installation, where the project
 * is installed). Then the fees the site calls for. Regray keeps no prices,
 * so every price starts blank for the person to give, and Ms./Mr. stays
 * blank until they say which (missing() lists what is left).
 *
 * @phpstan-import-type LetterData from QuotationLetterRules
 * @phpstan-import-type AreaData from QuotationLetterRules
 * @phpstan-import-type FeeData from QuotationLetterRules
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
            'clientRecord:id,full_name', 'client:id,name',
            'projects.service:id,name,fulfillment', 'projects.application:id,name',
            'projects.stones.stone:id,name,origin,thumbnail_path',
            'projects.attachments',
        ]);

        $name = trim($inquiry->clientRecord->full_name ?? $inquiry->client->name ?? '');
        $address = $inquiry->address();

        return [
            'to_name' => $name,
            'title' => null,
            'first_name' => explode(' ', $name)[0],
            'subject' => 'Quotation for '.($inquiry->serviceLabel() ?? $inquiry->name),
            'letter_date' => now(ScheduleService::timezone())->format('Y-m-d'),
            'location' => $address === null
                ? ($inquiry->name ?: 'To be confirmed')
                : implode(', ', array_filter([$address->cityName, $address->provinceName])),
            'opening_message' => 'Thank you for the opportunity to present our proposal for the '.mb_strtolower($this->services($inquiry)).'. We approach every project with a flexible, adaptable and client-focused mindset, ensuring that each solution is tailored to meet your specific needs. Our team has carefully developed this proposal to offer the best possible value in the market, combining competitive pricing with the superior quality, craftsmanship and refined aesthetics that define our products and services.',
            'prepared_by' => $this->assignedNames($inquiry),
            ...$this->defaultOwner(),
            'areas' => array_values($inquiry->projects->map(fn (InquiryProject $project): array => $this->area($project))->all()),
            'fees' => $this->fees($inquiry),
        ];
    }

    /**
     * One project as an area of the letter: named after it, with its first
     * photo, a card per stone it names (once each) and a price row per stone
     * row, plus its installation where the project is installed.
     *
     * @return AreaData
     */
    private function area(InquiryProject $project): array
    {
        $rows = $project->stones->filter(fn (InquiryStone $row): bool => $row->stone !== null)->values();
        $items = [];

        foreach ($rows as $row) {
            $items[] = $this->item('stone', $row->stone->name ?? '', $row->quantity ?? 1, 'pc');

            if ($project->isInstalled()) {
                $items[] = $this->item('installation', 'Installation & Fabrication', $row->quantity ?? 1, 'pc');
            }
        }

        $photo = $project->attachments->first(fn (InquiryFile $file): bool => str_starts_with($file->mime_type, 'image/'));

        return [
            'project_id' => $project->id,
            'name' => $project->name,
            'photo_file_id' => $photo?->id,
            'photo_path' => null,
            'stones' => array_values($rows->unique('stone_id')->take(config()->integer('quotation-letters.limits.stones'))->map(fn (InquiryStone $row): array => [
                'stone_id' => $row->stone_id,
                'name' => $row->stone->name ?? '',
                'origin' => $row->stone?->origin,
                'size' => $row->slabSizeLabel(),
                'thickness' => $row->thicknessLabel(),
            ])->all()),
            'items' => $items,
        ];
    }

    /**
     * The fees the site calls for: delivery where anything is delivered or
     * installed (with the city's drop-off note), crating, and the installers'
     * mobilization and lodging where a project is installed. Amounts start
     * blank.
     *
     * @return list<FeeData>
     */
    private function fees(Inquiry $inquiry): array
    {
        $installed = $inquiry->projects->contains(fn (InquiryProject $project): bool => $project->isInstalled());
        $city = $inquiry->address()?->cityName;
        $fees = [];

        if ($installed || $inquiry->delivery_method === DeliveryMethod::Delivery) {
            $fees[] = ['label' => 'Delivery Fee', 'note' => $city === null ? null : "{$city} – Dropoff Area only", 'amount' => null, 'text' => null];
        }

        $fees[] = ['label' => 'Crating Fee', 'note' => null, 'amount' => null, 'text' => null];

        if ($installed) {
            $fees[] = ['label' => 'Mobilization and Lodging Fee', 'note' => null, 'amount' => null, 'text' => null];
        }

        return $fees;
    }

    /** "supply and installation of natural stone" for the opening message: the projects' services, each once. */
    private function services(Inquiry $inquiry): string
    {
        $names = $inquiry->projects
            ->map(fn (InquiryProject $project): ?string => $project->service?->name)
            ->filter()
            ->unique()
            ->values()
            ->all();

        return match (count($names)) {
            0 => 'natural stone',
            1 => $names[0],
            default => implode(', ', array_slice($names, 0, -1)).' and '.end($names),
        };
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

        // Until all three are given, the contact sentence says "contact us".
        if ($data['owner'] === null) {
            $missing[] = 'The owner who signs it (under BEST REGARDS)';
        } else {
            if ($data['owner_landline'] === null) {
                $missing[] = "The landline for {$data['owner']['name']} (the contact sentence)";
            }

            if (blank($data['owner']['cellular'])) {
                $missing[] = "{$data['owner']['name']}'s cellular number (on their account)";
            }
        }

        if ($data['areas'] === []) {
            $missing[] = 'The projects (no price tables yet)';
        }

        foreach ($data['areas'] as $area) {
            if ($area['stones'] === []) {
                $missing[] = "The stones for {$area['name']} (no stone cards yet)";
            }

            foreach ($area['items'] as $row => $item) {
                if ($item['unit_price'] === null && $item['discounted_price'] === null) {
                    $missing[] = sprintf('A price for %s (%s, row %d)', $item['description'], $area['name'], $row + 1);
                }
            }
        }

        foreach ($data['fees'] as $fee) {
            if ($fee['amount'] === null && $fee['text'] === null) {
                $missing[] = "The {$fee['label']} (an amount, or a word such as FREE)";
            }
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
        $owner = QuotationLetterRules::owner($data['owner_id']);

        DB::transaction(function () use ($letter, $data, $owner): void {
            $letter->fill([
                'to_name' => $data['to_name'],
                'title' => $data['title'],
                'first_name' => $data['first_name'],
                'subject' => $data['subject'],
                'letter_date' => $data['letter_date'],
                'location' => $data['location'],
                'opening_message' => $data['opening_message'],
                // The owner's details as their account has them now, whatever `owner` was sent.
                'owner_id' => $data['owner_id'],
                'owner_name' => $owner['name'] ?? null,
                'owner_cellular' => $owner['cellular'] ?? null,
                'owner_email' => $owner['email'] ?? null,
                'owner_landline' => $data['owner_landline'],
            ]);
            $letter->version = $letter->version + 1;
            $letter->save();

            // An area's stones and items go with it (cascade).
            $letter->preparers()->delete();
            $letter->areas()->delete();
            $letter->fees()->delete();

            foreach ($data['prepared_by'] as $position => $name) {
                $letter->preparers()->create(['position' => $position, 'name' => $name]);
            }

            foreach ($data['areas'] as $position => $area) {
                $row = $letter->areas()->create([
                    'position' => $position,
                    'inquiry_project_id' => $area['project_id'],
                    'name' => $area['name'],
                    'photo_file_id' => $area['photo_file_id'],
                    'photo_path' => $area['photo_path'],
                ]);

                foreach ($area['stones'] as $stonePosition => $stone) {
                    $row->stones()->create(['position' => $stonePosition, ...$stone]);
                }

                foreach ($area['items'] as $itemPosition => $item) {
                    $row->items()->create(['position' => $itemPosition, ...$item]);
                }
            }

            foreach ($data['fees'] as $position => $fee) {
                $letter->fees()->create(['position' => $position, ...$fee]);
            }

            // In the transaction: a letter whose PDF cannot be written is not saved.
            $letter->unsetRelation('preparers')->unsetRelation('areas')->unsetRelation('fees');
            $this->renderer->render($letter);
        });

        return $letter;
    }

    /**
     * The owner a new letter names: the studio's one active owner, or none
     * until someone chooses when there are several. Their landline is the one
     * their last letter gave, for the person to keep or change.
     *
     * @return array{owner_id: int|null, owner_landline: string|null, owner: array{name: string, cellular: string|null, email: string}|null}
     */
    private function defaultOwner(): array
    {
        $owners = QuotationLetterRules::owners()->limit(2)->pluck('users.id');
        $id = $owners->count() === 1 ? (int) $owners->first() : null;

        return ['owner_id' => $id, 'owner_landline' => QuotationLetterRules::lastLandline($id), 'owner' => QuotationLetterRules::owner($id)];
    }

    /**
     * The owners a letter may name, for the editor's list: each with the
     * cellular number and email the letter would print, and the landline
     * their last letter gave (to start from when they are chosen).
     *
     * @return list<array{id: int, name: string, cellularNumber: string|null, email: string, lastLandline: string|null}>
     */
    public function ownerOptions(): array
    {
        return array_values(QuotationLetterRules::owners()
            ->orderBy('name')
            ->get(['users.id', 'name', 'email', 'cellular_number'])
            ->map(fn (User $owner): array => [
                'id' => $owner->id,
                'name' => $owner->name,
                'cellularNumber' => $owner->cellular_number,
                'email' => $owner->email,
                'lastLandline' => QuotationLetterRules::lastLandline($owner->id),
            ])
            ->all());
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
