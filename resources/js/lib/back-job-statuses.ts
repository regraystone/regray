/*
 * A back job's statuses, as the Backlog page and the inquiry's Back jobs tab
 * show them: the one status it is shown at (App\Enums\BackJobStatus, from
 * App\Services\BackJobStatusCalculator), its scope, its process values, and
 * the Backlog tabs. Pure, for tests/js. The colours are the inquiry statuses'
 * (inquiry-statuses.ts) so the same stage reads the same everywhere.
 */
import type { StatusTone } from './inquiry-statuses';

export type BackJobStatus =
    | 'awaiting_scope'
    | 'for_quotation'
    | 'quoted'
    | 'revision'
    | 'awaiting_payment'
    | 'for_logistics'
    | 'with_logistics'
    | 'schedule_proposed'
    | 'schedule_rejected'
    | 'scheduled'
    | 'in_progress'
    | 'on_hold'
    | 'delayed'
    | 'completed'
    | 'declined'
    | 'cancelled';

export type BackJobScope = 'in_scope' | 'out_of_scope';

export type BackJobProcessStatus =
    | 'in_progress'
    | 'on_hold'
    | 'delayed'
    | 'completed';

export type BackJobStatusGroup =
    | 'open'
    | 'scheduling'
    | 'in_progress'
    | 'completed'
    | 'cancelled';

export const BACK_JOB_STATUS_LABELS: Record<BackJobStatus, string> = {
    awaiting_scope: 'Awaiting scope',
    for_quotation: 'For quotation',
    quoted: 'Quoted',
    revision: 'Revision',
    awaiting_payment: 'Awaiting payment',
    for_logistics: 'For logistics',
    with_logistics: 'With logistics',
    schedule_proposed: 'Schedule proposed',
    schedule_rejected: 'Schedule rejected',
    scheduled: 'Scheduled',
    in_progress: 'In progress',
    on_hold: 'On hold',
    delayed: 'Delayed',
    completed: 'Completed',
    declined: 'Declined',
    cancelled: 'Cancelled',
};

export const BACK_JOB_SCOPE_LABELS: Record<BackJobScope, string> = {
    in_scope: 'In scope',
    out_of_scope: 'Out of scope',
};

export const BACK_JOB_PROCESS_LABELS: Record<BackJobProcessStatus, string> = {
    in_progress: 'In progress',
    on_hold: 'On hold',
    delayed: 'Delayed',
    completed: 'Completed',
};

const TONES: Record<BackJobStatus, StatusTone> = {
    awaiting_scope: 'slate',
    for_quotation: 'blue',
    quoted: 'violet',
    revision: 'purple',
    awaiting_payment: 'amber',
    for_logistics: 'sky',
    with_logistics: 'cyan',
    schedule_proposed: 'yellow',
    schedule_rejected: 'rose',
    scheduled: 'teal',
    in_progress: 'orange',
    on_hold: 'amber',
    delayed: 'rose',
    completed: 'green',
    declined: 'red',
    cancelled: 'red',
};

export const backJobStatusTone = (status: BackJobStatus): StatusTone =>
    TONES[status];

/** The Backlog tab a status is under, as BackJobStatus::group() says. */
export const BACK_JOB_STATUS_GROUPS: Record<BackJobStatus, BackJobStatusGroup> =
    {
        awaiting_scope: 'open',
        for_quotation: 'open',
        quoted: 'open',
        revision: 'open',
        awaiting_payment: 'open',
        for_logistics: 'open',
        with_logistics: 'scheduling',
        schedule_proposed: 'scheduling',
        schedule_rejected: 'scheduling',
        scheduled: 'scheduling',
        in_progress: 'in_progress',
        on_hold: 'in_progress',
        delayed: 'in_progress',
        completed: 'completed',
        declined: 'cancelled',
        cancelled: 'cancelled',
    };

/** Over for good: completed, declined or cancelled. */
export const isFinishedBackJob = (status: BackJobStatus): boolean =>
    status === 'completed' || status === 'declined' || status === 'cancelled';

/** The parts of a log entry its label reads. */
type ActivityParts = {
    track: string;
    status: string | null;
    subject: string | null;
};

const SALES_ACTIVITY: Record<string, string> = {
    quoted: 'Quoted',
    revision: 'Revision',
    won: 'Client approved the quotation',
    rejected: 'Client declined the quotation',
};

const PAYMENT_ACTIVITY: Record<string, string> = {
    awaiting: 'Billed',
    partial: 'Partly paid',
    fully_paid: 'Fully paid',
};

/** A sales or payment target, as the move dialog lists it. */
export const BACK_JOB_TRACK_LABELS: Record<string, string> = {
    quoted: 'Quoted',
    revision: 'Revision',
    won: 'Won',
    rejected: 'Rejected',
    awaiting: 'Awaiting payment (billed)',
    partial: 'Partially paid',
    fully_paid: 'Fully paid',
};

const QUOTATION_APPROVAL_LABELS: Record<string, string> = {
    submitted: 'Quotation submitted for approval',
    approved: 'Quotation approved by the owner',
    rejected: 'Quotation rejected by the owner',
    withdrawn: 'Quotation withdrawn',
};

const SCHEDULE_LABELS: Record<string, string> = {
    proposed: 'Visit proposed',
    approved: 'Visit approved',
    rejected: 'Visit rejected',
};

/** One entry of a back job's activity log, as it reads there. */
export const backJobActivityLabel = ({
    track,
    status,
    subject,
}: ActivityParts): string => {
    switch (track) {
        case 'logged':
            return 'Back job logged';
        case 'edited':
            return 'Concern edited';
        case 'scope':
            return status === 'in_scope'
                ? 'Marked in scope'
                : 'Marked out of scope';
        case 'assignment':
            return status === 'logistics'
                ? 'Given to logistics'
                : `Coordinator changed${subject ? `: ${subject}` : ''}`;
        case 'schedule':
            return SCHEDULE_LABELS[status ?? ''] ?? 'Visit updated';
        case 'process':
            return `Logistics: ${BACK_JOB_PROCESS_LABELS[status as BackJobProcessStatus] ?? status}`;
        case 'cancelled':
            return 'Cancelled';
        case 'sales':
            return SALES_ACTIVITY[status ?? ''] ?? 'Quotation updated';
        case 'payment':
            return PAYMENT_ACTIVITY[status ?? ''] ?? 'Payment updated';
        case 'quotation':
            return (
                QUOTATION_APPROVAL_LABELS[status ?? ''] ?? 'Quotation updated'
            );
        default:
            return track;
    }
};
