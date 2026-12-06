import { Link } from '@inertiajs/react';
import { useState } from 'react';
import BackJobStatusBadge from '@/components/back-job-status-badge';
import { BackJobActivity } from '@/components/backlog/back-job-activity';
import BackJobMoney from '@/components/backlog/back-job-money';
import {
    BackJobFormDialog,
    useBackJobDialogs,
    visitLabel,
} from '@/components/backlog/back-job-dialogs';
import StatusAge from '@/components/status-age';
import { Button } from '@/components/ui/button';
import {
    BACK_JOB_SCOPE_LABELS,
    isFinishedBackJob,
} from '@/lib/back-job-statuses';
import { show as backJobShow } from '@/routes/backlog';
import type {
    BackJobAction,
    BackJobDetails,
    BackJobHistoryEntry,
    BackJobRow,
} from '@/types/back-job';
import { CountBadge, DetailsCard } from './shared';

/** A back job as the inquiry page reads it: its row and its activity log. */
export type InquiryBackJob = BackJobRow &
    Pick<BackJobDetails, 'documents' | 'payments'> & {
        history: BackJobHistoryEntry[];
    };

/**
 * Release 2, on the Documents & payments tab: each out-of-scope back job's
 * totals, payments and documents, after the inquiry's own.
 */
export const BackJobMoneyCards = ({
    backJobs,
}: {
    backJobs: InquiryBackJob[];
}) =>
    backJobs
        .filter((backJob) => backJob.scope === 'out_of_scope')
        .map((backJob) => (
            <DetailsCard
                key={backJob.reference}
                titleId={`back-job-money-${backJob.reference}`}
                title={`${backJob.reference}: ${backJob.title}`}
                testId="inquiry-back-job-money"
            >
                <BackJobMoney backJob={backJob} />
            </DetailsCard>
        ));

const ACTION_LABELS: Record<BackJobAction, string> = {
    'status.sales': 'Quotation status',
    'status.payment': 'Payment status',
    scope: 'Decide scope',
    handOff: 'Give to logistics',
    propose: 'Propose visit',
    decideSchedule: 'Decide on visit',
    process: 'Logistics status',
    edit: 'Edit',
    cancel: 'Cancel',
};

/**
 * The inquiry's back jobs (staff only), newest first: one card each with its
 * status, scope, visit and who is on it, and the steps this viewer may take
 * now. Its coordinator logs a new one from here.
 */
export const BackJobsTab = ({
    reference,
    client,
    backJobs,
    canLog,
}: {
    reference: string;
    client: string;
    backJobs: InquiryBackJob[];
    canLog: boolean;
}) => {
    const [logging, setLogging] = useState(false);
    const { open, dialogs } = useBackJobDialogs();

    return (
        <div className="max-w-3xl space-y-4" data-testid="inquiry-back-jobs">
            {canLog ? (
                <div className="flex justify-end">
                    <Button type="button" onClick={() => setLogging(true)}>
                        Log back job
                    </Button>
                </div>
            ) : null}

            {backJobs.length === 0 ? (
                <p className="rounded-md border border-dashed border-sidebar-border p-4 text-sm text-secondary-foreground sm:p-5">
                    No back jobs. The client’s service coordinator logs one when
                    they raise a concern after the project closed.
                </p>
            ) : (
                backJobs.map((backJob) => (
                    <section
                        key={backJob.reference}
                        className="space-y-3 rounded-md border border-sidebar-border p-4 sm:p-5"
                        data-testid="inquiry-back-job"
                    >
                        <div className="flex flex-wrap items-center gap-2">
                            <Link
                                href={backJobShow.url(backJob.reference)}
                                className="font-bold underline-offset-2 hover:underline"
                            >
                                {backJob.reference}
                            </Link>
                            <BackJobStatusBadge status={backJob.status} />
                            {isFinishedBackJob(backJob.status) ? null : (
                                <StatusAge
                                    since={backJob.lastChangedAt}
                                    testId="back-job-status-age"
                                />
                            )}
                        </div>
                        <p className="text-sm font-bold">{backJob.title}</p>
                        <dl className="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                            <div className="flex gap-2">
                                <dt className="text-secondary-foreground">
                                    Scope
                                </dt>
                                <dd>
                                    {backJob.scope
                                        ? BACK_JOB_SCOPE_LABELS[backJob.scope]
                                        : 'Not decided'}
                                </dd>
                            </div>
                            <div className="flex gap-2">
                                <dt className="text-secondary-foreground">
                                    Visit
                                </dt>
                                <dd>
                                    {backJob.visit
                                        ? visitLabel(
                                              backJob.visit.startsAt,
                                              backJob.visit.endsAt,
                                          )
                                        : '—'}
                                </dd>
                            </div>
                            <div className="flex gap-2">
                                <dt className="text-secondary-foreground">
                                    Coordinator
                                </dt>
                                <dd>{backJob.coordinator.name}</dd>
                            </div>
                            <div className="flex gap-2">
                                <dt className="text-secondary-foreground">
                                    Logistics
                                </dt>
                                <dd>{backJob.logistics ?? '—'}</dd>
                            </div>
                        </dl>
                        {backJob.actions.length > 0 ? (
                            <div className="flex flex-wrap gap-2">
                                {backJob.actions.map((action) => (
                                    <Button
                                        key={action}
                                        type="button"
                                        size="sm"
                                        variant={
                                            action === 'cancel' ||
                                            action === 'edit'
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
                    </section>
                ))
            )}

            <BackJobFormDialog
                open={logging}
                onOpenChange={setLogging}
                inquiries={[{ reference, label: `${reference} · ${client}` }]}
                initialInquiry={reference}
                editing={null}
            />
            {dialogs}
        </div>
    );
};

/**
 * The Activity tab's back-job part, after the inquiry's own log: a divider,
 * then one group per back job with its own log.
 */
export const BackJobActivityGroups = ({
    backJobs,
}: {
    backJobs: InquiryBackJob[];
}) =>
    backJobs.length === 0 ? null : (
        <div className="space-y-6" data-testid="back-job-activity-groups">
            <div className="flex items-center gap-3" role="separator">
                <span className="h-px flex-1 bg-sidebar-border" />
                <span className="text-xs font-bold tracking-[0.2em] text-secondary-foreground uppercase">
                    Back jobs
                </span>
                <span className="h-px flex-1 bg-sidebar-border" />
            </div>
            {backJobs.map((backJob) => (
                <DetailsCard
                    key={backJob.reference}
                    titleId={`back-job-activity-${backJob.reference}`}
                    title={
                        <span className="flex items-center gap-2">
                            {backJob.reference} · {backJob.title}
                        </span>
                    }
                    aside={
                        <>
                            <BackJobStatusBadge status={backJob.status} />
                            <CountBadge count={backJob.history.length} />
                        </>
                    }
                >
                    <BackJobActivity
                        history={backJob.history}
                        className="border-t border-sidebar-border p-4 sm:p-5"
                    />
                </DetailsCard>
            ))}
        </div>
    );
