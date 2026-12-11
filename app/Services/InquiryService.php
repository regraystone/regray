<?php

namespace App\Services;

use App\Data\PhAddress;
use App\Data\WrittenFiles;
use App\Enums\AuditEvent;
use App\Enums\ClientKind;
use App\Enums\DeliveryMethod;
use App\Enums\DocumentType;
use App\Enums\InquiryStatusTrack;
use App\Enums\PropertyType;
use App\Enums\Role;
use App\Enums\SalesStatus;
use App\Enums\SizeUnit;
use App\Enums\ThicknessUnit;
use App\Events\InquiryChangedByClient;
use App\Events\InquiryStatusChanged;
use App\Events\InquirySubmitted;
use App\Models\Client;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\Lead;
use App\Models\User;
use App\Policies\InquiryActions;
use App\Policies\InquiryFileUploads;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\InquiryRepositoryInterface;
use App\Support\StoredFileName;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * @phpstan-type StoneInput array{stone_id: int, edge_profile_id: ?int, finish_id: ?int, quantity: ?int, slab_width: ?string, slab_length: ?string, slab_unit: ?SizeUnit, thickness: ?string, thickness_unit: ?ThicknessUnit, is_backlit: ?bool}
 * @phpstan-type AnswerInput array{detail_field_id: int, text_value: ?string, number_value: ?string, option_id: ?int, boolean_value: ?bool}
 * @phpstan-type SiteInput array{property_type: ?PropertyType, delivery_method: ?DeliveryMethod, address: ?PhAddress, deadline_date: string}
 * @phpstan-type ProjectInput array{name: string, service_id: int, application_id?: ?int, brand_ids: list<int>, brand_no_preference: bool, stones: list<StoneInput>, answers: list<AnswerInput>, notes: ?string, stone_advice_requested?: bool, files: list<UploadedFile>}
 * @phpstan-type ProjectUpdateInput array{id: ?int, name: string, service_id: int, application_id?: ?int, brand_ids: list<int>, brand_no_preference: bool, stones: list<StoneInput>, answers: list<AnswerInput>, notes: ?string, stone_advice_requested?: bool, keep_file_ids: list<int>, files: list<UploadedFile>}
 * @phpstan-type InquiryInput array{site: SiteInput, projects: non-empty-list<ProjectInput>}
 * @phpstan-type InquiryUpdateInput array{site: SiteInput, projects: non-empty-list<ProjectUpdateInput>}
 * @phpstan-type RemovedFile array{disk: string, path: string}
 */
class InquiryService
{
    public const REFERENCE_PREFIX = 'INQ-';

    public function __construct(
        public readonly InquiryRepositoryInterface $inquiryRepository,
        public readonly ScheduleService $scheduleService,
        public readonly InquiryActions $inquiryActions,
        public readonly InquiryFileUploads $fileUploads,
        public readonly AuditLogRepositoryInterface $auditLogRepository,
        public readonly LeadService $leadService,
        public readonly InquiryStatusService $inquiryStatusService,
        public readonly ClientService $clientService,
    ) {}

    /**
     * Write one inquiry holding every project sent (one to five), with one
     * reference, one site, one date and one status.
     *
     * The client sends their own (`$by` is null). Staff open one for the client
     * of `$lead` (`$by` is the staff member); the lead is checked to be the
     * client's here, under its row lock, and who may use which lead is the
     * caller's question (LeadPolicy). A client's own inquiry links to their
     * lead, or to none yet (LeadService::leadForNewInquiry()). Either way the
     * inquiry is filed under the account's client record, made the first time
     * it is needed (ClientService::findOrCreateForUser()), and waits for
     * marketing's decision, unless sales opened it.
     *
     * Every file that reaches the disk is recorded on `$written` the moment it
     * lands, so the caller can remove them if anything after this point fails.
     *
     * @param  InquiryInput  $input
     *
     * @throws ValidationException When `$lead` is not the client's.
     */
    public function create(User $client, array $input, WrittenFiles $written, ?Lead $lead = null, ?User $by = null): Inquiry
    {
        if ($lead !== null) {
            $lead = $this->leadService->leads->lockForUpdate($lead->id);

            if ($lead->client_id !== $client->id) {
                throw ValidationException::withMessages(['lead' => 'This lead is not this client\'s. Choose another lead.']);
            }
        }

        $record = $this->clientService->findOrCreateForUser($client);

        return $this->createOne($client, $record, $input, $written, $lead ?? $this->leadService->leadForNewInquiry($client), $by);
    }

    /**
     * Staff open an inquiry for a direct (walk-in) client, who has no account:
     * no lead is created or linked, and sales starts at negotiation at once.
     * Its attachments are uploaded by `$by`, and nothing reaches a client
     * account or a Regray Team thread.
     *
     * It is owned by `$owner`, a sales user (the one opening it, or the one
     * marketing named: WalkInInquiryService::ownerFor()), who is assigned to
     * it as its sales member from the start. Two inquiries on one walk-in may
     * have different owners.
     *
     * @param  InquiryInput  $input
     *
     * @throws ValidationException When the record is not a direct client.
     */
    public function createForDirectClient(Client $record, array $input, WrittenFiles $written, User $by, User $owner): Inquiry
    {
        if ($record->kind !== ClientKind::Direct) {
            throw ValidationException::withMessages(['client' => 'This client has a Regray account. Open the inquiry from their lead instead.']);
        }

        return $this->createOne(null, $record, $input, $written, null, $by, $owner);
    }

    /**
     * Change the client's own inquiry.
     *
     * Has to run inside a transaction: the inquiry row is locked until it ends,
     * and whether it may still be changed is asked again here, at write time,
     * because it may have moved on since the page was opened.
     *
     * The edit sends the whole inquiry: its site and its projects, each one
     * it has by id and any new one without. A project left out is removed
     * with its attachments. Each project's fields, service, stones and
     * answers are replaced, its attachments kept by id and new uploads added;
     * the visit is moved when the date changed (refused once the visit is no
     * longer pending). No status changes and no history row is written; an
     * audit row records the change instead.
     *
     * New files are recorded on `$written` for the caller to remove if the
     * transaction fails. Removed files are returned rather than deleted, so the
     * caller deletes them only once the change has committed.
     *
     * @param  InquiryUpdateInput  $input
     * @return array{inquiry: Inquiry, removedFiles: list<RemovedFile>}
     *
     * @throws ModelNotFoundException When the reference is not this client's.
     * @throws ValidationException When the inquiry may no longer be changed, or the input does not fit it.
     */
    public function update(User $client, string $reference, array $input, WrittenFiles $written, ?string $ipAddress, ?string $userAgent): array
    {
        $inquiry = $this->inquiryRepository->findForClientByReferenceForUpdate($client, $reference)
            ?? throw (new ModelNotFoundException)->setModel(Inquiry::class, [$reference]);

        $refusal = $this->inquiryActions->updateRefusal($inquiry);

        if ($refusal !== null) {
            throw ValidationException::withMessages(['status' => $refusal]);
        }

        $inquiry->load(['schedule', 'files', 'projects']);
        $this->checkProjectIds($inquiry, $input['projects']);
        $before = $this->auditSnapshot($inquiry);

        $removedFiles = $this->applyInquiry($inquiry, $client, null, $input, $client, $written);

        $this->auditLogRepository->record(
            $client->id,
            AuditEvent::Updated,
            $inquiry,
            $before,
            $this->auditSnapshot($inquiry->refresh()),
            $ipAddress,
            $userAgent,
        );

        event(new InquiryChangedByClient($inquiry, InquiryChangedByClient::UPDATED));

        return ['inquiry' => $inquiry, 'removedFiles' => $removedFiles];
    }

    /**
     * Staff change an inquiry from the Inquiry list (Edit): its site and date,
     * and its projects (added, removed, each one's name, brands, service,
     * notes, stones, answers and attachments: kept by id, new ones added).
     * Never its client or its statuses. A removed project's attachments go
     * with it.
     * Refused once the inquiry is closed or cancelled, or the client has
     * approved it. An audit row records the change under the staff member.
     *
     * Has to run inside a transaction: the inquiry row is locked until it ends.
     *
     * @param  InquiryUpdateInput  $input
     * @return array{inquiry: Inquiry, removedFiles: list<RemovedFile>}
     *
     * @throws ModelNotFoundException When there is no such inquiry, or the staff member does not read it.
     * @throws ValidationException When the inquiry may no longer be changed, or the input does not fit it.
     */
    public function updateByStaff(User $staff, string $reference, array $input, WrittenFiles $written, ?string $ipAddress, ?string $userAgent): array
    {
        $inquiry = $this->inquiryRepository->findVisibleByReferenceForUpdate($staff, $reference)
            ?? throw (new ModelNotFoundException)->setModel(Inquiry::class, [$reference]);

        if (! InquiryStatusRules::isOpen($inquiry)) {
            throw ValidationException::withMessages(['status' => 'This inquiry is closed or cancelled, so it can no longer be changed.']);
        }

        if (! InquiryStatusRules::isEditable($inquiry)) {
            throw ValidationException::withMessages(['status' => InquiryStatusRules::LOCKED_AFTER_APPROVAL]);
        }

        $inquiry->load(['schedule', 'files', 'projects']);
        $this->checkProjectIds($inquiry, $input['projects']);
        $before = $this->auditSnapshot($inquiry);
        $client = $inquiry->client_id === null ? null : User::query()->findOrFail($inquiry->client_id);

        $removedFiles = $this->applyInquiry($inquiry, $client, $staff, $input, $staff, $written);

        $this->auditLogRepository->record(
            $staff->id,
            AuditEvent::Updated,
            $inquiry,
            $before,
            $this->auditSnapshot($inquiry->refresh()),
            $ipAddress,
            $userAgent,
        );

        return ['inquiry' => $inquiry, 'removedFiles' => $removedFiles];
    }

    public function nextReference(): string
    {
        $number = $this->inquiryRepository->nextReferenceNumber();

        return self::REFERENCE_PREFIX.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }

    /**
     * One inquiry for `$record` (and its account `$client`, which a direct
     * client has none of), linked to `$lead`, holding the projects sent. No
     * role status has started: sales, payment and logistics stay NULL until
     * their stages do, and an inquiry on a lead waits for marketing to decide
     * it. For a direct client sales starts at once, at negotiation. Its visit
     * is booked first: the date given is that schedule's arrival.
     * All of it is written in the caller's transaction, so a failed inquiry
     * leaves no schedule.
     *
     * The new inquiry is announced with InquiryStatusChanged, which posts the
     * "New inquiry" card. The event waits for the caller's transaction to
     * commit, so an inquiry that is rolled back is never announced.
     *
     * @param  InquiryInput  $input
     */
    private function createOne(?User $client, Client $record, array $input, WrittenFiles $written, ?Lead $lead, ?User $by, ?User $owner = null): Inquiry
    {
        $actor = $by ?? $client ?? throw new RuntimeException('An inquiry is sent by its client or by staff.');

        $inquiry = $this->inquiryRepository->create([
            'reference' => $this->nextReference(),
            'client_id' => $client?->id,
            'client_record_id' => $record->id,
            'lead_id' => $lead?->id,
            'created_by' => $by?->id,
            'owner_user_id' => $owner?->id,
            ...$this->siteColumns($input),
        ]);

        if ($owner !== null) {
            $this->inquiryRepository->addHandlers($inquiry, [$owner->id], $actor->id, Date::now());
        }

        $this->scheduleService->createForInquiry(
            $inquiry,
            $client,
            $input['site']['deadline_date'],
            null,
            $by,
        );

        foreach ($input['projects'] as $position => $projectInput) {
            $project = $this->writeProject($inquiry, null, $position, $projectInput);

            // The client's own uploads, or those of the staff member sending it for them.
            foreach ($projectInput['files'] as $file) {
                $this->addFile($inquiry, $project, $actor, $file, $written);
            }
        }

        event(new InquiryStatusChanged($inquiry, null, null, null, $actor->id, opening: true));

        if ($client === null) {
            $this->inquiryStatusService->transition($inquiry, InquiryStatusTrack::Sales, SalesStatus::Negotiation, $actor, opening: true);
        }

        event(new InquirySubmitted($inquiry, $by?->id));

        return $inquiry;
    }

    /**
     * An edit names the projects the inquiry has by id; one it does not have
     * means the page is out of date.
     *
     * @param  list<ProjectUpdateInput>  $projects
     */
    private function checkProjectIds(Inquiry $inquiry, array $projects): void
    {
        $sent = array_values(array_filter(array_column($projects, 'id'), fn (?int $id): bool => $id !== null));
        $held = $inquiry->projects->modelKeys();

        if (array_diff($sent, $held) !== [] || count($sent) !== count(array_unique($sent))) {
            throw ValidationException::withMessages([
                'projects' => 'This inquiry has changed. Reload the page and try again.',
            ]);
        }
    }

    /**
     * The edited inquiry: its title and site, its visit moved to the edited
     * date, the projects left out removed, and each sent one written in its
     * new place. `$bookedBy` is the staff member when staff edit, for a visit
     * booked afresh. Each project keeps its attachments by id and adds the new
     * uploads, made by `$uploader` (the client, or the staff member editing).
     *
     * @param  InquiryUpdateInput  $input
     * @return list<RemovedFile> The attachments removed, to delete once the change has committed.
     */
    private function applyInquiry(Inquiry $inquiry, ?User $client, ?User $bookedBy, array $input, User $uploader, WrittenFiles $written): array
    {
        $this->inquiryRepository->updateDetails($inquiry, $this->siteColumns($input));
        $this->moveVisit($inquiry, $client, $input['site'], $bookedBy);

        $kept = array_values(array_filter(array_column($input['projects'], 'id'), fn (?int $id): bool => $id !== null));
        $removedFiles = $this->inquiryRepository->deleteProjectsExcept($inquiry, $kept);
        $held = $inquiry->projects()->get()->keyBy('id');

        foreach ($input['projects'] as $position => $projectInput) {
            $project = $this->writeProject($inquiry, $projectInput['id'] === null ? null : $held->get($projectInput['id']), $position, $projectInput);

            $removedFiles = [
                ...$removedFiles,
                ...$this->inquiryRepository->deleteClientAttachmentsExcept($project, $projectInput['keep_file_ids']),
            ];

            foreach ($projectInput['files'] as $file) {
                $this->addFile($inquiry, $project, $uploader, $file, $written);
            }
        }

        $inquiry->unsetRelation('projects');

        return $removedFiles;
    }

    /**
     * One project's own columns, brands, stones and answers, at `$position`.
     *
     * @param  ProjectInput|ProjectUpdateInput  $input
     */
    private function writeProject(Inquiry $inquiry, ?InquiryProject $project, int $position, array $input): InquiryProject
    {
        $project = $this->inquiryRepository->saveProject($inquiry, $project, [
            'sort_order' => $position,
            'name' => $input['name'],
            'service_id' => $input['service_id'],
            'application_id' => $input['application_id'] ?? null,
            'brand_no_preference' => $input['brand_no_preference'],
            'stone_advice_requested' => $input['stone_advice_requested'] ?? false,
            'notes' => $input['notes'],
        ]);

        $this->inquiryRepository->replaceBrands($project, $input['brand_ids']);
        $this->inquiryRepository->replaceStones($project, $input['stones']);
        $this->inquiryRepository->replaceDetailAnswers($project, $input['answers']);

        return $project;
    }

    /**
     * The inquiry's own columns: its title (its first project's name), the
     * property type, how it is got and the copy of its address (every
     * address column cleared when there is none).
     *
     * @param  InquiryInput|InquiryUpdateInput  $input
     * @return array<string, mixed>
     */
    private function siteColumns(array $input): array
    {
        $site = $input['site'];

        return [
            'name' => $input['projects'][0]['name'],
            'property_type' => $site['property_type'],
            'delivery_method' => $site['delivery_method'],
            ...($site['address']?->toColumns(Inquiry::ADDRESS_PREFIX) ?? PhAddress::emptyColumns(Inquiry::ADDRESS_PREFIX)),
        ];
    }

    /**
     * Move the inquiry's visit to its edited deadline, under its edited name and
     * place, or book one if an older
     * inquiry never had a schedule.
     *
     * A visit that is no longer pending keeps its date and time: changing them
     * is refused against the date field. Sending the same deadline back is
     * not a change, so a locked inquiry can still be edited otherwise.
     *
     * @param  SiteInput  $site
     */
    private function moveVisit(Inquiry $inquiry, ?User $client, array $site, ?User $bookedBy = null): void
    {
        $schedule = $inquiry->schedule;

        if ($schedule === null) {
            $this->scheduleService->createForInquiry(
                $inquiry,
                $client,
                $site['deadline_date'],
                null,
                $bookedBy,
            );

            return;
        }

        $arrivalAt = $this->scheduleService->arrivalForInquiry($schedule, $site['deadline_date'], null);
        $locked = $this->scheduleService->deadlineLockedReason($schedule);

        if ($locked !== null && ! $arrivalAt->equalTo($schedule->arrival_at)) {
            throw ValidationException::withMessages(['neededBy' => $locked]);
        }

        $this->scheduleService->updateForInquiry(
            $schedule,
            $inquiry,
            $locked === null ? $arrivalAt : CarbonImmutable::instance($schedule->arrival_at),
        );
    }

    /**
     * What an audit row keeps of an inquiry: the fields a client can edit, by
     * value, so a later reader can see what changed.
     *
     * @return array<string, mixed>
     */
    private function auditSnapshot(Inquiry $inquiry): array
    {
        return [
            'name' => $inquiry->name,
            'property_type' => $inquiry->property_type?->value,
            'delivery_method' => $inquiry->delivery_method?->value,
            'address' => $inquiry->address()?->toColumns(),
            'projects' => $inquiry->projects()->get()->map(fn (InquiryProject $project): array => [
                'id' => $project->id,
                'name' => $project->name,
                'service_id' => $project->service_id,
                'application_id' => $project->application_id,
                'brand_no_preference' => $project->brand_no_preference,
                'brand_ids' => $project->brands()->pluck('brands.id')->sort()->values()->all(),
                'notes' => $project->notes,
                'stone_advice_requested' => $project->stone_advice_requested,
                'stones' => $project->stones()->get(['stone_id', 'edge_profile_id', 'finish_id', 'quantity', 'slab_width', 'slab_length', 'slab_unit', 'thickness', 'thickness_unit', 'is_backlit'])->toArray(),
                'answers' => $project->detailAnswers()->orderBy('detail_field_id')->get(['detail_field_id', 'text_value', 'number_value', 'option_id', 'boolean_value'])->toArray(),
                'file_ids' => $project->attachments()->pluck('id')->all(),
            ])->all(),
            'arrival_at' => $inquiry->schedule()->value('arrival_at'),
        ];
    }

    /**
     * Put an upload (the client's, or staff's for them) on the private disk
     * under inquiries/{reference}/ and record it as an attachment of
     * `$project`, uploaded by `$uploader`. The stored
     * name is generated: the client's own file name is kept only as
     * `original_name`, never as a path.
     */
    private function addFile(Inquiry $inquiry, InquiryProject $project, User $uploader, UploadedFile $file, WrittenFiles $written): void
    {
        $this->fileUploads->authorize($uploader, DocumentType::ClientAttachment, $inquiry);

        $disk = config('inquiry.disk');
        $name = StoredFileName::for($file);

        $path = Storage::disk($disk)->putFileAs("inquiries/{$inquiry->reference}", $file, $name);

        if ($path === false) {
            throw new RuntimeException("Could not store {$file->getClientOriginalName()}.");
        }

        $written->record($path);

        $this->inquiryRepository->addFile($inquiry, [
            'inquiry_project_id' => $project->id,
            'document_type' => DocumentType::ClientAttachment,
            'disk' => $disk,
            'path' => $path,
            'stored_name' => $name,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'size_bytes' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()) ?: null,
            'uploaded_by' => $uploader->id,
        ]);
    }
}
