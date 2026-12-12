import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import ConfirmDialog from '@/components/confirm-dialog';
import EmptyState from '@/components/empty-state';
import InputError from '@/components/input-error';
import PageHeader from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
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
import { Textarea } from '@/components/ui/textarea';
import { formatDate } from '@/lib/format-date';
import { formatPesoCentavos, formatPoints } from '@/lib/rewards';
import { cn } from '@/lib/utils';
import { approve, decline } from '@/routes/redemptions';
import type { RedemptionRow } from '@/types/rewards';

type RedemptionsPageProps = {
    pending: RedemptionRow[];
    decided: RedemptionRow[];
    /** What each waiting client has left to redeem, by client record id. */
    available: Record<number, number>;
    canDecide: boolean;
};

/**
 * Redemptions: clients' requests to redeem Regray Rewards points. The waiting
 * ones first, oldest first, each with what the client has left; admin and
 * accounting approve them, or decline them with a reason the client is told.
 * Below, the latest decided.
 */
export default function Redemptions({
    pending,
    decided,
    available,
    canDecide,
}: RedemptionsPageProps) {
    const [approving, setApproving] = useState<RedemptionRow | null>(null);
    const [declining, setDeclining] = useState<RedemptionRow | null>(null);
    const [processing, setProcessing] = useState(false);
    const errors = usePage().props.errors as Record<string, string>;
    const declineForm = useForm({ reason: '' });

    const confirmApprove = () => {
        if (approving === null) {
            return;
        }

        router.post(
            approve.url({ redemption: approving.id }),
            {},
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => {
                    setProcessing(false);
                    setApproving(null);
                },
            },
        );
    };

    const submitDecline = (event: FormEvent) => {
        event.preventDefault();

        if (declining === null) {
            return;
        }

        declineForm.post(decline.url({ redemption: declining.id }), {
            preserveScroll: true,
            onSuccess: () => {
                declineForm.reset();
                setDeclining(null);
            },
        });
    };

    return (
        <div className="w-full min-w-0">
            <Head title="Redemptions" />
            <PageHeader
                title="Redemptions"
                subtitle="Clients' requests to redeem their Regray Rewards points"
            />

            {errors.redemption ? (
                <p
                    role="alert"
                    className="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200"
                >
                    {errors.redemption}
                </p>
            ) : null}

            <section aria-labelledby="redemptions-pending" className="mb-10">
                <h2
                    id="redemptions-pending"
                    className="mb-3 text-lg font-semibold"
                >
                    Waiting for approval ({pending.length})
                </h2>
                {pending.length === 0 ? (
                    <EmptyState
                        title="No requests waiting"
                        description="When a client asks to redeem points, their request shows here."
                    />
                ) : (
                    <ul className="flex flex-col gap-3">
                        {pending.map((row) => (
                            <li key={row.id}>
                                <RedemptionCard
                                    row={row}
                                    left={available[row.clientId]}
                                >
                                    {canDecide ? (
                                        <div className="flex gap-2">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() => {
                                                    declineForm.clearErrors();
                                                    setDeclining(row);
                                                }}
                                            >
                                                Decline
                                            </Button>
                                            <Button
                                                type="button"
                                                onClick={() =>
                                                    setApproving(row)
                                                }
                                            >
                                                Approve
                                            </Button>
                                        </div>
                                    ) : null}
                                </RedemptionCard>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section aria-labelledby="redemptions-decided">
                <h2
                    id="redemptions-decided"
                    className="mb-3 text-lg font-semibold"
                >
                    Recently decided
                </h2>
                {decided.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Nothing decided yet.
                    </p>
                ) : (
                    <ul className="flex flex-col gap-3">
                        {decided.map((row) => (
                            <li key={row.id}>
                                <RedemptionCard row={row} />
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <ConfirmDialog
                open={approving !== null}
                onOpenChange={(open) => !open && setApproving(null)}
                title="Approve this request?"
                description={
                    approving === null
                        ? ''
                        : `${approving.client} redeems ${formatPoints(approving.points)} points (${formatPesoCentavos(approving.valueCentavos)}) for ${approving.reward.toLowerCase()}. Apply the reward on their project, then approve. The client is told.`
                }
                confirmLabel="Approve"
                cancelLabel="Not yet"
                onConfirm={confirmApprove}
                processing={processing}
            />

            <Dialog
                open={declining !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeclining(null);
                    }
                }}
            >
                <DialogContent>
                    <form
                        onSubmit={submitDecline}
                        className="flex flex-col gap-4"
                    >
                        <DialogHeader>
                            <DialogTitle>Decline this request?</DialogTitle>
                            <DialogDescription>
                                {declining === null
                                    ? ''
                                    : `${formatPoints(declining.points)} points go back to ${declining.client}'s account. They are told why.`}
                            </DialogDescription>
                        </DialogHeader>
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="decline-reason">Reason</Label>
                            <Textarea
                                id="decline-reason"
                                maxLength={500}
                                value={declineForm.data.reason}
                                onChange={(event) =>
                                    declineForm.setData(
                                        'reason',
                                        event.target.value,
                                    )
                                }
                                required
                            />
                            <InputError message={declineForm.errors.reason} />
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setDeclining(null)}
                            >
                                Keep request
                            </Button>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={declineForm.processing}
                            >
                                Decline
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}

const STATUS_STYLES: Record<RedemptionRow['status'], string> = {
    pending:
        'bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-100',
    approved:
        'bg-emerald-100 text-emerald-900 dark:bg-emerald-900/40 dark:text-emerald-100',
    declined: 'bg-muted text-muted-foreground',
};

const STATUS_LABELS: Record<RedemptionRow['status'], string> = {
    pending: 'Waiting',
    approved: 'Approved',
    declined: 'Declined',
};

/** One request: who, what, how many points and when, and its actions. */
const RedemptionCard = ({
    row,
    left,
    children,
}: {
    row: RedemptionRow;
    left?: number;
    children?: ReactNode;
}) => (
    <article
        className="flex flex-col gap-3 rounded-lg border bg-card p-4 sm:flex-row sm:items-center sm:justify-between"
        data-testid="redemption"
    >
        <div className="min-w-0 flex-1">
            <div className="flex flex-wrap items-center gap-2">
                <p className="font-semibold">{row.client}</p>
                <Badge
                    variant="outline"
                    className={cn('border-0', STATUS_STYLES[row.status])}
                >
                    {STATUS_LABELS[row.status]}
                </Badge>
            </div>
            <p className="text-sm text-muted-foreground">
                {row.contact ?? 'No contact on file'} · Asked{' '}
                {formatDate(row.requestedAt)}
            </p>
            <p className="mt-2">
                <span className="font-medium">{row.reward}</span> ·{' '}
                {formatPoints(row.points)} points (
                {formatPesoCentavos(row.valueCentavos)})
            </p>
            {row.note ? <p className="mt-1 text-sm">“{row.note}”</p> : null}
            {left !== undefined ? (
                <p className="mt-1 text-sm text-muted-foreground">
                    {formatPoints(left)} points left to redeem after their
                    requests
                </p>
            ) : null}
            {row.status !== 'pending' ? (
                <p className="mt-1 text-sm text-muted-foreground">
                    {STATUS_LABELS[row.status]}
                    {row.decidedBy ? ` by ${row.decidedBy}` : ''}
                    {row.decidedAt ? ` on ${formatDate(row.decidedAt)}` : ''}
                    {row.declineReason ? `: ${row.declineReason}` : ''}
                </p>
            ) : null}
        </div>
        {children}
    </article>
);
