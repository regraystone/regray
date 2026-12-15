import { Link, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import BackJobStatusBadge from '@/components/back-job-status-badge';
import { BackJobActivity } from '@/components/backlog/back-job-activity';
import BackJobMoney from '@/components/backlog/back-job-money';
import { OnlinePaymentCard } from '@/components/inquiry-details/online-payment-card';
import {
    useBackJobDialogs,
    visitLabel,
} from '@/components/backlog/back-job-dialogs';
import {
    CountBadge,
    dateTimeFormatter,
    DetailsCard,
    SummaryRow,
} from '@/components/inquiry-details/shared';
import { QuotationApprovalPanel } from '@/components/quotation-approval-panel';
import StatusAge from '@/components/status-age';
import { Button } from '@/components/ui/button';
import {
    BACK_JOB_SCOPE_LABELS,
    isFinishedBackJob,
} from '@/lib/back-job-statuses';
import { index as backlogIndex } from '@/routes/backlog';
import {
    approve as approveQuotation,
    reject as rejectQuotation,
    withdraw as withdrawQuotation,
} from '@/routes/backlog/quotation-approvals';
import { show as inquiryShow } from '@/routes/inquiry';
import type { BackJobAction, BackJobDetails } from '@/types/back-job';
import type { OnlinePaymentPanel } from '@/types/quote';

const ACTION_LABELS: Record<BackJobAction, string> = {
    'status.sales': 'Quotation status',
    'status.payment': 'Payment status',
    scope: 'Decide scope',
    handOff: 'Give to logistics',
    propose: 'Propose visit',
    decideSchedule: 'Decide on visit',
    process: 'Update logistics status',
    edit: 'Edit',
    cancel: 'Cancel',
};

/**
 * One back job: the header with its status and the steps this viewer may
 * take now, the concern and its photos, the visit, and its activity log,
 * beside who is on it. Staff only.
 */
const BackJobDetailsPage = () => {
    const { backJob, onlinePayment } = usePage<{
        backJob: BackJobDetails;
        /** Online payments, for those who move its payment; null otherwise (InquiryPaymentPanel::forBackJob()). */
        onlinePayment: OnlinePaymentPanel | null;
    }>().props;
    const { open, dialogs } = useBackJobDialogs();
    const finished = isFinishedBackJob(backJob.status);

    return (
        <div className="w-full">
            <Button asChild variant="outline" className="mb-6 w-full sm:w-auto">
                <Link href={backlogIndex.url()}>
                    <ArrowLeft aria-hidden />
                    Back to backlog
                </Link>
            </Button>

            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div className="min-w-0 space-y-2">
                    <div className="flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-bold tracking-[-0.03em]">
                            {backJob.reference}
                        </h1>
                        <BackJobStatusBadge status={backJob.status} />
                        {finished ? null : (
                            <StatusAge
                                since={backJob.lastChangedAt}
                                testId="back-job-status-age"
                            />
                        )}
                    </div>
                    <p className="text-base font-bold">{backJob.title}</p>
                    <p className="text-sm text-secondary-foreground">
                        On{' '}
                        <Link
                            href={inquiryShow.url(backJob.inquiry.reference)}
                            className="font-bold underline underline-offset-2"
                        >
                            {backJob.inquiry.reference}
                        </Link>{' '}
                        · {backJob.inquiry.client} · logged{' '}
                        {dateTimeFormatter.format(new Date(backJob.createdAt))}
                    </p>
                </div>

                {backJob.actions.length > 0 ? (
                    <div
                        className="flex flex-wrap gap-2 sm:justify-end"
                        data-testid="back-job-actions"
                    >
                        {backJob.actions.map((action) => (
                            <Button
                                key={action}
                                type="button"
                                variant={
                                    action === 'cancel' || action === 'edit'
                                        ? 'outline'
                                        : 'default'
                                }
                                onClick={() => open(action, backJob)}
                            >
                                {ACTION_LABELS[action]}
                            </Button>
                        ))}
                    </div>
                ) : null}
            </div>

            {backJob.pendingQuotation ? (
                <QuotationApprovalPanel
                    pending={backJob.pendingQuotation}
                    urls={{
                        approve: approveQuotation.url({
                            reference: backJob.reference,
                            approval: backJob.pendingQuotation.id,
                        }),
                        reject: rejectQuotation.url({
                            reference: backJob.reference,
                            approval: backJob.pendingQuotation.id,
                        }),
                        withdraw: withdrawQuotation.url({
                            reference: backJob.reference,
                            approval: backJob.pendingQuotation.id,
                        }),
                    }}
                />
            ) : null}

            <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
                <aside className="space-y-6 lg:order-2">
                    <DetailsCard titleId="back-job-people" title="Details">
                        <dl className="border-t border-sidebar-border px-4 sm:px-5">
                            <SummaryRow
                                label="Scope"
                                value={
                                    backJob.scope
                                        ? BACK_JOB_SCOPE_LABELS[backJob.scope]
                                        : 'Not decided yet'
                                }
                            />
                            <SummaryRow
                                label="Coordinator"
                                value={backJob.coordinator.name}
                            />
                            <SummaryRow
                                label="Sales handler"
                                value={backJob.salesHandler ?? undefined}
                            />
                            <SummaryRow
                                label="Logistics"
                                value={
                                    backJob.logistics ??
                                    (backJob.handedOffAt
                                        ? 'The team'
                                        : 'Not yet')
                                }
                            />
                            <SummaryRow
                                label="Logged by"
                                value={backJob.createdBy?.name}
                            />
                            {backJob.cancelReason ? (
                                <SummaryRow
                                    label="Cancelled"
                                    value={backJob.cancelReason}
                                />
                            ) : null}
                        </dl>
                    </DetailsCard>
                </aside>

                <div className="min-w-0 space-y-6 lg:order-1">
                    <DetailsCard
                        titleId="back-job-concern"
                        title="Concern"
                        aside={
                            backJob.photos.length > 0 ? (
                                <CountBadge count={backJob.photos.length} />
                            ) : null
                        }
                    >
                        <div className="space-y-4 border-t border-sidebar-border p-4 sm:p-5">
                            <p className="text-sm whitespace-pre-line">
                                {backJob.concern}
                            </p>
                            {backJob.photos.length > 0 ? (
                                <ul className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                    {backJob.photos.map((photo) => (
                                        <li key={photo.id}>
                                            <a
                                                href={photo.url}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="block"
                                            >
                                                <img
                                                    src={photo.url}
                                                    alt={photo.name}
                                                    loading="lazy"
                                                    className="aspect-square w-full border border-sidebar-border bg-muted object-cover"
                                                />
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            ) : null}
                            {backJob.scopeDecision?.note ? (
                                <p className="border-l-2 border-sidebar-border pl-2 text-sm text-secondary-foreground">
                                    Scope note: {backJob.scopeDecision.note}
                                </p>
                            ) : null}
                        </div>
                    </DetailsCard>

                    <DetailsCard titleId="back-job-visit" title="Visit">
                        <div className="space-y-2 border-t border-sidebar-border p-4 text-sm sm:p-5">
                            {backJob.visit ? (
                                <p>
                                    <span className="font-bold">Approved:</span>{' '}
                                    {visitLabel(
                                        backJob.visit.startsAt,
                                        backJob.visit.endsAt,
                                    )}
                                </p>
                            ) : null}
                            {backJob.proposedVisit ? (
                                <p>
                                    <span className="font-bold">
                                        Waiting for the coordinator:
                                    </span>{' '}
                                    {visitLabel(
                                        backJob.proposedVisit.startsAt,
                                        backJob.proposedVisit.endsAt,
                                    )}
                                </p>
                            ) : null}
                            {backJob.rejectedVisit ? (
                                <p className="text-secondary-foreground">
                                    Last proposal (
                                    {visitLabel(
                                        backJob.rejectedVisit.startsAt,
                                        null,
                                    )}
                                    ) rejected: {backJob.rejectedVisit.note}
                                </p>
                            ) : null}
                            {!backJob.visit &&
                            !backJob.proposedVisit &&
                            !backJob.rejectedVisit ? (
                                <p className="text-secondary-foreground">
                                    {backJob.handedOffAt
                                        ? 'Logistics proposes a visit next.'
                                        : 'A visit is proposed once the back job is with logistics.'}
                                </p>
                            ) : null}
                        </div>
                    </DetailsCard>

                    {backJob.scope === 'out_of_scope' ? (
                        <DetailsCard
                            titleId="back-job-money"
                            title="Quotation & payments"
                            testId="back-job-money"
                        >
                            <BackJobMoney backJob={backJob} />
                        </DetailsCard>
                    ) : null}

                    {onlinePayment ? (
                        <OnlinePaymentCard panel={onlinePayment} />
                    ) : null}

                    <DetailsCard
                        titleId="back-job-activity"
                        title="Activity Log"
                        aside={<CountBadge count={backJob.history.length} />}
                        testId="back-job-activity"
                    >
                        <BackJobActivity
                            history={backJob.history}
                            className="border-t border-sidebar-border p-4 sm:p-5"
                        />
                    </DetailsCard>
                </div>
            </div>

            {dialogs}
        </div>
    );
};

export default BackJobDetailsPage;
