<?php

namespace App\Http\Resources;

use App\Enums\BackJobDocumentType;
use App\Enums\BackJobHistoryTrack;
use App\Enums\BackJobScheduleStatus;
use App\Models\BackJob;
use App\Models\BackJobFile;
use App\Models\BackJobPayment;
use App\Models\BackJobSchedule;
use App\Models\BackJobStatusHistory;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * One back job on its own page: the row (BackJobRowResource) and the rest:
 * the concern and its photos, the scope decision, the visits that matter
 * (approved, waiting, and the last rejected one, so logistics reads why) and
 * the activity log. Staff only; a client never reads a back job.
 *
 * @mixin BackJob
 */
class BackJobDetailsResource extends BackJobRowResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $rejected = $this->schedules->filter(fn (BackJobSchedule $schedule): bool => $schedule->status === BackJobScheduleStatus::Rejected)->last();

        return [
            ...parent::toArray($request),
            'createdBy' => self::person($this->createdBy),
            'scopeDecision' => $this->scope === null ? null : [
                'by' => self::person($this->scopeDecidedBy),
                'at' => $this->scope_decided_at?->toIso8601String(),
                'note' => $this->scope_note,
            ],
            'salesHandler' => $this->inquiry->salesHandlers()->pluck('name')->implode(', ') ?: null,
            'handedOffAt' => $this->handed_off_at?->toIso8601String(),
            'cancelReason' => $this->cancel_reason,
            'completedAt' => $this->completed_at?->toIso8601String(),
            'rejectedVisit' => $rejected === null || $this->proposedSchedule() !== null ? null : [
                'startsAt' => $rejected->starts_at->toIso8601String(),
                'note' => $rejected->decision_note,
            ],
            'photos' => $this->files
                ->filter(fn (BackJobFile $file): bool => $file->document_type === BackJobDocumentType::ConcernPhoto)
                ->map(fn (BackJobFile $file): array => [
                    'id' => (string) $file->id,
                    'name' => $file->original_name,
                    'url' => route('backlog.files', [$this->reference, $file->stored_name]),
                    'format' => $file->formatLabel(),
                ])
                ->values()
                ->all(),
            // Release 2: the quotations, billing statement, receipts and invoices, newest first.
            ...self::money($this->resource),
            'history' => self::historyWithQuotations($this->resource),
            // Whoever may see it: the quotation waiting for the owner's approval.
            'pendingQuotation' => PendingQuotation::for($this->viewer($request), $this->resource),
        ];
    }

    /**
     * Release 2: its documents (quotations, billing statement, receipts,
     * invoices; newest first) and payments, as the back job's page and the
     * inquiry's Documents & payments tab read them. Needs `files` and
     * `payments` loaded.
     *
     * @return array{documents: list<array{id: string, type: string, revision: int|null, name: string, url: string, format: string, uploadedAt: string}>, payments: list<array{id: string, amount: string, method: string|null, at: string}>}
     */
    public static function money(BackJob $backJob): array
    {
        return [
            'documents' => array_values($backJob->files
                ->filter(fn (BackJobFile $file): bool => $file->document_type !== BackJobDocumentType::ConcernPhoto)
                ->sortByDesc('id')
                ->map(fn (BackJobFile $file): array => [
                    'id' => (string) $file->id,
                    'type' => $file->document_type->value,
                    'revision' => $file->revision,
                    'name' => $file->original_name,
                    'url' => route('backlog.files', [$backJob->reference, $file->stored_name]),
                    'format' => $file->formatLabel(),
                    'uploadedAt' => $file->created_at->toIso8601String(),
                ])
                ->all()),
            'payments' => array_values($backJob->payments
                ->map(fn (BackJobPayment $payment): array => [
                    'id' => (string) $payment->id,
                    'amount' => $payment->amount,
                    'method' => $payment->method?->label(),
                    'at' => $payment->received_at->toIso8601String(),
                ])
                ->all()),
        ];
    }

    /**
     * Its activity log, oldest first, as the inquiry's activity log reads.
     *
     * @return list<array{track: string, status: string|null, from: string|null, at: string, by: array{name: string, roleLabel: string|null}|null, note: string|null, subject: string|null, visit: array{startsAt: string, endsAt: string|null}|null}>
     */
    public static function history(BackJob $backJob): array
    {
        return array_values($backJob->history->map(fn (BackJobStatusHistory $entry): array => [
            'track' => $entry->track->value,
            'status' => $entry->to_status,
            'from' => $entry->from_status,
            'at' => $entry->changed_at->toIso8601String(),
            'by' => self::person($entry->changedBy),
            'note' => $entry->note,
            'subject' => $entry->subject?->name,
            'visit' => $entry->track === BackJobHistoryTrack::Schedule && $entry->schedule !== null
                ? ['startsAt' => $entry->schedule->starts_at->toIso8601String(), 'endsAt' => $entry->schedule->ends_at?->toIso8601String()]
                : null,
        ])->all());
    }

    /**
     * The activity log with the quotations submitted for the owner, and the
     * decisions on them, in time order. Needs `quotationApprovals` loaded.
     *
     * @return list<array<string, mixed>>
     */
    private static function historyWithQuotations(BackJob $backJob): array
    {
        $entries = self::history($backJob);

        foreach ($backJob->quotationApprovals as $approval) {
            foreach (PendingQuotation::activity($approval) as $entry) {
                $entries[] = [...$entry, 'from' => null, 'subject' => null, 'visit' => null];
            }
        }

        usort($entries, fn (array $a, array $b): int => $a['at'] <=> $b['at']);

        return $entries;
    }

    private function viewer(Request $request): User
    {
        /** @var User */
        return $request->user();
    }

    /** @return array{name: string, roleLabel: string|null}|null */
    private static function person(?User $user): ?array
    {
        return $user === null ? null : ['name' => $user->name, 'roleLabel' => $user->primaryRole()?->label()];
    }
}
