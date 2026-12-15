<?php

namespace App\Http\Controllers\BackJob;

use App\Enums\BackJobStatusGroup;
use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\DataTableRequest;
use App\Http\Resources\BackJobDetailsResource;
use App\Http\Resources\BackJobRowResource;
use App\Models\BackJob;
use App\Models\Inquiry;
use App\Models\User;
use App\Repositories\Contracts\BackJobRepositoryInterface;
use App\Repositories\Eloquent\EloquentBackJobRepository;
use App\Services\Payments\InquiryPaymentPanel;
use App\Services\QuotationApprovalRequests;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Backlog: the back jobs (a closed inquiry's after-sales concerns) this
 * staff member reads, filtered by where each stands, and one back job's own
 * page. A back job is read exactly when its inquiry is
 * (BackJob::scopeVisibleTo()); one the user does not read is a 404.
 */
class BacklogController extends Controller
{
    /** How many closed inquiries the Log dialog offers, newest closed first. */
    private const LOGGABLE_LIMIT = 200;

    public function __construct(
        public readonly BackJobRepositoryInterface $backJobs,
        public readonly InquiryPaymentPanel $paymentPanel,
    ) {}

    public function index(DataTableRequest $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $options = $this->statusOptions($user);
        $status = in_array($request->query('status'), array_column($options, 'value'), true) ? (string) $request->query('status') : 'all';
        $paginator = $this->backJobs->paginateForStaff($request->escapedSearch(), $user, $status, $request->perPage(), $request->page());

        return Inertia::render('backlog', [
            'backJobs' => [
                'data' => BackJobRowResource::collection($paginator->getCollection())->resolve($request),
                'meta' => [
                    'currentPage' => $paginator->currentPage(),
                    'lastPage' => $paginator->lastPage(),
                    'perPage' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                ],
            ],
            'filters' => [...$request->filters(), 'status' => $status],
            'statusOptions' => $options,
            'loggableInquiries' => $this->loggable($user),
            // Whom sales asks to approve a quotation; null when the dialog asks no one.
            'quotationApprovers' => QuotationApprovalRequests::approverOptions($user),
        ]);
    }

    public function show(Request $request, string $reference): Response
    {
        /** @var User $user */
        $user = $request->user();
        $backJob = $this->backJobs->findVisibleByReference($user, $reference) ?? abort(404);

        return Inertia::render('back-job-details', [
            'backJob' => (new BackJobDetailsResource($backJob))->resolve($request),
            'quotationApprovers' => QuotationApprovalRequests::approverOptions($user),
            // Online payments: requests to the client and their receipts; null for those who do not move payment.
            'onlinePayment' => $this->paymentPanel->forBackJob($user, $backJob),
        ]);
    }

    /**
     * The Status filter, as the Inquiry list's: All statuses; Needs my action
     * with how many, for a role a back job can wait on; then each group.
     *
     * @return list<array{value: string, label: string}>
     */
    private function statusOptions(User $user): array
    {
        $waiting = $this->backJobs->countWaitingOn($user);

        return [
            ['value' => 'all', 'label' => 'All statuses'],
            ...($waiting === null ? [] : [['value' => 'mine', 'label' => "Needs my action ({$waiting})"]]),
            // The owner's own: the quotations sales asked them to approve.
            ...($user->hasRole(Role::Owner->value) ? [['value' => EloquentBackJobRepository::AWAITING_MY_APPROVAL, 'label' => 'Awaiting my approval']] : []),
            ...array_map(fn (BackJobStatusGroup $group): array => ['value' => $group->value, 'label' => $group->label()], BackJobStatusGroup::cases()),
        ];
    }

    /**
     * The closed inquiries the Log dialog offers: none for whoever may not log.
     *
     * @return list<array{reference: string, label: string}>
     */
    private function loggable(User $user): array
    {
        if (! $user->can(Permission::BacklogCreate->value)) {
            return [];
        }

        return array_values($this->backJobs->loggableInquiries($user, null, self::LOGGABLE_LIMIT)
            ->map(fn (Inquiry $inquiry): array => [
                'reference' => $inquiry->reference,
                'label' => $inquiry->reference.' · '.($inquiry->clientRecord->full_name ?? $inquiry->client->name ?? '—'),
            ])
            ->all());
    }
}
