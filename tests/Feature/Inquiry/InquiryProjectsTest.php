<?php

use App\Enums\DocumentType;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\Schedule;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * One inquiry, several projects: a client sends up to five projects at once,
 * and they are one inquiry (one reference, one site, one schedule, one
 * status) holding each project's own service, stones, answers, notes and
 * attachments.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    seedInquiryCatalog();
    Storage::fake('local');
    $this->client = inquiryClient();
});

/** The three projects of the studio's reference letter, as the Inquire page sends them. */
function threeProjects(): array
{
    return [
        inquiryProjectInput(['name' => 'Buffet Cabinet', 'serviceId' => 'slab-supply-and-installation', 'notes' => 'Bookmatched top.', 'attachments' => [UploadedFile::fake()->image('buffet.jpg')]]),
        inquiryProjectInput(['name' => 'Kitchen Area', 'serviceId' => 'slab-supply-and-installation', 'notes' => 'Island and back counter.']),
        inquiryProjectInput(['name' => 'Exterior Cladding', 'serviceId' => 'slab-supply-only', 'notes' => null, 'attachments' => [UploadedFile::fake()->create('elevation.pdf', 40, 'application/pdf')]]),
    ];
}

it('saves several projects sent at once as one inquiry, each with its own service, stones, answers and attachments', function (): void {
    $this->actingAs($this->client)
        ->post(route('quote.inquire.store'), clientInquiryInput(threeProjects()))
        ->assertSessionHasNoErrors();

    $inquiry = Inquiry::query()->with('projects.service', 'projects.application', 'projects.stones', 'projects.detailAnswers', 'projects.attachments')->sole();

    expect($inquiry->projects->pluck('name')->all())->toBe(['Buffet Cabinet', 'Kitchen Area', 'Exterior Cladding'])
        ->and($inquiry->projects->pluck('sort_order')->all())->toBe([0, 1, 2])
        ->and($inquiry->projects->pluck('service.slug')->all())->toBe(['slab-supply-and-installation', 'slab-supply-and-installation', 'slab-supply-only'])
        ->and($inquiry->projects->pluck('notes')->all())->toBe(['Bookmatched top.', 'Island and back counter.', null])
        // The inquiry is titled after its first project.
        ->and($inquiry->name)->toBe('Buffet Cabinet')
        ->and($inquiry->projects->map(fn (InquiryProject $project): int => $project->stones->count())->all())->toBe([1, 1, 1])
        // Each project's own answers (Slab Supply Only asks none of the project).
        ->and($inquiry->projects->map(fn (InquiryProject $project): int => $project->detailAnswers->count())->all())->toBe([1, 1, 0])
        ->and($inquiry->projects->map(fn (InquiryProject $project): array => $project->attachments->pluck('original_name')->all())->all())->toBe([['buffet.jpg'], [], ['elevation.pdf']])
        // One site and one schedule for the whole inquiry.
        ->and(Schedule::query()->where('inquiry_id', $inquiry->id)->count())->toBe(1)
        ->and($inquiry->serviceLabel())->toEndWith('+2 more');
});

it('shows each project on the detail page, with the site once', function (): void {
    $this->actingAs($this->client)->post(route('quote.inquire.store'), clientInquiryInput(threeProjects()))->assertSessionHasNoErrors();
    $inquiry = Inquiry::query()->sole();

    $this->actingAs($this->client)->get(route('quote.show', $inquiry->reference))
        ->assertInertia(fn (Assert $page) => $page
            ->has('inquiry.projects', 3)
            ->where('inquiry.projects.0.name', 'Buffet Cabinet')
            ->where('inquiry.projects.2.name', 'Exterior Cladding')
            ->has('inquiry.projects.0.attachments', 1)
            ->has('inquiry.site'));
});

it('lets an edit add and remove projects, keeping at least one', function (): void {
    $this->actingAs($this->client)->post(route('quote.inquire.store'), clientInquiryInput(threeProjects()))->assertSessionHasNoErrors();
    $inquiry = Inquiry::query()->with('projects.attachments')->sole();
    [$buffet, $kitchen, $cladding] = $inquiry->projects->all();
    $kept = fn (InquiryProject $project, array $overrides = []): array => inquiryProjectInput([
        'id' => $project->id,
        'name' => $project->name,
        'serviceId' => $project->service()->value('slug'),
        'keepFileIds' => $project->attachments->pluck('id')->all(),
        ...$overrides,
    ]);
    $claddingFile = $cladding->attachments->sole();

    // The cladding goes, the kitchen is renamed, and a fourth project is added.
    $this->actingAs($this->client)
        ->patch(route('quote.update', $inquiry->reference), clientEditInput([
            $kept($buffet),
            $kept($kitchen, ['name' => 'Kitchen Island']),
            inquiryProjectInput(['name' => 'Powder Room', 'serviceId' => 'slab-supply-only']),
        ]))
        ->assertSessionHasNoErrors();

    $inquiry->refresh()->load('projects');

    expect($inquiry->projects->pluck('name')->all())->toBe(['Buffet Cabinet', 'Kitchen Island', 'Powder Room'])
        ->and($inquiry->projects->pluck('id')->take(2)->all())->toBe([$buffet->id, $kitchen->id])
        ->and(InquiryProject::query()->whereKey($cladding->id)->exists())->toBeFalse()
        // A removed project's attachments go with it.
        ->and($inquiry->files()->whereKey($claddingFile->id)->exists())->toBeFalse();

    $this->actingAs($this->client)
        ->patch(route('quote.update', $inquiry->reference), clientEditInput([]))
        ->assertSessionHasErrors('projects');
});

it('refuses an edit naming a project of another inquiry', function (): void {
    $this->actingAs($this->client)->post(route('quote.inquire.store'), clientInquiryInput([inquiryProjectInput()]))->assertSessionHasNoErrors();
    $inquiry = Inquiry::query()->sole();
    $other = makeInquiry(inquiryClient(), [], ['reference' => 'INQ-P2']);

    $this->actingAs($this->client)
        ->patch(route('quote.update', $inquiry->reference), clientEditInput([
            inquiryProjectInput(['id' => $other->projects()->value('id'), 'keepFileIds' => []]),
        ]))
        ->assertSessionHasErrors(['projects' => 'This inquiry has changed. Reload the page and try again.']);

    expect($other->projects()->count())->toBe(1);
});

it('never lets a row point at one inquiry and a project of another', function (): void {
    $first = makeInquiry($this->client, [], ['reference' => 'INQ-P1']);
    $second = makeInquiry(inquiryClient(), [], ['reference' => 'INQ-P2']);

    // The composite key (inquiry_project_id, inquiry_id) refuses the mix.
    expect(fn () => $first->stones()->first()->forceFill(['inquiry_project_id' => $second->projects()->value('id')])->save())
        ->toThrow(QueryException::class);
    expect(fn () => addInquiryFile($first, DocumentType::ClientAttachment)->forceFill(['inquiry_project_id' => $second->projects()->value('id')])->save())
        ->toThrow(QueryException::class);
});

it('seeds a demo inquiry with three projects', function (): void {
    $this->seed(DatabaseSeeder::class);

    $inquiry = Inquiry::query()->where('reference', 'INQ-1066')->with('projects')->sole();

    expect($inquiry->projects->pluck('name')->all())->toBe(['Tan & Partners — Reception Counter', 'Pantry Counter', 'Lobby Feature Wall'])
        ->and(Schedule::query()->where('inquiry_id', $inquiry->id)->count())->toBe(1)
        ->and(User::query()->whereKey($inquiry->client_id)->exists())->toBeTrue();
});
