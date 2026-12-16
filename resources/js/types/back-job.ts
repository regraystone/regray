import type { PendingQuotation } from '@/components/quotation-approval-panel';
import type {
    BackJobProcessStatus,
    BackJobScope,
    BackJobStatus,
} from '@/lib/back-job-statuses';

/** A step a viewer may take on a back job now, as BackJobRowResource sends it. */
export type BackJobAction =
    | 'status.sales'
    | 'status.payment'
    | 'edit'
    | 'scope'
    | 'handOff'
    | 'propose'
    | 'decideSchedule'
    | 'process'
    | 'cancel';

export type BackJobVisit = { startsAt: string; endsAt: string | null };

/** One back job as a Backlog row, or a card of an inquiry's Back jobs tab. */
export type BackJobRow = {
    reference: string;
    title: string;
    concern: string;
    inquiry: { reference: string; client: string };
    scope: BackJobScope | null;
    status: BackJobStatus;
    coordinator: { id: number; name: string };
    logistics: string | null;
    /** The approved visit. */
    visit: BackJobVisit | null;
    /** The visit waiting for the coordinator. */
    proposedVisit: (BackJobVisit & { id: number; note: string | null }) | null;
    salesStatus: string | null;
    paymentStatus: string | null;
    processStatus: BackJobProcessStatus | null;
    salesTargets: string[];
    /** A quotation waits for the owner's approval: no other quote, and no win, until it is decided. */
    awaitingQuotationApproval: boolean;
    paymentTargets: string[];
    quotedTotal: string | null;
    contractTotal: string | null;
    paidTotal: string;
    processTargets: BackJobProcessStatus[];
    createdAt: string;
    lastChangedAt: string;
    actions: BackJobAction[];
};

export type BackJobPerson = { name: string; roleLabel: string | null };

/** One entry of a back job's activity log. */
export type BackJobHistoryEntry = {
    track:
        | 'logged'
        | 'edited'
        | 'scope'
        | 'sales'
        | 'payment'
        | 'process'
        | 'assignment'
        | 'schedule'
        | 'cancelled'
        /** A quotation submitted for the owner's approval, and what became of it. */
        | 'quotation';
    status: string | null;
    from: string | null;
    at: string;
    by: BackJobPerson | null;
    note: string | null;
    subject: string | null;
    visit: BackJobVisit | null;
};

/** One back job on its own page (BackJobDetailsResource). */
export type BackJobDetails = BackJobRow & {
    createdBy: BackJobPerson | null;
    scopeDecision: {
        by: BackJobPerson | null;
        at: string | null;
        note: string | null;
    } | null;
    salesHandler: string | null;
    handedOffAt: string | null;
    cancelReason: string | null;
    completedAt: string | null;
    rejectedVisit: { startsAt: string; note: string | null } | null;
    photos: { id: string; name: string; url: string; format: string }[];
    documents: {
        id: string;
        type:
            | 'quotation'
            | 'job_order'
            | 'billing_statement'
            | 'receipt'
            | 'invoice';
        revision: number | null;
        name: string;
        url: string;
        format: string;
        uploadedAt: string;
    }[];
    /** Each payment, with how it was made ("Cash", "Bank transfer", "Check", "Online"; null on payments from before). */
    payments: {
        id: string;
        amount: string;
        method: string | null;
        at: string;
    }[];
    history: BackJobHistoryEntry[];
    /** The quotation waiting for the owner's approval, for whoever may see it. */
    pendingQuotation: PendingQuotation | null;
};
