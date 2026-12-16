/*
 * What a back job's tracks may move to, as App\Services\BackJobStatusRules
 * says; the server applies the same rules and has the last word. Pure, with
 * no imports, for tests/js.
 */

export type BackJobTrack = 'sales' | 'payment' | 'process';

const SALES_NEXT: Record<string, readonly string[]> = {
    '': ['quoted'],
    quoted: ['revision', 'won', 'rejected'],
    revision: ['revision', 'won', 'rejected'],
    won: [],
    rejected: [],
};

const PAYMENT_NEXT: Record<string, readonly string[]> = {
    '': ['awaiting'],
    awaiting: ['partial', 'fully_paid'],
    partial: ['fully_paid'],
    fully_paid: [],
};

const PROCESS = ['in_progress', 'on_hold', 'delayed', 'completed'] as const;

/**
 * Where a track may move from `current`. Sales: quoted, then revision (again
 * and again), won or rejected. Payment: awaiting, then partial or fully paid.
 * Process: any value but the current one; completed is final.
 */
export const backJobTargets = (
    track: BackJobTrack,
    current: string | null,
): string[] => {
    if (track === 'sales') {
        return [...(SALES_NEXT[current ?? ''] ?? [])];
    }

    if (track === 'payment') {
        return [...(PAYMENT_NEXT[current ?? ''] ?? [])];
    }

    return current === 'completed'
        ? []
        : PROCESS.filter((value) => value !== current);
};

export const BACK_JOB_TITLE_MAX_LENGTH = 120;
export const BACK_JOB_CONCERN_MAX_LENGTH = 2000;
export const BACK_JOB_NOTE_MAX_LENGTH = 500;

/**
 * The visit being proposed starts in the future: `startsAt` and `now` as
 * milliseconds.
 */
export const isFutureVisit = (startsAt: number, now: number): boolean =>
    Number.isFinite(startsAt) && startsAt > now;

/** One file slot a move takes, in the shape StatusUpdateDialog reads. */
type BackJobSlot = {
    type:
        | 'quotation'
        | 'job_order'
        | 'billing_statement'
        | 'receipt'
        | 'invoice';
    label: string;
    multiple: boolean;
    required: boolean;
    clientVisible: boolean;
};

const slot = (
    type: BackJobSlot['type'],
    label: string,
    multiple = false,
): BackJobSlot => ({
    type,
    label,
    multiple,
    required: true,
    // A back job is staff only.
    clientVisible: false,
});

const isQuote = (to: string): boolean => to === 'quoted' || to === 'revision';
const isPayment = (to: string): boolean =>
    to === 'partial' || to === 'fully_paid';

/**
 * The files a sales or payment move takes, as BackJobStatusRules::
 * requiredFiles(): the quotation; the job order once won; the billing
 * statement; the receipts and the invoice.
 */
export const backJobFileGroups = (
    track: BackJobTrack,
    to: string,
): { label: string; slots: BackJobSlot[] }[] => {
    if (track === 'sales' && isQuote(to)) {
        return [
            { label: 'Quotation', slots: [slot('quotation', 'Quotation')] },
        ];
    }

    if (track === 'sales' && to === 'won') {
        return [
            { label: 'Job order', slots: [slot('job_order', 'Job order')] },
        ];
    }

    if (track === 'payment' && to === 'awaiting') {
        return [
            {
                label: 'Billing statement',
                slots: [slot('billing_statement', 'Billing statement')],
            },
        ];
    }

    if (track === 'payment' && isPayment(to)) {
        return [
            {
                label: 'Collection of receipts',
                slots: [
                    slot('receipt', 'Receipts', true),
                    slot('invoice', 'Invoice'),
                ],
            },
        ];
    }

    return [];
};

/** The amount a sales or payment move carries, as BackJobStatusRules::extraField(). */
export const backJobExtraField = (
    track: BackJobTrack,
    to: string,
): 'quotedTotal' | 'contractTotal' | 'amountReceived' | null => {
    if (track === 'sales' && isQuote(to)) {
        return 'quotedTotal';
    }

    if (track === 'payment' && to === 'awaiting') {
        return 'contractTotal';
    }

    return track === 'payment' && isPayment(to) ? 'amountReceived' : null;
};
