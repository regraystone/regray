<?php

namespace App\Http\Resources;

use App\Enums\InquiryStatusTrack;
use App\Models\BackJob;
use App\Models\User;
use App\Services\BackJobStatusRules;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * One back job as a row of the Backlog list, or a card of an inquiry's Back
 * jobs tab, with the steps this viewer may take on it now (`actions`): who
 * may (BackJobPolicy) and what its state allows (BackJobStatusRules), the
 * same two answers the server checks again.
 *
 * Expects the inquiry (with its client), the coordinator, logistics and the
 * schedules loaded (BackJobRepositoryInterface).
 *
 * @mixin BackJob
 */
class BackJobRowResource extends JsonResource
{
    /**
     * @return array{reference: string, title: string, concern: string, inquiry: array{reference: string, client: string}, scope: string|null, status: string, coordinator: array{id: int, name: string}, logistics: string|null, visit: array{startsAt: string, endsAt: string|null}|null, proposedVisit: array{id: int, startsAt: string, endsAt: string|null, note: string|null}|null, salesStatus: string|null, paymentStatus: string|null, processStatus: string|null, salesTargets: list<string>, awaitingQuotationApproval: bool, paymentTargets: list<string>, quotedTotal: string|null, contractTotal: string|null, paidTotal: string, processTargets: list<string>, createdAt: string, lastChangedAt: string, actions: list<string>}
     */
    public function toArray(Request $request): array
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $approved = $this->approvedSchedule();
        $proposed = $this->proposedSchedule();
        $lastChanged = $this->getAttribute('last_changed_at');

        return [
            'reference' => $this->reference,
            'title' => $this->title,
            'concern' => $this->concern,
            'inquiry' => [
                'reference' => $this->inquiry->reference,
                'client' => $this->inquiry->clientRecord->full_name ?? $this->inquiry->client->name ?? '—',
            ],
            'scope' => $this->scope?->value,
            'status' => $this->status->value,
            'coordinator' => ['id' => $this->coordinator->id, 'name' => $this->coordinator->name],
            'logistics' => $this->logistics?->name,
            'visit' => $approved === null ? null : ['startsAt' => $approved->starts_at->toIso8601String(), 'endsAt' => $approved->ends_at?->toIso8601String()],
            'proposedVisit' => $proposed === null ? null : [
                'id' => $proposed->id,
                'startsAt' => $proposed->starts_at->toIso8601String(),
                'endsAt' => $proposed->ends_at?->toIso8601String(),
                'note' => $proposed->proposal_note,
            ],
            'salesStatus' => $this->sales_status?->value,
            'paymentStatus' => $this->payment_status?->value,
            'processStatus' => $this->process_status?->value,
            'salesTargets' => BackJobStatusRules::targetsFor($this->resource, InquiryStatusTrack::Sales),
            // A quotation waits for the owner's approval: no other quote, and no win, until it is decided.
            'awaitingQuotationApproval' => $this->resource->awaitingQuotationApproval(),
            'paymentTargets' => BackJobStatusRules::targetsFor($this->resource, InquiryStatusTrack::Payment),
            'quotedTotal' => $this->quoted_total,
            'contractTotal' => $this->contract_total,
            'paidTotal' => number_format((float) ($this->getAttribute('paid_total') ?? 0), 2, '.', ''),
            'processTargets' => BackJobStatusRules::targetsFor($this->resource, InquiryStatusTrack::Process),
            'createdAt' => $this->created_at->toIso8601String(),
            'lastChangedAt' => is_string($lastChanged) ? Carbon::parse($lastChanged)->toIso8601String() : $this->updated_at->toIso8601String(),
            'actions' => self::actionsFor($viewer, $this->resource),
        ];
    }

    /** @return list<string> */
    public static function actionsFor(User $viewer, BackJob $backJob): array
    {
        $gate = Gate::forUser($viewer);
        $checks = [
            'edit' => fn (): bool => BackJobStatusRules::canEdit($backJob) && $gate->allows('update', $backJob),
            'scope' => fn (): bool => BackJobStatusRules::canDecideScope($backJob) && $gate->allows('decideScope', $backJob),
            'handOff' => fn (): bool => BackJobStatusRules::canHandOff($backJob) && $gate->allows('handOff', $backJob),
            'propose' => fn (): bool => BackJobStatusRules::canProposeSchedule($backJob) && $gate->allows('proposeSchedule', $backJob),
            'decideSchedule' => fn (): bool => BackJobStatusRules::canDecideSchedule($backJob) && $gate->allows('decideSchedule', $backJob),
            'status.sales' => fn (): bool => BackJobStatusRules::canMove($backJob, InquiryStatusTrack::Sales) && $gate->allows('updateStatus', [$backJob, InquiryStatusTrack::Sales]),
            'status.payment' => fn (): bool => BackJobStatusRules::canMove($backJob, InquiryStatusTrack::Payment) && $gate->allows('updateStatus', [$backJob, InquiryStatusTrack::Payment]),
            'process' => fn (): bool => BackJobStatusRules::canMove($backJob, InquiryStatusTrack::Process) && $gate->allows('updateStatus', [$backJob, InquiryStatusTrack::Process]),
            'cancel' => fn (): bool => BackJobStatusRules::canCancel($backJob) && $gate->allows('cancel', $backJob),
        ];

        return array_keys(array_filter(array_map(fn (\Closure $check): bool => $check(), $checks)));
    }
}
