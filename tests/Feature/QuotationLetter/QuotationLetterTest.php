<?php

use App\Enums\DocumentType;
use App\Enums\Role;
use App\Models\AssistantConversation;
use App\Models\AssistantSetting;
use App\Models\Inquiry;
use App\Models\InquiryFile;
use App\Models\QuotationLetter;
use App\Models\Stone;
use App\Models\User;
use App\Services\Assistant\AssistantToolbox;
use App\Services\Assistant\Tools\SaveQuotationLetterTool;
use App\Services\Assistant\Tools\ToolInputException;
use App\Services\QuotationLetter\LetterCanvas;
use App\Services\QuotationLetter\QuotationLetterPdf;
use App\Services\QuotationLetter\QuotationLetterService;
use App\Services\QuotationLetter\QuotationLetterTotals;
use App\Services\QuotationLetter\StonePhoto;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Quotation letters: drafted from an inquiry, written as a PDF on the
 * studio's template, and changed through the editor (on the letter itself,
 * previewed unsaved) or the AI Assistant, both checked by the same rules.
 * Prices come only from the person; totals are worked out here.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    seedInquiryCatalog();
    Date::setTestNow(Date::parse('2026-12-10 09:00', 'Asia/Manila'));

    Storage::fake('public');
    Storage::fake('local');
    Storage::fake(config('quotation-letters.disk'));

    $this->sales = User::factory()->role(Role::Sales)->create(['name' => 'Ian Soriano']);
    $client = inquiryClient();
    $client->forceFill(['name' => 'Brie Jureidini Reyes'])->save();
    $this->inquiry = makeInquiry($client, ['service' => 'slab-supply-and-installation'], ['reference' => 'INQ-Q1']);
    $this->technical = User::factory()->role(Role::Technical)->create(['name' => 'Rowell Villafuerte']);
    assignInquiry($this->inquiry, $this->sales, $this->technical);
    // The studio's one owner: a new letter names them.
    $this->owner = User::factory()->role(Role::Owner)->create(['name' => 'Ana Regray', 'email' => 'ana@regraystone.test', 'cellular_number' => '0917 123 4567']);

    // Every stone photo is portrait; the letter's frame is landscape.
    $this->stone = $this->inquiry->stones()->firstOrFail()->stone;
    Storage::disk('public')->put($this->stone->thumbnail_path, UploadedFile::fake()->image('stone.jpg', 600, 976)->getContent());
});

/** Send a message to the AI Assistant and read its whole reply. */
function askAboutQuotation(User $user, string $text, ?int $conversationId = null): TestResponse
{
    $response = test()->actingAs($user)->postJson(route('assistant.messages.store'), ['text' => $text, 'conversation_id' => $conversationId]);
    $response->streamedContent();

    return $response;
}

/** The letter as the form would send it back, with `$change` applied. */
function quotationData(QuotationLetter $letter, ?Closure $change = null): array
{
    $data = app(QuotationLetterService::class)->data($letter->fresh());

    return $change === null ? $data : $change($data);
}

/**
 * The text a PDF of ours writes, a line per string: FPDF writes each as
 * "(…) Tj" in its page streams, compressed, in Windows-1252.
 */
function quotationPdfText(string $pdf): string
{
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);
    $lines = [];

    foreach ($streams[1] as $stream) {
        $content = @gzuncompress($stream);

        if ($content === false) {
            continue;
        }

        preg_match_all('/\(((?:\\\\.|[^\\\\)])*)\)\s*Tj/s', $content, $strings);

        foreach ($strings[1] as $string) {
            $string = preg_replace_callback('/\\\\(.)/s', fn (array $m): string => $m[1] === 'r' ? "\r" : $m[1], $string);
            $lines[] = mb_convert_encoding((string) $string, 'UTF-8', 'Windows-1252');
        }
    }

    return implode("\n", $lines);
}

/** The saved letter's PDF. */
function quotationPdf(QuotationLetter $letter): string
{
    return (string) Storage::disk(config('quotation-letters.disk'))->get($letter->pdf_path);
}

/** Prices for the draft's two rows (the stone discounted, the installation as one lot) and its three fees. */
function pricedQuotation(QuotationLetter $letter): array
{
    return quotationData($letter, function (array $data): array {
        $data['title'] = 'Ms.';
        $data['owner_landline'] = '(02) 8123 4567';
        $data['areas'][0]['items'][0] = [...$data['areas'][0]['items'][0], 'unit_price' => '200000', 'discounted_price' => '170000', 'quantity' => '2', 'remarks' => 'Bookmatched'];
        $data['areas'][0]['items'][1] = [...$data['areas'][0]['items'][1], 'discounted_price' => '25000'];
        $data['fees'] = [
            quotationFee('Delivery Fee', text: 'FREE', note: 'Makati – Dropoff Area only'),
            quotationFee('Crating Fee', amount: '10000'),
            quotationFee('Mobilization and Lodging Fee', text: 'Client Expense'),
        ];

        return $data;
    });
}

/** A fee row as the letter holds it. */
function quotationFee(string $label, ?string $amount = null, ?string $text = null, ?string $note = null): array
{
    return ['label' => $label, 'note' => $note, 'amount' => $amount, 'text' => $text];
}

/** An image the client attached to a project of `$inquiry`, stored on the private disk. */
function projectPhoto(Inquiry $inquiry, int $projectId, string $name = 'kitchen.jpg'): InquiryFile
{
    $path = "inquiries/{$inquiry->reference}/".Str::uuid()->toString().'.jpg';
    Storage::disk('local')->put($path, UploadedFile::fake()->image($name, 800, 600)->getContent());

    return $inquiry->files()->create([
        'document_type' => DocumentType::ClientAttachment,
        'inquiry_project_id' => $projectId,
        'disk' => 'local',
        'path' => $path,
        'stored_name' => basename($path),
        'original_name' => $name,
        'mime_type' => 'image/jpeg',
        'size_bytes' => 2048,
    ]);
}

it('drafts a letter from the inquiry, with blank prices and no Ms. or Mr.', function (): void {
    $letter = app(QuotationLetterService::class)->draft($this->sales, $this->inquiry);
    $data = quotationData($letter);
    $row = $this->inquiry->stones()->firstOrFail();

    expect($data['to_name'])->toBe('Brie Jureidini Reyes')
        ->and($data['first_name'])->toBe('Brie')
        ->and($data['title'])->toBeNull()
        ->and($data['subject'])->toBe('Quotation for '.$this->inquiry->load('projects.service', 'projects.application')->serviceLabel())
        ->and($data['letter_date'])->toBe('2026-12-10')
        // The template's By: lines: the assigned sales person, then the technical person.
        ->and($data['prepared_by'])->toBe(['Ian Soriano', 'Rowell Villafuerte'])
        ->and($data['areas'])->toHaveCount(1)
        ->and($data['areas'][0]['project_id'])->toBe($this->inquiry->projects()->value('id'))
        ->and($data['areas'][0]['name'])->toBe($this->inquiry->name)
        // No photo was attached, so none is chosen.
        ->and($data['areas'][0]['photo_file_id'])->toBeNull()
        ->and($data['areas'][0]['stones'])->toBe([[
            'stone_id' => $this->stone->id,
            'name' => $this->stone->name,
            'origin' => $this->stone->origin,
            'size' => $row->slabSizeLabel(),
            'thickness' => $row->thicknessLabel(),
        ]])
        // Installed: delivered there, crated, and the installers' stay.
        ->and(array_column($data['fees'], 'label'))->toBe(['Delivery Fee', 'Crating Fee', 'Mobilization and Lodging Fee'])
        ->and($data['fees'][0]['note'])->toBe($this->inquiry->address()->cityName.' – Dropoff Area only')
        ->and(array_column($data['areas'][0]['items'], 'kind'))->toBe(['stone', 'installation'])
        ->and(array_column($data['areas'][0]['items'], 'unit_price'))->toBe([null, null])
        ->and($letter->version)->toBe(1)
        ->and($letter->created_by)->toBe($this->sales->id);

    expect(app(QuotationLetterService::class)->missing($letter))
        ->toContain('Ms. or Mr. for Brie', "A price for {$this->stone->name} ({$data['areas'][0]['name']}, row 1)", 'The Delivery Fee (an amount, or a word such as FREE)', 'The Crating Fee (an amount, or a word such as FREE)');

    Storage::disk(config('quotation-letters.disk'))->assertExists($letter->pdf_path);
    expect(quotationPdf($letter))->toStartWith('%PDF-');
});

it('writes the letter on the template: every value in, no placeholder, and the photo turned to landscape', function (): void {
    $service = app(QuotationLetterService::class);
    $draft = $service->draft($this->sales, $this->inquiry);
    $letter = $service->save($draft, pricedQuotation($draft));
    $pdf = quotationPdf($letter);
    $text = quotationPdfText($pdf);

    expect($text)->toContain('Brie Jureidini Reyes', 'Dear ', 'Ms. ', 'Brie', 'December 10, 2026', 'Ian Soriano', 'Rowell Villafuerte', 'SCOPE OF THE PROJECT', $this->stone->name, '(Bookmatched)', '200,000.00', '170,000.00', '340,000.00', '25,000.00', '365,000.00', 'COST SUMMARY', 'AREA OF INSTALLATION', 'Delivery Fee', '(Makati – Dropoff Area only)', '(FREE)', 'Crating Fee', '10,000.00', '(Client Expense)', 'TOTAL PRICE', '375,000.00', 'BRIE JUREIDINI REYES', 'ANA REGRAY', 'contact our landline no. (02) 8123 4567', 'ana@regraystone.test')
        ->and($text)->not->toContain('[', 'Position', 'contact us.');

    // The portrait photo, turned and cut to the card's landscape frame.
    [$width, $height] = getimagesize((string) app(StonePhoto::class)->file($this->stone->thumbnail_path));
    expect($width)->toBeGreaterThan($height)
        ->and($pdf)->toContain("/Width {$width}", "/Height {$height}");
});

it('keeps the template\'s full contact sentence for when the owner\'s details are there', function (): void {
    expect(QuotationLetterPdf::contactSentence('8123 4567', '0917 123 4567', 'ian@regraystone.test'))
        ->toContain('contact our landline no. 8123 4567, cellular number 0917 123 4567 or email address ian@regraystone.test.')
        ->and(QuotationLetterPdf::contactSentence('8123 4567', null, null))->toContain('please feel free to contact us.');
});

it('names the owner: their name, cellular number and email copied from their account, and the landline typed', function (): void {
    $service = app(QuotationLetterService::class);
    $draft = $service->draft($this->sales, $this->inquiry);

    // The one owner, by default; the landline is still to give.
    expect($draft->owner_id)->toBe($this->owner->id)
        ->and($service->missing($draft))->toContain('The landline for Ana Regray (the contact sentence)');

    $letter = $service->save($draft, pricedQuotation($draft));
    expect($letter->only(['owner_name', 'owner_cellular', 'owner_email', 'owner_landline']))->toBe([
        'owner_name' => 'Ana Regray',
        'owner_cellular' => '0917 123 4567',
        'owner_email' => 'ana@regraystone.test',
        'owner_landline' => '(02) 8123 4567',
    ]);

    // A later change to the account leaves the saved letter as it was.
    $this->owner->forceFill(['cellular_number' => '0999 000 0000'])->save();
    expect($service->data($letter->fresh())['owner']['cellular'])->toBe('0917 123 4567');

    // Without a cellular number, the sentence says "contact us", and what is missing says why.
    $second = User::factory()->role(Role::Owner)->create(['name' => 'Ben Regray']);
    $saved = $service->save($letter, quotationData($letter, fn (array $data): array => [...$data, 'owner_id' => $second->id]));
    expect($saved->owner_name)->toBe('Ben Regray')
        ->and($service->missing($saved))->toContain("Ben Regray's cellular number (on their account)")
        ->and(quotationPdfText(quotationPdf($saved)))->toContain('BEN REGRAY', 'contact us.');

    // With two owners, a new letter waits for someone to choose.
    expect($service->draft($this->sales, $this->inquiry)->owner_id)->toBeNull();
});

it('starts a new letter, or a newly chosen owner, from the landline the owner\'s last letter gave', function (): void {
    $service = app(QuotationLetterService::class);
    $first = $service->draft($this->sales, $this->inquiry);
    expect($first->owner_landline)->toBeNull();

    $service->save($first, quotationData($first, fn (array $data): array => [...$data, 'owner_landline' => '(02) 8555 0100']));

    expect($service->draft($this->sales, $this->inquiry)->owner_landline)->toBe('(02) 8555 0100')
        ->and($service->ownerOptions()[0]['lastLandline'])->toBe('(02) 8555 0100');
});

it('takes only an active owner as the letter\'s owner, and a landline of phone characters', function (): void {
    $letter = app(QuotationLetterService::class)->draft($this->sales, $this->inquiry);
    $archived = User::factory()->role(Role::Owner)->create();
    $archived->forceFill(['archived_at' => now()])->save();

    foreach ([$this->sales->id, $archived->id, 999999] as $id) {
        $this->actingAs($this->sales)
            ->put(route('assistant.quotations.update', $letter), quotationData($letter, fn (array $data): array => [...$data, 'owner_id' => $id]))
            ->assertSessionHasErrors(['owner_id' => 'Choose one of the studio\'s owners.']);
    }

    $this->actingAs($this->sales)
        ->put(route('assistant.quotations.update', $letter), quotationData($letter, fn (array $data): array => [...$data, 'owner_landline' => 'call me']))
        ->assertSessionHasErrors('owner_landline');

    expect($letter->fresh()->version)->toBe(1);
});

it('lists the owners for the editor and the assistant, and lets the assistant set the landline', function (): void {
    $letter = app(QuotationLetterService::class)->draft($this->sales, $this->inquiry);

    $this->actingAs($this->sales)
        ->get(route('assistant.quotations.show', $letter))
        ->assertInertia(fn (Assert $page) => $page
            ->where('ownerOptions', [['id' => $this->owner->id, 'name' => 'Ana Regray', 'cellularNumber' => '0917 123 4567', 'email' => 'ana@regraystone.test', 'lastLandline' => null]])
            ->where('letter.data.owner.name', 'Ana Regray'));

    $result = app(SaveQuotationLetterTool::class)->run($this->sales, ['letter_id' => $letter->id, 'letter' => [...quotationData($letter), 'owner_landline' => '8123 4567']]);

    expect($result->data['owners'])->toBe([['id' => $this->owner->id, 'name' => 'Ana Regray']])
        ->and($result->data['letter']['owner_landline'])->toBe('8123 4567')
        ->and($letter->fresh()->owner_landline)->toBe('8123 4567');
});

it('writes any text as it is typed: ampersands, brackets, parentheses and ñ', function (): void {
    $service = app(QuotationLetterService::class);
    $draft = $service->draft($this->sales, $this->inquiry);
    $letter = $service->save($draft, quotationData($draft, function (array $data): array {
        $data['to_name'] = 'Peñaranda & Co (Holdings) <Main>';
        $data['opening_message'] = 'See ${grand_total} \\ (twice).';

        return $data;
    }));

    expect(quotationPdfText(quotationPdf($letter)))->toContain('Peñaranda & Co (Holdings) <Main>', 'See ${grand_total} \\ (twice).', 'PEÑARANDA & CO (HOLDINGS) <MAIN>');
});

it('writes on the template\'s three pages, and runs the stones and tables onto more when they need it', function (): void {
    expect((new LetterCanvas)->setSourceFile(config('quotation-letters.template')))->toBe(3);

    $service = app(QuotationLetterService::class);
    $data = $service->data($service->draft($this->sales, $this->inquiry));
    $data['areas'][0]['items'] = array_fill(0, 30, $data['areas'][0]['items'][0]);
    $built = app(QuotationLetterPdf::class)->build($data);
    $rows = collect($built['fields'])->where('kind', 'item');

    expect($built['pages'])->toBeGreaterThan(3)
        ->and($rows)->toHaveCount(30)
        ->and($rows->pluck('page')->unique()->values()->all())->toBe([1, 2])
        // Each part of the table on its page.
        ->and(collect($built['fields'])->where('kind', 'area')->pluck('page')->all())->toBe([1, 2]);
});

it('works out the totals from the items: the discounted price, else the unit price, times the quantity', function (): void {
    $service = app(QuotationLetterService::class);
    $letter = $service->draft($this->sales, $this->inquiry);
    $letter = $service->save($letter, quotationData($letter, function (array $data): array {
        $data['areas'][0]['items'][0] = [...$data['areas'][0]['items'][0], 'unit_price' => '1000.50', 'quantity' => '3'];
        $data['areas'][0]['items'][1] = [...$data['areas'][0]['items'][1], 'unit_price' => '500', 'discounted_price' => '450', 'quantity' => '1.5'];
        $data['areas'][] = ['project_id' => null, 'name' => 'Powder room', 'photo_file_id' => null, 'photo_path' => null, 'stones' => [], 'items' => [['kind' => 'other', 'description' => 'Sink cut-out', 'remarks' => null, 'unit_price' => null, 'discounted_price' => null, 'quantity' => '1', 'unit' => 'lot']]];
        // A word adds nothing; amounts add.
        $data['fees'] = [quotationFee('Delivery Fee', amount: '2500'), quotationFee('Hauling Fee', amount: '0'), quotationFee('Mobilization and Lodging Fee', text: 'Client Expense')];

        return $data;
    }));

    $totals = QuotationLetterTotals::of($service->data($letter));

    expect($totals->areas)->toBe(['3676.50', '0.00'])
        ->and($totals->items[0])->toBe(['3001.50', '675.00'])
        ->and($totals->items[1][0])->toBeNull()
        ->and($totals->grandTotal)->toBe('6176.50')
        ->and(QuotationLetterTotals::money('1234567.5'))->toBe('1,234,567.50')
        ->and(QuotationLetterTotals::quantity('2.50'))->toBe('2.5');
});

it('previews unsaved changes with grey placeholders and where each value is, without saving', function (): void {
    $letter = app(QuotationLetterService::class)->draft($this->sales, $this->inquiry);
    $data = quotationData($letter, function (array $data): array {
        $data['subject'] = 'Kitchen countertop';

        return $data;
    });

    $response = $this->actingAs($this->sales)
        ->postJson(route('assistant.quotations.preview', $letter), $data)
        ->assertOk()
        ->assertJsonPath('pages', 3)
        ->assertJsonPath('totals.grand_total', '0.00')
        ->assertJsonFragment(['key' => 'areas.0.items.0.unit_price', 'kind' => 'money', 'page' => 1])
        ->assertJsonFragment(['key' => 'salutation', 'kind' => 'salutation', 'page' => 0]);

    $text = quotationPdfText(base64_decode((string) $response->json('pdf')));

    expect($text)->toContain('Kitchen countertop', '[Ms./Mr.]', '[Unit Price]', '[Amount]', '[PROJECT PHOTO]')
        ->and($response->json('missing'))->toContain('Ms. or Mr. for Brie', 'The Crating Fee (an amount, or a word such as FREE)')
        // Nothing is saved, and the saved letter has no placeholders.
        ->and($letter->fresh()->version)->toBe(1)
        ->and($letter->fresh()->subject)->not->toBe('Kitchen countertop')
        ->and(quotationPdfText(quotationPdf($letter->fresh())))->not->toContain('[');

    $data['fees'][0]['amount'] = '-1';
    $data['fees'][1] = quotationFee('Crating Fee', amount: '100', text: 'FREE');
    $this->actingAs($this->sales)
        ->postJson(route('assistant.quotations.preview', $letter), $data)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['fees.0.amount', 'fees.1.text' => 'A fee has an amount or a word (such as FREE), not both.']);

    $this->actingAs(User::factory()->role(Role::Sales)->create())
        ->postJson(route('assistant.quotations.preview', $letter), quotationData($letter))
        ->assertNotFound();
});

it('saves a new version through the editor and deletes the old files', function (): void {
    $letter = app(QuotationLetterService::class)->draft($this->sales, $this->inquiry);
    $old = $letter->pdf_path;

    $this->actingAs($this->sales)
        ->put(route('assistant.quotations.update', $letter), pricedQuotation($letter))
        ->assertRedirect();

    $letter->refresh();
    expect($letter->version)->toBe(2)
        ->and($letter->title)->toBe('Ms.')
        ->and($letter->areas()->firstOrFail()->items()->firstOrFail()->discounted_price)->toBe('170000.00');

    Storage::disk(config('quotation-letters.disk'))->assertMissing($old)->assertExists($letter->pdf_path);

    $this->actingAs($this->sales)
        ->put(route('assistant.quotations.update', $letter), quotationData($letter, function (array $data): array {
            $data['areas'][0]['items'][0]['unit_price'] = '-5';
            $data['title'] = 'Dr.';

            return $data;
        }))
        ->assertSessionHasErrors(['areas.0.items.0.unit_price', 'title']);

    expect($letter->fresh()->version)->toBe(2);
});

it('opens letters only for sales on the inquiry, and serves its PDF', function (): void {
    $letter = app(QuotationLetterService::class)->draft($this->sales, $this->inquiry);
    $otherSales = User::factory()->role(Role::Sales)->create();

    $this->actingAs($this->sales)->get(route('assistant.quotations.show', $letter))
        ->assertInertia(fn (Assert $page) => $page->component('ai-assistant-quotation')
            ->where('letter.reference', 'INQ-Q1')
            ->where('letter.version', 1)
            ->where('letter.data.to_name', 'Brie Jureidini Reyes'));

    $this->actingAs($this->sales)->get(route('assistant.quotations.pdf', $letter))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    expect($this->actingAs($this->sales)->get(route('assistant.quotations.pdf', [$letter, 'download' => 1]))->headers->get('Content-Disposition'))
        ->toStartWith('attachment');

    // Another rep's letter reads exactly like one that does not exist.
    $this->actingAs($otherSales)->get(route('assistant.quotations.show', $letter))->assertNotFound();
    $this->actingAs($otherSales)->get(route('assistant.quotations.pdf', $letter))->assertNotFound();

    // The owner chats but does not move sales.
    $this->actingAs(User::factory()->role(Role::Owner)->create())->get(route('assistant.quotations.show', $letter))->assertForbidden();
});

it('drafts a letter from the chat, links it as a card, and lists it for later messages', function (): void {
    $fake = fakeAssistant([
        ['text' => '', 'tools' => [['create_quotation_letter', ['reference' => 'INQ-Q1']]]],
        ['text' => 'I drafted the letter. What are the prices?'],
        ['text' => 'Noted.'],
    ]);

    $events = streamedEvents(askAboutQuotation($this->sales, 'Create a quotation letter for INQ-Q1'));
    $letter = QuotationLetter::query()->sole();
    $conversation = AssistantConversation::query()->sole();

    expect($letter->assistant_conversation_id)->toBe($conversation->id)
        ->and(collect($events)->where(0, 'tool')->pluck('1.label')->all())->toBe(['Drafted the quotation letter for INQ-Q1'])
        ->and(collect($events)->firstWhere(0, 'sources')[1]['sources'])->toBe([[
            'kind' => 'quotation',
            'title' => 'Quotation letter · INQ-Q1 · v1',
            'href' => "/dashboard/ai-assistant/quotations/{$letter->id}",
        ]]);

    $result = json_decode($fake->toolResults(1)['toolu_0']['content'], true);
    expect($result['letter_id'])->toBe($letter->id)
        ->and($result['missing'])->toContain('Ms. or Mr. for Brie');

    askAboutQuotation($this->sales, 'The White Panda is 200,000', $conversation->id);
    expect($fake->calls[2]['system'][1]['text'])->toContain("letter_id {$letter->id}: INQ-Q1");
});

it('saves the whole letter the model sends back, checked by the same rules as the form', function (): void {
    $letter = app(QuotationLetterService::class)->draft($this->sales, $this->inquiry);
    $tool = app(SaveQuotationLetterTool::class);

    $priced = pricedQuotation($letter);
    // The model sends numbers as numbers.
    $priced['fees'][1]['amount'] = 10000;
    $result = $tool->run($this->sales, ['letter_id' => $letter->id, 'letter' => $priced]);

    expect($result->data['version'])->toBe(2)
        ->and($result->data['totals']['grand_total'])->toBe('375000.00')
        ->and($result->data['missing'])->toBe([])
        ->and($result->sources[0]['title'])->toBe('Quotation letter · INQ-Q1 · v2');

    expect(fn () => $tool->run($this->sales, ['letter_id' => $letter->id, 'letter' => [...pricedQuotation($letter), 'title' => 'Mrs.']]))
        ->toThrow(ToolInputException::class);

    expect($tool->run(User::factory()->role(Role::Sales)->create(), ['letter_id' => $letter->id, 'letter' => pricedQuotation($letter)])->data['found'])->toBeFalse()
        ->and($letter->fresh()->version)->toBe(2);
});

it('offers the quotation letter lookups to sales only, and only while AI Settings allows them', function (): void {
    $names = fn (User $user): array => array_keys(app(AssistantToolbox::class)->for($user, AssistantSetting::current()));
    $quotation = ['create_quotation_letter', 'get_quotation_letter', 'save_quotation_letter'];

    expect($names($this->sales))->toContain(...$quotation)
        ->and(array_intersect($names(User::factory()->role(Role::Owner)->create()), $quotation))->toBe([]);

    AssistantSetting::current()->update(['allow_quotation_letters' => false]);

    expect(array_intersect($names($this->sales), $quotation))->toBe([]);
});

/** Two more projects on the test inquiry, like the studio's three-project letters. */
function addQuotationProjects(Inquiry $inquiry): void
{
    $stones = Stone::query()->orderBy('id')->limit(3)->pluck('id')->all();

    foreach ([1 => ['Kitchen Area', 'slab-supply-and-installation'], 2 => ['Exterior Cladding', 'slab-supply-only']] as $order => [$name, $service]) {
        $project = $inquiry->projects()->create([
            'sort_order' => $order,
            'name' => $name,
            'service_id' => inquiryService($service)->id,
        ]);
        $project->stones()->create(['inquiry_id' => $inquiry->id, 'stone_id' => $stones[$order] ?? $stones[0], 'quantity' => 5, 'sort_order' => 0]);
    }
}

it('covers every project of the inquiry: an area each, with its photo, its stones and its table, then the cost summary', function (): void {
    addQuotationProjects($this->inquiry);
    $kitchen = $this->inquiry->projects()->where('name', 'Kitchen Area')->sole();
    $photo = projectPhoto($this->inquiry, $kitchen->id);
    // A file that is no photo is never the project's photo.
    addInquiryFile($this->inquiry, DocumentType::ClientAttachment);

    $service = app(QuotationLetterService::class);
    $letter = $service->draft($this->sales, $this->inquiry->fresh());
    $data = quotationData($letter);

    expect(array_column($data['areas'], 'name'))->toBe([$this->inquiry->name, 'Kitchen Area', 'Exterior Cladding'])
        ->and(array_column($data['areas'], 'project_id'))->toBe($this->inquiry->projects()->orderBy('sort_order')->pluck('id')->all())
        ->and(array_column($data['areas'], 'photo_file_id'))->toBe([null, $photo->id, null])
        ->and(array_map(fn (array $area): int => count($area['stones']), $data['areas']))->toBe([1, 1, 1])
        // Installed projects add their installation; supply only does not.
        ->and(array_column($data['areas'][1]['items'], 'kind'))->toBe(['stone', 'installation'])
        ->and(array_column($data['areas'][2]['items'], 'kind'))->toBe(['stone']);

    $data = quotationData($letter, function (array $data): array {
        foreach ($data['areas'] as $a => $area) {
            foreach (array_keys($area['items']) as $i) {
                $data['areas'][$a]['items'][$i]['unit_price'] = '1000';
            }
        }

        $data['fees'] = [quotationFee('Delivery Fee', amount: '500')];

        return $data;
    });
    $letter = $service->save($letter, $data);
    $built = app(QuotationLetterPdf::class)->build($service->data($letter));
    $text = quotationPdfText($built['pdf']);

    expect($text)->toContain('(KITCHEN AREA)', '(EXTERIOR CLADDING)', 'COST SUMMARY', 'Kitchen Area', 'Exterior Cladding', '10,000.00', '17,500.00')
        ->and($service->totals($letter)['grand_total'])->toBe('17500.00')
        // The kitchen's photo, framed beside its stone card.
        ->and(collect($built['fields'])->where('kind', 'project-photo')->pluck('key')->all())->toBe(['areas.1.photo'])
        ->and(collect($built['fields'])->where('kind', 'stone')->pluck('key')->all())->toBe(['areas.0.stones.0', 'areas.1.stones.0', 'areas.2.stones.0']);
});

it('takes only photos and projects of the letter\'s own inquiry', function (): void {
    $letter = app(QuotationLetterService::class)->draft($this->sales, $this->inquiry);
    $other = makeInquiry(inquiryClient(), [], ['reference' => 'INQ-Q2']);
    $theirs = projectPhoto($other, $other->projects()->value('id'));
    $ours = projectPhoto($this->inquiry, $this->inquiry->projects()->value('id'));

    $send = fn (Closure $change) => $this->actingAs($this->sales)->postJson(route('assistant.quotations.preview', $letter), quotationData($letter, $change));

    $send(function (array $data) use ($theirs, $other): array {
        $data['areas'][0]['photo_file_id'] = $theirs->id;
        $data['areas'][0]['project_id'] = $other->projects()->value('id');

        return $data;
    })->assertUnprocessable()->assertJsonValidationErrors([
        'areas.0.photo_file_id' => 'Choose one of this inquiry\'s photos.',
        'areas.0.project_id' => 'That project is not on this inquiry.',
    ]);

    $send(function (array $data) use ($other): array {
        $data['areas'][0]['photo_path'] = 'quotation-letters/photos/'.$other->id.'/'.Str::random(40).'.jpg';

        return $data;
    })->assertUnprocessable()->assertJsonValidationErrors('areas.0.photo_path');

    $send(function (array $data) use ($ours): array {
        $data['areas'][0]['photo_file_id'] = $ours->id;

        return $data;
    })->assertOk()->assertJsonFragment(['key' => 'areas.0.photo', 'kind' => 'project-photo']);
});

it('uploads a photo for a project, kept under its inquiry until the letter names it', function (): void {
    $letter = app(QuotationLetterService::class)->draft($this->sales, $this->inquiry);

    $path = $this->actingAs($this->sales)
        ->post(route('assistant.quotations.photos', $letter), ['photo' => UploadedFile::fake()->image('room.jpg', 900, 600)], ['Accept' => 'application/json'])
        ->assertOk()
        ->json('path');

    expect($path)->toStartWith("quotation-letters/photos/{$this->inquiry->id}/");
    Storage::disk(config('quotation-letters.disk'))->assertExists($path);

    $letter = app(QuotationLetterService::class)->save($letter, quotationData($letter, function (array $data) use ($path): array {
        $data['areas'][0]['photo_path'] = $path;

        return $data;
    }));

    expect($letter->areas()->value('photo_path'))->toBe($path)
        ->and(collect(app(QuotationLetterPdf::class)->build(quotationData($letter))['fields'])->where('kind', 'project-photo')->count())->toBe(1);

    $this->actingAs($this->sales)
        ->post(route('assistant.quotations.photos', $letter), ['photo' => UploadedFile::fake()->create('plan.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['photo' => 'Upload a JPG, PNG or WebP photo.']);

    $this->actingAs(User::factory()->role(Role::Sales)->create())
        ->post(route('assistant.quotations.photos', $letter), ['photo' => UploadedFile::fake()->image('room.jpg')], ['Accept' => 'application/json'])
        ->assertNotFound();
});

it('lists each project\'s photos for the editor', function (): void {
    $photo = projectPhoto($this->inquiry, $this->inquiry->projects()->value('id'), 'island.jpg');
    $letter = app(QuotationLetterService::class)->draft($this->sales, $this->inquiry);

    $this->actingAs($this->sales)->get(route('assistant.quotations.show', $letter))
        ->assertInertia(fn (Assert $page) => $page
            ->where('projects.0.name', $this->inquiry->name)
            ->where('projects.0.photos.0.id', $photo->id)
            ->where('projects.0.photos.0.name', 'island.jpg')
            ->where('letter.data.areas.0.photo_file_id', $photo->id));
});
