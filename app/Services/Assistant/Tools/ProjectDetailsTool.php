<?php

namespace App\Services\Assistant\Tools;

use App\Enums\InquiryStatusTrack;
use App\Enums\Permission;
use App\Enums\ProcessStatus;
use App\Enums\SalesStatus;
use App\Models\AssistantConversation;
use App\Models\BackJob;
use App\Models\Inquiry;
use App\Models\InquiryHandler;
use App\Models\InquiryProject;
use App\Models\InquiryStatusHistory;
use App\Models\PaymentTransaction;
use App\Models\Schedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Everything about one project the person may see, by its reference: what
 * it is and for whom, where it stands on each track, its dates (started is
 * when the inquiry came in; won and production started from its history),
 * its money, its visits and its back jobs. Read through Inquiry::visibleTo(),
 * so a project the person may not see is not found, the same answer as one
 * that does not exist.
 */
class ProjectDetailsTool implements AssistantTool
{
    public function name(): string
    {
        return 'project_details';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Everything about one project the person asking may see, by its reference (INQ-1048): what it is (service, stones, place), the client, who handles it, its status on each track (sales, payment, process), its dates (started = the inquiry came in, quoted, won, production started, completed), its money (quoted, contract, paid net of refunds, balance, each payment), its visits and its back jobs. If you only have a name, find the reference with find_projects first. A project the person may not see is not found.',
            'inputSchema' => ToolInput::schema([
                'reference' => ['type' => 'string', 'description' => 'The project\'s reference, like INQ-1048.'],
            ]),
            'strict' => true,
            'eagerInputStreaming' => true,
        ];
    }

    public function availableTo(User $user): bool
    {
        return $user->canAny([Permission::InquiriesView->value, Permission::QuotationsView->value]);
    }

    public function label(array $input): string
    {
        $reference = is_string($input['reference'] ?? null) ? strtoupper(trim($input['reference'])) : '';

        return $reference === '' ? 'Opened a project' : "Opened project {$reference}";
    }

    public function run(User $user, array $input, ?AssistantConversation $conversation = null): ToolResult
    {
        $reference = ToolInput::text($input, 'reference', 40)
            ?? throw new ToolInputException('`reference` is required, like INQ-1048.');

        $inquiry = Inquiry::query()
            ->visibleTo($user)
            ->whereRaw('upper(inquiries.reference) = ?', [strtoupper($reference)])
            ->withDisplayStatus()
            ->with([
                'clientRecord:id,full_name', 'client:id,name', 'projects:id,inquiry_id,sort_order,name,service_id,application_id', 'projects.service:id,name', 'projects.application:id,name',
                'projects.stones.stone:id,name', 'projects.stones.finish:id,name', 'projects.stones.edgeProfile:id,name',
                'handlers.user.roles', 'owner:id,name', 'coordinator:id,name', 'createdBy:id,name',
                'statusHistory', 'paymentTransactions',
                'schedules.assignee:id,name', 'orderSchedules.assignee:id,name',
            ])
            // After the nested loads above, whose parse would replace these with unordered ones.
            ->with([
                'schedules' => fn (Relation $schedules) => $schedules->getQuery()->orderBy('arrival_at'),
                'orderSchedules' => fn (Relation $schedules) => $schedules->getQuery()->orderBy('arrival_at'),
            ])
            ->first();

        if ($inquiry === null) {
            return new ToolResult(['found' => false, 'message' => "No project matches {$reference}."]);
        }

        return new ToolResult(
            data: ['found' => true, ...$this->details($inquiry, $user)],
            sources: [ProjectSummary::source($inquiry, $user)],
        );
    }

    /**
     * One project: its name, service, stones and notes.
     *
     * @return array<string, mixed>
     */
    private function project(InquiryProject $project): array
    {
        $stones = [];

        foreach ($project->stones as $row) {
            $stones[] = array_filter([
                'stone' => $row->stone?->name,
                'thickness' => $row->thickness === null ? null : rtrim(rtrim((string) $row->thickness, '0'), '.').' '.$row->thickness_unit?->value,
                'finish' => $row->finish?->name,
                'edge' => $row->edgeProfile?->name,
                'backlit' => $row->is_backlit,
                'quantity' => $row->quantity,
            ], fn (mixed $value): bool => $value !== null);
        }

        return array_filter([
            'name' => $project->name,
            'service' => $project->serviceLabel(),
            'stones' => $stones,
            'notes' => $project->notes,
        ], fn (mixed $value): bool => $value !== null);
    }

    /** @return array{quotedTotal: string, submittedBy: string|null, submitted: string|null}|null */
    private function pendingQuotation(Inquiry $inquiry, User $user): ?array
    {
        $pending = $user->can('viewPendingQuotation', $inquiry) ? $inquiry->pendingQuotationApproval()->with('requestedBy:id,name')->first() : null;

        return $pending === null ? null : [
            'quotedTotal' => $pending->quoted_total,
            'submittedBy' => $pending->requestedBy?->name,
            'submitted' => ToolInput::day(CarbonImmutable::instance($pending->requested_at)),
        ];
    }

    /** @return array<string, mixed> */
    private function details(Inquiry $inquiry, User $user): array
    {
        $payments = $inquiry->paymentTransactions;
        $paid = $this->sum(array_values($payments->where('kind', 'payment')->pluck('amount')->all()));
        $refunded = $this->sum(array_values($payments->where('kind', 'refund')->pluck('amount')->all()));
        $net = bcsub($paid, $refunded, 2);

        return [
            'reference' => $inquiry->reference,
            'project' => $inquiry->name,
            'client' => ProjectSummary::client($inquiry),
            'service' => $inquiry->serviceLabel(),
            'propertyType' => $inquiry->property_type?->label(),
            'fulfillment' => $inquiry->fulfillmentSummary(),
            // What it is made of, project by project (a kitchen, a buffet cabinet…), under one site and status.
            'projects' => array_values($inquiry->projects->map(fn (InquiryProject $project): array => $this->project($project))->all()),
            'status' => [
                'overall' => ProjectSummary::status($inquiry)?->label(),
                'sales' => $inquiry->sales_status?->label(),
                'payment' => $inquiry->payment_status?->label(),
                'process' => $inquiry->process_status?->label(),
                // A quotation sales submitted that the owner hasn't approved: not sent, the status unchanged.
                'quotationAwaitingOwnerApproval' => $this->pendingQuotation($inquiry, $user),
            ],
            'dates' => [
                'started' => ToolInput::day(CarbonImmutable::instance($inquiry->created_at)),
                'quoted' => $this->firstReached($inquiry, InquiryStatusTrack::Sales, SalesStatus::Quoted->value),
                'won' => $this->firstReached($inquiry, InquiryStatusTrack::Sales, SalesStatus::Won->value),
                'productionStarted' => $this->firstReached($inquiry, InquiryStatusTrack::Process, ProcessStatus::Production->value),
                'completed' => ToolInput::day($inquiry->completed_at === null ? null : CarbonImmutable::instance($inquiry->completed_at)),
            ],
            'team' => [
                'assigned' => $inquiry->handlers->map(fn (InquiryHandler $handler): array => [
                    'name' => $handler->user?->name,
                    'role' => $handler->user?->primaryRole()?->label(),
                ])->values()->all(),
                'walkInOwner' => $inquiry->owner?->name,
                'openedBy' => $inquiry->createdBy?->name,
                'serviceCoordinator' => $inquiry->coordinator?->name,
            ],
            'money' => [
                'currency' => 'PHP',
                'quotedTotal' => $inquiry->quoted_total,
                'quoteRevision' => $inquiry->quote_revision,
                'contractTotal' => $inquiry->contract_total,
                'paidNet' => $net,
                'refunded' => $refunded,
                'balance' => $inquiry->contract_total === null ? null : bcsub($this->decimal($inquiry->contract_total), $net, 2),
                'transactions' => $payments->map(fn (PaymentTransaction $transaction): array => [
                    'kind' => $transaction->kind,
                    'amount' => $transaction->amount,
                    'received' => ToolInput::day(CarbonImmutable::instance($transaction->received_at)),
                ])->values()->all(),
            ],
            'visits' => $inquiry->schedules->concat($inquiry->orderSchedules)
                ->unique('id')
                ->sortBy('arrival_at')
                ->map(fn (Schedule $schedule): array => [
                    'title' => $schedule->title,
                    'kind' => $schedule->kind?->label() ?? 'Project date',
                    'when' => ToolInput::moment(CarbonImmutable::instance($schedule->arrival_at)),
                    'status' => str($schedule->status->value)->replace('_', ' ')->ucfirst()->toString(),
                    'sales' => $schedule->assignee?->name,
                ])->values()->all(),
            'backJobs' => $user->can(Permission::BacklogView->value)
                ? BackJob::query()
                    ->visibleTo($user)
                    ->where('inquiry_id', $inquiry->id)
                    ->withDisplayStatus()
                    ->orderBy('created_at')
                    ->get()
                    ->map(fn (BackJob $backJob): array => [
                        'reference' => $backJob->reference,
                        'title' => $backJob->title,
                        'status' => $backJob->status->label(),
                    ])->values()->all()
                : [],
        ];
    }

    /** When the inquiry first reached `$status` on `$track`, from its history. */
    private function firstReached(Inquiry $inquiry, InquiryStatusTrack $track, string $status): ?string
    {
        /** @var InquiryStatusHistory|null $row */
        $row = $inquiry->statusHistory->first(fn (InquiryStatusHistory $row): bool => $row->track === $track && $row->to_status === $status);

        return ToolInput::day($row === null ? null : CarbonImmutable::instance($row->changed_at));
    }

    /**
     * @param  list<mixed>  $amounts
     * @return numeric-string
     */
    private function sum(array $amounts): string
    {
        $total = '0.00';

        foreach ($amounts as $amount) {
            $total = bcadd($total, $this->decimal($amount), 2);
        }

        return $total;
    }

    /**
     * A money column as a number bcmath takes; the decimal casts always give one.
     *
     * @return numeric-string
     */
    private function decimal(mixed $amount): string
    {
        return is_numeric($amount) ? (string) $amount : '0.00';
    }
}
