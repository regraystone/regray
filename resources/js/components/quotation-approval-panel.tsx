import { router } from '@inertiajs/react';
import { useState } from 'react';
import { AwaitingApprovalBadge } from '@/components/awaiting-approval-badge';
import { InquiryFileRow } from '@/components/inquiry-file-row';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { formatDate } from '@/lib/format-date';
import type { StoredInquiryFile } from '@/types/quote';

/**
 * A quotation sales submitted that waits for the owner's approval, as
 * `PendingQuotation` sends it to whoever may see it. Null for anyone else.
 */
export type PendingQuotation = {
    id: number;
    toStatus: 'quoted' | 'revision';
    /** The revision it becomes once approved. */
    revision: number;
    quotedTotal: string;
    note: string;
    requestedBy: string | null;
    requestedAt: string;
    /** The owner sales asked to approve it; null when the studio had none. */
    approver: string | null;
    file: StoredInquiryFile;
    /** The owner (and the admin): approve or reject it. */
    canDecide: boolean;
    /** Sales: take it back before the owner decides. */
    canWithdraw: boolean;
};

/** The three things that can be done with it, each posted to its own route. */
export type PendingQuotationUrls = {
    approve: string;
    reject: string;
    withdraw: string;
};

type Decision = 'approve' | 'reject' | 'withdraw';

const REASON_MAX_LENGTH = 500;

const peso = (amount: string): string =>
    `₱${Number(amount).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })}`;

const COPY: Record<
    Decision,
    { title: string; description: string; confirm: string }
> = {
    approve: {
        title: 'Approve quotation',
        description:
            'The quotation is sent and the status moves on. On an inquiry, the client is told and sees it on their page.',
        confirm: 'Approve',
    },
    reject: {
        title: 'Reject quotation',
        description:
            'Nothing is sent and the status stays as it is. Sales is told your reason and submits a corrected one.',
        confirm: 'Reject',
    },
    withdraw: {
        title: 'Withdraw quotation',
        description:
            'The owner no longer needs to decide on it. You can submit another one afterwards.',
        confirm: 'Withdraw',
    },
};

/**
 * The quotation waiting for the owner, on an inquiry's or a back job's page:
 * its PDF, total and note, who submitted it, and Approve and Reject for the
 * owner, or Withdraw for sales. The server checks again who may and whether it
 * is still waiting.
 */
export const QuotationApprovalPanel = ({
    pending,
    urls,
}: {
    pending: PendingQuotation;
    urls: PendingQuotationUrls;
}) => {
    const [decision, setDecision] = useState<Decision | null>(null);
    const [reason, setReason] = useState('');
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const open = (next: Decision) => {
        setDecision(next);
        setReason('');
        setError(null);
    };

    const canConfirm =
        decision !== null && (decision !== 'reject' || reason.trim() !== '');

    const confirm = () => {
        if (decision === null || !canConfirm || saving) {
            return;
        }

        router.post(
            urls[decision],
            decision === 'reject' ? { reason: reason.trim() } : {},
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => setDecision(null),
                onError: (bag) => setError(Object.values(bag)[0] ?? null),
            },
        );
    };

    const copy = decision === null ? null : COPY[decision];

    return (
        <section
            aria-labelledby="pending-quotation-title"
            className="mb-6 rounded-md border border-sidebar-border bg-background"
            data-testid="pending-quotation"
        >
            <div className="flex flex-wrap items-center gap-3 px-4 py-3 sm:px-5">
                <h2
                    id="pending-quotation-title"
                    className="min-w-0 flex-1 text-sm font-bold tracking-[0.08em] uppercase"
                >
                    {pending.toStatus === 'revision'
                        ? `Revised quotation · Rev ${pending.revision}`
                        : `Quotation · Rev ${pending.revision}`}
                </h2>
                <AwaitingApprovalBadge />
            </div>

            <div className="space-y-4 border-t border-sidebar-border p-4 sm:p-5">
                <dl className="grid gap-3 text-sm sm:grid-cols-3">
                    <div>
                        <dt className="text-secondary-foreground">
                            Quoted total
                        </dt>
                        <dd className="font-bold">
                            {peso(pending.quotedTotal)}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-secondary-foreground">
                            Submitted by
                        </dt>
                        <dd>
                            {pending.requestedBy ?? 'A former staff member'}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-secondary-foreground">Submitted</dt>
                        <dd>{formatDate(pending.requestedAt)}</dd>
                    </div>
                    <div>
                        <dt className="text-secondary-foreground">
                            Waiting for
                        </dt>
                        <dd>{pending.approver ?? 'An owner or admin'}</dd>
                    </div>
                </dl>

                <p className="text-sm whitespace-pre-line">{pending.note}</p>

                <ul>
                    <InquiryFileRow file={pending.file} heading="Quotation" />
                </ul>

                {pending.canDecide || pending.canWithdraw ? (
                    <div className="flex flex-wrap justify-end gap-2">
                        {pending.canWithdraw && !pending.canDecide ? (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => open('withdraw')}
                            >
                                Withdraw
                            </Button>
                        ) : null}
                        {pending.canDecide ? (
                            <>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => open('reject')}
                                >
                                    Reject
                                </Button>
                                <Button
                                    type="button"
                                    onClick={() => open('approve')}
                                >
                                    Approve
                                </Button>
                            </>
                        ) : null}
                    </div>
                ) : (
                    <p className="text-sm text-secondary-foreground">
                        The owner approves it before it reaches the client.
                    </p>
                )}
            </div>

            <Dialog
                open={decision !== null}
                onOpenChange={(next) => !saving && !next && setDecision(null)}
            >
                <DialogContent data-testid="pending-quotation-dialog">
                    <DialogHeader>
                        <DialogTitle className="text-2xl font-bold tracking-[-0.03em]">
                            {copy?.title}
                        </DialogTitle>
                        <DialogDescription>
                            {copy?.description}
                        </DialogDescription>
                    </DialogHeader>

                    {decision === 'reject' ? (
                        <div className="space-y-2">
                            <Label
                                htmlFor="pending-quotation-reason"
                                className="text-sm font-bold tracking-[0.05em] uppercase"
                            >
                                Reason
                            </Label>
                            <Textarea
                                id="pending-quotation-reason"
                                value={reason}
                                maxLength={REASON_MAX_LENGTH}
                                onChange={(event) =>
                                    setReason(event.target.value)
                                }
                                placeholder="What sales should correct"
                            />
                        </div>
                    ) : null}

                    {error ? (
                        <p className="text-sm text-destructive" role="alert">
                            {error}
                        </p>
                    ) : null}

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={saving}
                            onClick={() => setDecision(null)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="button"
                            variant={
                                decision === 'approve'
                                    ? 'default'
                                    : 'destructive'
                            }
                            disabled={!canConfirm || saving}
                            onClick={confirm}
                        >
                            {saving ? <Spinner /> : null}
                            {copy?.confirm}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </section>
    );
};
