<?php

namespace App\Http\Resources;

use App\Enums\DetailFieldScope;
use App\Enums\DocumentType;
use App\Enums\InquiryStatus;
use App\Enums\InquiryStatusTrack;
use App\Enums\LeadStatus;
use App\Enums\PaymentStatus;
use App\Enums\SalesStatus;
use App\Models\Brand;
use App\Models\DetailField;
use App\Models\Inquiry;
use App\Models\InquiryDetailAnswer;
use App\Models\InquiryFile;
use App\Models\InquiryHandler;
use App\Models\InquiryProject;
use App\Models\InquiryStatusHistory;
use App\Models\InquiryStone;
use App\Models\StoneVariant;
use App\Models\User;
use App\Policies\InquiryActions;
use App\Policies\InquiryFileVisibility;
use App\Policies\InquiryPolicy;
use App\Services\ClientService;
use App\Services\InquiryStaffReassignService;
use App\Services\InquiryStatusRules;
use App\Services\Payments\InquiryPaymentPanel;
use App\Services\ScheduleService;
use App\Services\WalkInInquiryService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * An inquiry as its client sees it: the one project it is, the status it is
 * shown at, its three role statuses, the history of how they moved, its
 * payment records, the documents the team has shared with the client, and
 * the staff assigned to it. Names, quantities and dates: no database ids,
 * nothing about who changed a status (staff alone read that, beside each
 * change), nothing about the staff beyond a name and a role, and no file paths or disks. Each file instead carries the URL
 * it is previewed and downloaded by (`inquiry.files.show`).
 *
 * Nothing about its lead is sent: a lost lead shows only as the inquiry being
 * cancelled. Whoever sends quotations (sales, and the super-admin) is sent
 * every quotation revision rather than the latest.
 *
 * @mixin Inquiry
 */
class InquiryDetailsResource extends JsonResource
{
    /** @var array{id: int, name: string}|null */
    private ?array $conversationLink = null;

    /**
     * The inquiry's group chat, when the viewer is in it.
     *
     * @param  array{id: int, name: string}|null  $conversation
     */
    public function withConversation(?array $conversation): static
    {
        $this->conversationLink = $conversation;

        return $this;
    }

    /**
     * @return array{reference: string, status: string, salesStatus: string|null, paymentStatus: string|null, processStatus: string|null, createdAt: string, contractTotal: string|null, history: list<array{track: string, status: string, at: string, by?: array{name: string, roleLabel: string|null}|null, note?: string|null, coordinator?: string, reassigned?: string}>, payments: list<array{id: string, kind: string, amount: string, method: string|null, currentBalance: string|null, remainingBalance: string|null, at: string}>, onlinePayment: array<string, mixed>|null, documents: list<array{id: string, status: string|null, revision: int|null, at: string, files: list<array{id: string, type: string, name: string, sizeBytes: int, mimeType: string, url: string, previewable: bool, uploadedAt: string, format: string}>}>, assignedStaff: list<array{name: string, roleLabel: string|null}>, coordinator: array{name: string}|null, site: array<string, mixed>, projects: list<array<string, mixed>>, conversation: array{id: int, name: string}|null, walkIn: array<string, mixed>|null, clientAccount: array{name: string, company: string|null, avatar: string|null}|null, staffReassignment?: list<array{userId: int, name: string, role: string, roleLabel: string|null, options: list<array{id: int, name: string}>}>, pendingQuotation: array<string, mixed>|null}
     */
    public function toArray(Request $request): array
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $files = (new InquiryFileVisibility)->filter($viewer, $this->files);

        return [
            'reference' => $this->reference,
            'status' => $this->status->value,
            // Null until the role's stage has started.
            'salesStatus' => $this->sales_status?->value,
            'paymentStatus' => $this->payment_status?->value,
            'processStatus' => $this->process_status?->value,
            'createdAt' => $this->created_at->toIso8601String(),
            // The total contract amount, once accounting has billed it.
            'contractTotal' => $this->contract_total,
            'history' => $this->history($viewer),
            'payments' => $this->payments(),
            // Paying online through PayMongo: requests, receipts and what this reader may do; null when none of it applies.
            'onlinePayment' => app(InquiryPaymentPanel::class)->for($viewer, $this->resource),
            'documents' => $this->documents($files),
            'assignedStaff' => $this->assignedStaff(),
            // A closed inquiry's service coordinator, the client's after-sales contact: a name only.
            'coordinator' => $this->coordinator === null ? null : ['name' => $this->coordinator->name],
            'site' => $this->site(),
            'projects' => array_values($this->projects->map(fn (InquiryProject $project): array => $this->project($project, $files))->all()),
            'actions' => (new InquiryActions)->for($this->resource),
            // Staff who may see it: the quotation waiting for the owner's approval.
            'pendingQuotation' => PendingQuotation::for($viewer, $this->resource),
            'conversation' => $this->conversationLink,
            'walkIn' => $this->walkIn($viewer),
            'clientAccount' => $this->clientAccount($viewer),
            // The admin alone: each assigned staff member and whom they may be replaced with.
            'staffReassignment' => $this->when(
                Gate::forUser($viewer)->allows('reassignStaff', $this->resource),
                fn (): array => app(InquiryStaffReassignService::class)->forPage($this->resource),
            ),
        ];
    }

    /**
     * The client account an inquiry was sent from, for the staff who read it:
     * their name, the company they gave on their profile, and their profile
     * photo (or null, for their initials). Null for the client themselves,
     * and for a walk-in's inquiry (walkIn() tells that one).
     *
     * @return array{name: string, company: string|null, avatar: string|null}|null
     */
    private function clientAccount(User $viewer): ?array
    {
        if ($viewer->isClient() || $this->client_id === null || $this->owner_user_id !== null) {
            return null;
        }

        $client = $this->resource->loadMissing('client.profile')->client;

        return $client === null ? null : [
            'name' => $client->name,
            'company' => $client->profile?->company,
            'avatar' => $client->avatarUrl(),
        ];
    }

    /**
     * A walk-in's inquiry, for the staff who read it: the walk-in's name,
     * phone and email (every staff member who reads the inquiry reads these),
     * its owner, and what this viewer may do to it: whom they may assign
     * (WalkInInquiryService::candidates(), by role, with user ids, the one
     * place this page sends any), and whether they may decide it. Null for an
     * inquiry on a client account.
     *
     * @return array{client: array{name: string, phone: string|null, email: string|null}, owner: string|null, marketingStatus: string|null, assignable: array<string, list<array{id: int, name: string}>>, canDecide: bool}|null
     */
    private function walkIn(User $viewer): ?array
    {
        if ($this->owner_user_id === null || $viewer->isClient()) {
            return null;
        }

        $record = $this->clientRecord()->with('contacts')->first();
        $candidates = app(WalkInInquiryService::class)->candidates($viewer, $this->resource);

        return [
            'client' => [
                'name' => $record->full_name ?? '',
                'phone' => ClientService::phone($record, null),
                'email' => ClientService::email($record, null),
            ],
            'owner' => $this->owner()->value('name'),
            'marketingStatus' => $this->marketing_status?->value,
            'assignable' => array_map(
                fn ($users): array => array_values($users->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])->all()),
                $candidates,
            ),
            'canDecide' => $this->marketing_status === null && InquiryStatusRules::isOpen($this->resource) // The policy itself, not the gate: the super-admin passes the gate, and decide() still refuses anyone but the marketing member who opened it.
                && (new InquiryPolicy)->decideWalkIn($viewer, $this->resource),
        ];
    }

    /**
     * The activity log: every change to sales, payment and logistics, oldest
     * first, a stage starting included. Staff also read who made each change
     * (`by`: a name and a role, null for one nobody made), since anyone on the
     * accounting or logistics team may move their track, and the note it was
     * made with (`note`, null for none). The client is sent neither: who
     * handles the inquiry is assignedStaff()'s, not the log's, and a note is
     * written for the team.
     *
     * Staff also read each time the inquiry was given a service coordinator
     * (`coordinator` `assigned`, or `changed` when it replaced one), with the
     * coordinator's name; the client reads only who it is now (`coordinator`).
     *
     * Marketing's decision is the team's own business and is left out, except
     * that the client has to see their inquiry being cancelled: an inquiry
     * marketing lost (or the client cancelled before sales started) ends with
     * an `inquiry` `cancelled` entry at the time it was lost.
     *
     * @return list<array{track: string, status: string, at: string, by?: array{name: string, roleLabel: string|null}|null, note?: string|null, coordinator?: string}>
     */
    private function history(User $viewer): array
    {
        $showsWho = ! $viewer->isClient();

        $entries = $this->statusHistory
            ->map(fn (InquiryStatusHistory $change): array => [
                'track' => $change->track->value,
                'status' => $change->to_status,
                'at' => $change->changed_at->toIso8601String(),
                ...($showsWho ? ['by' => self::changedBy($change), 'note' => $change->note] : []),
            ])
            ->values()
            ->all();

        if ($showsWho) {
            foreach ($this->coordinatorAssignments as $assignment) {
                $entries[] = [
                    'track' => 'coordinator',
                    'status' => $assignment->previous_coordinator_id === null ? 'assigned' : 'changed',
                    'at' => $assignment->assigned_at->toIso8601String(),
                    'by' => self::person($assignment->assignedBy),
                    'note' => null,
                    'coordinator' => $assignment->coordinator->name,
                ];
            }

            // The quotations submitted for the owner, and the decisions on them.
            foreach ($this->quotationApprovals as $approval) {
                $entries = [...$entries, ...PendingQuotation::activity($approval)];
            }

            foreach ($this->handlerReassignments as $reassignment) {
                $entries[] = [
                    'track' => 'staff',
                    'status' => 'reassigned',
                    'at' => $reassignment->assigned_at->toIso8601String(),
                    'by' => self::person($reassignment->assignedBy),
                    'note' => null,
                    // "Maria Lopez in place of Juan Cruz (Sales Representative)".
                    'reassigned' => ($reassignment->user->name ?? 'A former staff member').' in place of '.($reassignment->previousUser->name ?? 'a former staff member').' ('.$reassignment->role->label().')',
                ];
            }

            // Oldest first, a coordinator after the close it came with.
            usort($entries, fn (array $a, array $b): int => $a['at'] <=> $b['at']);
        }

        if ($this->sales_status !== SalesStatus::Rejected && $this->marketing_status === LeadStatus::Lost) {
            $entries[] = [
                'track' => 'inquiry',
                'status' => InquiryStatus::Cancelled->value,
                'at' => $this->marketing_status_changed_at->toIso8601String(),
            ];
        }

        return array_values($entries);
    }

    /**
     * Who made a status change, as staff read it on the activity log: their
     * name and role ("Client" for the client's own cancel), or null when
     * nobody did or their account is gone.
     *
     * @return array{name: string, roleLabel: string|null}|null
     */
    private static function changedBy(InquiryStatusHistory $change): ?array
    {
        return self::person($change->changedBy);
    }

    /**
     * A staff member (or the client) as the activity log names them.
     *
     * @return array{name: string, roleLabel: string|null}|null
     */
    private static function person(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        return [
            'name' => $user->name,
            'roleLabel' => $user->isClient() ? 'Client' : $user->primaryRole()?->label(),
        ];
    }

    /**
     * The staff handling the inquiry now (`inquiry_handlers`), first assigned
     * first, then by name. A name and a role only, as a client already reads a
     * name on a Regray Team thread; never how to reach them, nor who assigned
     * them. Neither marketing holding the lead nor whoever opened the inquiry
     * is listed: only an assignment makes someone its staff.
     *
     * @return list<array{name: string, roleLabel: string|null}>
     */
    private function assignedStaff(): array
    {
        return array_values($this->handlers
            ->sortBy([
                fn (InquiryHandler $a, InquiryHandler $b): int => $a->assigned_at <=> $b->assigned_at,
                fn (InquiryHandler $a, InquiryHandler $b): int => strcasecmp($a->user->name, $b->user->name),
            ])
            ->map(fn (InquiryHandler $handler): array => [
                'name' => $handler->user->name,
                'roleLabel' => $handler->user->primaryRole()?->label(),
            ])
            ->all());
    }

    /**
     * The payment records, oldest first: the total contract amount billed when
     * payment moved to awaiting, then each payment (or refund) as accounting
     * received it: its own amount, the balance owed before it and the balance
     * remaining after it. A refund reads instead against what the studio held
     * of the client's money before it and still holds after it. Nothing before
     * payment has started.
     *
     * An inquiry billed before the contract total was asked for has no contract
     * entry, and its balance is counted against the quoted total.
     *
     * @return list<array{id: string, kind: string, amount: string, method: string|null, currentBalance: string|null, remainingBalance: string|null, at: string}>
     */
    private function payments(): array
    {
        $records = [];
        $money = fn (int $centavos): string => number_format($centavos / 100, 2, '.', '');
        $totalSource = $this->contract_total ?? $this->quoted_total;
        $total = $totalSource === null ? null : (int) round((float) $totalSource * 100);
        $billedAt = $this->statusHistory
            ->first(fn (InquiryStatusHistory $change): bool => $change->track === InquiryStatusTrack::Payment && $change->to_status === PaymentStatus::Awaiting->value)
            ?->changed_at;

        if ($this->contract_total !== null && $billedAt !== null) {
            $records[] = [
                'kind' => 'contract',
                'amount' => $money($total),
                'method' => null,
                'currentBalance' => null,
                'remainingBalance' => null,
                'at' => $billedAt->toIso8601String(),
            ];
        }

        $balance = $total;
        $held = 0;

        foreach ($this->paymentTransactions as $transaction) {
            $amount = (int) round((float) $transaction->amount * 100);

            // A refund reads against what the studio still holds of the client's
            // money; a payment against the balance still owed.
            if ($transaction->kind === 'refund') {
                $records[] = [
                    'kind' => 'refund',
                    'amount' => $money($amount),
                    'method' => null,
                    'currentBalance' => $money($held),
                    'remainingBalance' => $money($held - $amount),
                    'at' => $transaction->received_at->toIso8601String(),
                ];
                $held -= $amount;

                continue;
            }

            $before = $balance;
            $balance = $balance === null ? null : $balance - $amount;
            $held += $amount;

            $records[] = [
                'kind' => $transaction->kind,
                'amount' => $money($amount),
                // How it was paid: cash, bank transfer, check or online; null on rows from before.
                'method' => $transaction->method?->label(),
                'currentBalance' => $before === null ? null : $money($before),
                'remainingBalance' => $balance === null ? null : $money($balance),
                'at' => $transaction->received_at->toIso8601String(),
            ];
        }

        return array_map(
            // Keys for the page's list, not database ids.
            fn (array $record, int $index): array => ['id' => 'payment-'.($index + 1), ...$record],
            $records,
            array_keys($records),
        );
    }

    /**
     * The documents the team has shared with the client, one group per status
     * update, oldest first: the quotation with its revision, the billing
     * statement, and each payment's receipts and invoice. Which of them this
     * reader sees (the job order for staff only, older quotation revisions
     * for sales only) is InquiryFileVisibility's, which the file route asks
     * too. A group is headed by the update's status and date.
     *
     * @param  Collection<int, InquiryFile>  $files  the files this reader may see
     * @return list<array{id: string, status: string|null, revision: int|null, at: string, files: list<array{id: string, type: string, name: string, sizeBytes: int, mimeType: string, url: string, previewable: bool, uploadedAt: string, format: string}>}>
     */
    private function documents(Collection $files): array
    {
        $updates = $this->statusHistory->keyBy('id');
        $position = 0;

        return array_values($files
            ->filter(fn (InquiryFile $file): bool => $file->document_type !== DocumentType::ClientAttachment)
            ->sortBy(fn (InquiryFile $file): string => $file->created_at->format('U.u').'-'.str_pad((string) $file->id, 12, '0', STR_PAD_LEFT))
            ->groupBy(fn (InquiryFile $file): string => $file->status_history_id === null ? 'file-'.$file->id : 'update-'.$file->status_history_id)
            ->values()
            ->map(function ($files, int $index) use ($updates, &$position): array {
                /** @var InquiryFile $first */
                $first = $files->first();
                $update = $first->status_history_id === null ? null : $updates->get($first->status_history_id);

                return [
                    // Keys for the page's list, not database ids.
                    'id' => 'group-'.($index + 1),
                    'status' => $update?->to_status,
                    'revision' => $files->firstWhere('document_type', DocumentType::Quotation)?->revision,
                    'at' => ($update === null ? $first->created_at : $update->changed_at)->toIso8601String(),
                    'files' => array_values($files->map(function (InquiryFile $file) use (&$position): array {
                        $position++;

                        return [
                            'id' => 'document-'.$position,
                            'type' => $file->document_type->value,
                            ...$this->storedFile($file),
                        ];
                    })->all()),
                ];
            })
            ->all());
    }

    /**
     * Where and when, once for the whole inquiry. The target deadline is the
     * arrival of the inquiry's schedule, in the studio's zone, so it reads
     * back as the date the client chose. `fulfillment` is how the work
     * reaches them, worded ("Pickup", "Delivery to …", "Installation at …"),
     * with the method (null when every project is installed) and the address
     * it was sent with (null for a pickup).
     *
     * @return array{propertyType: string|null, deliveryMethod: string|null, address: array<string, mixed>|null, fulfillment: string, neededBy: string|null}
     */
    private function site(): array
    {
        $arrivalAt = $this->schedule?->arrival_at->setTimezone(ScheduleService::timezone());

        return [
            // "Residential" or "Commercial"; null on an inquiry sent before it was asked, or when no project asks it.
            'propertyType' => $this->property_type?->label(),
            'deliveryMethod' => $this->delivery_method?->value,
            'address' => $this->address()?->toPayload(),
            'fulfillment' => $this->fulfillmentSummary(),
            'neededBy' => $arrivalAt?->toDateString(),
        ];
    }

    /**
     * One project. The files are the client's own attachments to it that this
     * reader may see; staff documents are the inquiry's (documents()).
     *
     * Each stone carries the stone-scope answers its service asks, labelled,
     * in the service's order (`details`), and null for the rest.
     * `isStandardSlab` says whether its size and thickness are one of the
     * slabs the stone is listed in (null where no thickness is asked). `answers` are
     * the project-scope ones, labelled and already worded: "Same as stone"
     * reads as the first stone's name. `requiresStones` is false for a service
     * that asks for no stones, whose card has no Stones section.
     *
     * `brands` are the brands the client would like, with `brandNoPreference`
     * when they had none.
     *
     * @param  Collection<int, InquiryFile>  $files  the files this reader may see
     * @return array<string, mixed>
     */
    private function project(InquiryProject $project, Collection $files): array
    {
        $service = $project->service;
        $questions = $service === null ? new EloquentCollection : $service->detailFields;
        $stoneQuestions = $questions->filter(fn (DetailField $field): bool => $field->scope === DetailFieldScope::Stone);
        $firstStone = $project->stones->first()?->stone->name;

        return [
            'id' => 'project-'.($project->sort_order + 1),
            'name' => $project->name,
            'serviceType' => $service?->serviceType->name,
            'service' => $service?->name,
            'application' => $project->application?->name,
            'requiresStones' => $service === null || $service->requires_stones,
            'stoneAdviceRequested' => $project->stone_advice_requested,
            'stones' => $project->stones->map(fn (InquiryStone $row): array => [
                'id' => $row->stone->slug,
                'name' => $row->stone->name,
                'thumbnail' => ShowcaseCardResource::resolveThumbnailUrl($row->stone->thumbnail_path),
                'quantity' => $row->quantity,
                'slabSize' => $row->slabSizeLabel(),
                'thickness' => $row->thicknessLabel(),
                'isStandardSlab' => self::isStandardSlab($row),
                'edge' => $row->edgeProfile?->name,
                'finish' => $row->finish?->name,
                'backlit' => $row->is_backlit,
                'details' => array_values($stoneQuestions
                    ->map(fn (DetailField $field): array => ['label' => $field->name, 'value' => match ($field->slug) {
                        DetailField::SLAB_SIZE => $row->slabSizeLabel(),
                        // None stored where the stone listed none: Regray advises it.
                        DetailField::THICKNESS => $row->thicknessLabel() ?? DetailField::THICKNESS_ADVICE,
                        DetailField::EDGE_PROFILE => $row->edgeProfile?->name,
                        DetailField::FINISH => $row->finish?->name,
                        default => null,
                    }])
                    ->filter(fn (array $detail): bool => $detail['value'] !== null)
                    // Said only where it was asked: its service offers it and its stone can be.
                    ->push(...($row->is_backlit === null ? [] : [['label' => 'Backlit', 'value' => $row->is_backlit ? 'Yes' : 'No']]))
                    ->all()),
            ])->values()->all(),
            'answers' => array_values($project->detailAnswers
                ->sortBy(fn (InquiryDetailAnswer $answer): int => $questions->firstWhere('id', $answer->detail_field_id)?->serviceSortOrder() ?? 0)
                ->map(fn (InquiryDetailAnswer $answer): array => [
                    'label' => $answer->detailField->name,
                    'value' => $answer->displayValue($firstStone),
                    // A picture choice's picture (a table shape or base), shown beside its name.
                    'image' => filled($answer->option?->thumbnail_path) ? ShowcaseCardResource::resolveThumbnailUrl((string) $answer->option->thumbnail_path) : null,
                ])
                ->all()),
            'brands' => array_values($project->brands->map(fn (Brand $brand): array => ['id' => $brand->slug, 'name' => $brand->name])->all()),
            'brandNoPreference' => $project->brand_no_preference,
            'notes' => $project->notes,
            'attachments' => $files
                ->filter(fn (InquiryFile $file): bool => $file->document_type === DocumentType::ClientAttachment && $file->inquiry_project_id === $project->id)
                ->values()
                ->map(fn (InquiryFile $file, int $position): array => [
                    'id' => 'project-'.($project->sort_order + 1).'-file-'.($position + 1),
                    ...$this->storedFile($file),
                ])->all(),
        ];
    }

    /**
     * What a file row shows and opens: the uploader's name, size and type,
     * when it was uploaded, and the route it is served by, keyed by its
     * generated `stored_name`. Never a path, disk, hash or database id.
     *
     * @return array{name: string, sizeBytes: int, mimeType: string, url: string, previewable: bool, uploadedAt: string, format: string}
     */
    private function storedFile(InquiryFile $file): array
    {
        return [
            'name' => $file->original_name,
            'sizeBytes' => $file->size_bytes,
            'mimeType' => $file->mime_type,
            'url' => route('inquiry.files.show', [$this->reference, $file->stored_name], absolute: false),
            'previewable' => $file->isPreviewable(),
            'uploadedAt' => $file->created_at->toIso8601String(),
            'format' => $file->formatLabel(),
        ];
    }

    /**
     * Whether a row asked for one of its stone's own slabs: its size and
     * thickness are a variant's. A variant with no size (pieces without set
     * sizes) counts only for a row that gave none. Null for a row whose
     * service asks no thickness, which has no slab to compare. Custom sizes
     * and thicknesses are allowed; this only tells them apart for staff.
     */
    private static function isStandardSlab(InquiryStone $row): ?bool
    {
        $thickness = $row->thicknessLabel();

        if ($thickness === null) {
            return null;
        }

        $size = $row->slabSizeLabel();

        return $row->stone->variants->contains(
            fn (StoneVariant $variant): bool => $variant->thickness->label === $thickness && $variant->size?->label === $size,
        );
    }
}
