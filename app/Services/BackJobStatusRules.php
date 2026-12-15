<?php

namespace App\Services;

use App\Enums\BackJobDocumentType;
use App\Enums\BackJobProcessStatus;
use App\Enums\BackJobScope;
use App\Enums\InquiryStatusTrack;
use App\Enums\PaymentStatus;
use App\Enums\SalesStatus;
use App\Models\BackJob;

/**
 * What a back job allows now, whoever asks: the state each step needs. Who
 * may take the step is BackJobPolicy's, checked beside this. The Backlog
 * page's dialogs mirror it (resources/js/lib/back-job-rules.ts); this is the
 * one the server applies.
 *
 * - **Log** (the coordinator): only on a closed inquiry, with photos if any.
 * - **Edit** (the coordinator): until the scope is decided.
 * - **Cancel** (the coordinator, with a reason): until logistics works it and
 *   while no money is in (payment none or awaiting).
 * - **Scope** (the inquiry's sales handler): once, and final.
 * - **Sales** (out of scope only): quoted (with the quotation and its total),
 *   then revision (again and again), won or rejected; won and rejected are
 *   final, and rejected means the client declined.
 * - **Payment** (accounting, once won): awaiting (with the billing statement
 *   and the contract total), then partial or fully paid (receipts, invoice,
 *   the amount received); fully paid is final.
 * - **Hand off** (the coordinator): once in scope, or once paid (partly or in
 *   full).
 * - **Propose a visit** (any logistics member): once handed off, while none
 *   waits for the coordinator, and until it is completed.
 * - **Approve or reject a visit** (the coordinator): while one waits.
 * - **Process** (any logistics member): once a visit is approved. In
 *   progress, on hold and delayed move freely; completed is final.
 *
 * Nothing moves once it is cancelled, declined or completed.
 */
final class BackJobStatusRules
{
    public const NOTE_MAX_LENGTH = 500;

    public const TITLE_MAX_LENGTH = 120;

    public const CONCERN_MAX_LENGTH = 2000;

    public const QUOTED_TOTAL = 'quotedTotal';

    public const CONTRACT_TOTAL = 'contractTotal';

    public const AMOUNT_RECEIVED = 'amountReceived';

    /** How a payment accounting records was made (PaymentMethod::manual()), sent with the amount received. */
    public const PAYMENT_METHOD = 'paymentMethod';

    /** @var array<string, list<string>> */
    private const SALES_NEXT = [
        '' => ['quoted'],
        'quoted' => ['revision', 'won', 'rejected'],
        'revision' => ['revision', 'won', 'rejected'],
        'won' => [],
        'rejected' => [],
    ];

    /** @var array<string, list<string>> */
    private const PAYMENT_NEXT = [
        '' => ['awaiting'],
        'awaiting' => ['partial', 'fully_paid'],
        'partial' => ['fully_paid'],
        'fully_paid' => [],
    ];

    /** Whether it is still going: not cancelled, declined or completed. */
    public static function isOpen(BackJob $backJob): bool
    {
        return ! $backJob->isFinished();
    }

    public static function canEdit(BackJob $backJob): bool
    {
        return self::isOpen($backJob) && $backJob->scope === null;
    }

    /** Before logistics works it and while no money is in. */
    public static function canCancel(BackJob $backJob): bool
    {
        return self::isOpen($backJob)
            && $backJob->process_status === null
            && in_array($backJob->payment_status, [null, PaymentStatus::Awaiting], true);
    }

    public static function canDecideScope(BackJob $backJob): bool
    {
        return self::isOpen($backJob) && $backJob->scope === null;
    }

    /** In scope, or paid (partly or in full), and not handed off yet. */
    public static function canHandOff(BackJob $backJob): bool
    {
        return self::isOpen($backJob)
            && ! $backJob->isHandedOff()
            && ($backJob->scope === BackJobScope::InScope || self::isPaid($backJob));
    }

    /** Once handed off, while no visit waits for the coordinator. */
    public static function canProposeSchedule(BackJob $backJob): bool
    {
        return self::isOpen($backJob)
            && $backJob->isHandedOff()
            && $backJob->proposedSchedule() === null;
    }

    public static function canDecideSchedule(BackJob $backJob): bool
    {
        return self::isOpen($backJob) && $backJob->proposedSchedule() !== null;
    }

    /** Whether a partial or the full payment is in. */
    public static function isPaid(BackJob $backJob): bool
    {
        return in_array($backJob->payment_status, [PaymentStatus::Partial, PaymentStatus::FullyPaid], true);
    }

    /**
     * Where a track may move from `$current`, never including it but for a
     * revision after a revision.
     *
     * @return list<string>
     */
    public static function allowedTargets(InquiryStatusTrack $track, ?string $current): array
    {
        return match ($track) {
            InquiryStatusTrack::Sales => self::SALES_NEXT[$current ?? ''] ?? [],
            InquiryStatusTrack::Payment => self::PAYMENT_NEXT[$current ?? ''] ?? [],
            InquiryStatusTrack::Process => $current === BackJobProcessStatus::Completed->value
                ? []
                : array_values(array_filter(BackJobProcessStatus::values(), fn (string $value): bool => $value !== $current)),
        };
    }

    /**
     * Whether the back job's track can move now: it is open, the track has
     * started or may start (sales out of scope, payment once won, process
     * once a visit is approved), and a target exists.
     */
    public static function canMove(BackJob $backJob, InquiryStatusTrack $track): bool
    {
        if (! self::isOpen($backJob)) {
            return false;
        }

        $ready = match ($track) {
            InquiryStatusTrack::Sales => $backJob->scope === BackJobScope::OutOfScope,
            InquiryStatusTrack::Payment => $backJob->sales_status === SalesStatus::Won,
            InquiryStatusTrack::Process => $backJob->approvedSchedule() !== null,
        };

        return $ready && self::targetsFor($backJob, $track) !== [];
    }

    /** @return list<string> */
    public static function targetsFor(BackJob $backJob, InquiryStatusTrack $track): array
    {
        $targets = self::allowedTargets($track, $backJob->{$track->column()}?->value);

        // One quotation waits for the owner at a time, and none is won on the one it replaces.
        if ($track === InquiryStatusTrack::Sales && $backJob->awaitingQuotationApproval()) {
            $targets = array_values(array_diff($targets, [SalesStatus::Quoted->value, SalesStatus::Revision->value, SalesStatus::Won->value]));
        }

        return $targets;
    }

    /**
     * The files a move takes, as labelled groups of slots, as
     * InquiryStatusRules::requiredFiles() for an inquiry.
     *
     * @return list<array{label: string, slots: list<array{type: BackJobDocumentType, label: string, multiple: bool, required: bool}>}>
     */
    public static function requiredFiles(InquiryStatusTrack $track, string $to): array
    {
        return match (true) {
            $track === InquiryStatusTrack::Sales && self::isQuote($to) => [[
                'label' => 'Quotation',
                'slots' => [['type' => BackJobDocumentType::Quotation, 'label' => 'quotation', 'multiple' => false, 'required' => true]],
            ]],
            // The client approved the quotation: sales attaches the job order, as for an inquiry.
            $track === InquiryStatusTrack::Sales && $to === SalesStatus::Won->value => [[
                'label' => 'Job order',
                'slots' => [['type' => BackJobDocumentType::JobOrder, 'label' => 'job order', 'multiple' => false, 'required' => true]],
            ]],
            $track === InquiryStatusTrack::Payment && $to === PaymentStatus::Awaiting->value => [[
                'label' => 'Billing statement',
                'slots' => [['type' => BackJobDocumentType::BillingStatement, 'label' => 'billing statement', 'multiple' => false, 'required' => true]],
            ]],
            $track === InquiryStatusTrack::Payment && in_array($to, [PaymentStatus::Partial->value, PaymentStatus::FullyPaid->value], true) => [[
                'label' => 'Collection of receipts',
                'slots' => [
                    ['type' => BackJobDocumentType::Receipt, 'label' => 'receipts', 'multiple' => true, 'required' => true],
                    ['type' => BackJobDocumentType::Invoice, 'label' => 'invoice', 'multiple' => false, 'required' => true],
                ],
            ]],
            default => [],
        };
    }

    /** The amount a move has to carry, by its request key, or null. */
    public static function extraField(InquiryStatusTrack $track, string $to): ?string
    {
        return match (true) {
            $track === InquiryStatusTrack::Sales && self::isQuote($to) => self::QUOTED_TOTAL,
            $track === InquiryStatusTrack::Payment && $to === PaymentStatus::Awaiting->value => self::CONTRACT_TOTAL,
            $track === InquiryStatusTrack::Payment && in_array($to, [PaymentStatus::Partial->value, PaymentStatus::FullyPaid->value], true) => self::AMOUNT_RECEIVED,
            default => null,
        };
    }

    /** Whether a sales move sends a quotation: the first, or a revised one. */
    public static function isQuote(string $to): bool
    {
        return in_array($to, [SalesStatus::Quoted->value, SalesStatus::Revision->value], true);
    }
}
