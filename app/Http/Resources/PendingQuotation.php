<?php

namespace App\Http\Resources;

use App\Models\BackJob;
use App\Models\Inquiry;
use App\Models\QuotationApproval;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * A quotation waiting for the owner's approval, as the inquiry's and the back
 * job's pages show it to whoever may see it (viewPendingQuotation): what it
 * asks for, who submitted it, its PDF, and whether the viewer may decide on
 * it or withdraw it. Null for anyone else, and when none is waiting.
 */
final class PendingQuotation
{
    /**
     * Expects `quotationApprovals` (with `requestedBy`) loaded.
     *
     * @return array{id: int, toStatus: string, revision: int, quotedTotal: string, note: string, requestedBy: string|null, requestedAt: string, approver: string|null, file: array{id: string, name: string, sizeBytes: int, mimeType: string, url: string, previewable: bool, uploadedAt: string, format: string}, canDecide: bool, canWithdraw: bool}|null
     */
    public static function for(User $viewer, Inquiry|BackJob $subject): ?array
    {
        $approval = $subject->quotationApprovals->first(fn (QuotationApproval $approval): bool => $approval->isPending());
        $gate = Gate::forUser($viewer);

        if ($approval === null || $viewer->isClient() || $gate->denies('viewPendingQuotation', $subject)) {
            return null;
        }

        return [
            'id' => $approval->id,
            'toStatus' => $approval->to_status->value,
            'revision' => ($subject->quote_revision ?? 0) + 1,
            'quotedTotal' => $approval->quoted_total,
            'note' => $approval->note,
            'requestedBy' => $approval->requestedBy?->name,
            'requestedAt' => $approval->requested_at->toIso8601String(),
            // The owner sales asked; null when the studio had none (the admin decides).
            'approver' => $approval->approver?->name,
            // As the details page's file rows read a stored file.
            'file' => [
                'id' => "approval-{$approval->id}",
                'name' => $approval->original_name,
                'sizeBytes' => $approval->size_bytes,
                'mimeType' => $approval->mime_type,
                'url' => route($subject instanceof BackJob ? 'backlog.quotation-approvals.file' : 'inquiries.quotation-approvals.file', ['reference' => $subject->reference, 'approval' => $approval->id], absolute: false),
                'previewable' => $approval->mime_type === 'application/pdf',
                'uploadedAt' => $approval->requested_at->toIso8601String(),
                'format' => $approval->mime_type === 'application/pdf' ? 'PDF' : (strtoupper(pathinfo($approval->stored_name, PATHINFO_EXTENSION)) ?: 'FILE'),
            ],
            'canDecide' => $gate->allows('decideQuotation', $subject),
            'canWithdraw' => $gate->allows('withdrawQuotation', $subject),
        ];
    }

    /**
     * A submitted quotation on staff's activity log: its submission, with the
     * note, and the decision once there is one (a rejection with its reason).
     *
     * @return list<array{track: string, status: string, at: string, by: array{name: string, roleLabel: string|null}|null, note: string|null}>
     */
    public static function activity(QuotationApproval $approval): array
    {
        $entries = [[
            'track' => 'quotation',
            'status' => 'submitted',
            'at' => $approval->requested_at->toIso8601String(),
            'by' => self::person($approval->requestedBy),
            'note' => $approval->note,
        ]];

        if ($approval->decided_at !== null) {
            $entries[] = [
                'track' => 'quotation',
                'status' => $approval->status->value,
                'at' => $approval->decided_at->toIso8601String(),
                'by' => self::person($approval->decidedBy),
                'note' => $approval->decision_note,
            ];
        }

        return $entries;
    }

    /** @return array{name: string, roleLabel: string|null}|null */
    private static function person(?User $user): ?array
    {
        return $user === null ? null : ['name' => $user->name, 'roleLabel' => $user->primaryRole()?->label()];
    }
}
