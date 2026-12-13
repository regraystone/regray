import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { AwaitingApprovalBadge } from '@/components/awaiting-approval-badge';
import BackJobStatusBadge from '@/components/back-job-status-badge';
import {
    BackJobFormDialog,
    useBackJobDialogs,
    type LoggableInquiry,
} from '@/components/backlog/back-job-dialogs';
import DataTable, {
    type DataTableColumn,
    type DataTableFilterOption,
    type DataTableFilters,
} from '@/components/data-table/data-table';
import RowActions from '@/components/data-table/row-actions';
import PageHeader from '@/components/page-header';
import StatusAge from '@/components/status-age';
import { Button } from '@/components/ui/button';
import { usePermissions } from '@/hooks/use-permissions';
import { permissions } from '@/layouts/workspace-layout';
import { isFinishedBackJob } from '@/lib/back-job-statuses';
import type { TableMeta } from '@/lib/data-table';
import { formatDate } from '@/lib/format-date';
import { show as backJobShow } from '@/routes/backlog';
import type { BackJobRow } from '@/types/back-job';

type BacklogProps = {
    backJobs: { data: BackJobRow[]; meta: TableMeta };
    /** `status`: all, mine (Needs my action) or a status group. */
    filters: DataTableFilters & { status: string };
    /** All statuses; Needs my action with its count, for a role one can wait on; each group. */
    statusOptions: DataTableFilterOption[];
    loggableInquiries: LoggableInquiry[];
};

/**
 * The Backlog: the back jobs (a closed inquiry's after-sales concerns) this
 * staff member reads, with a Status filter as the Inquiry list's: All
 * statuses, Needs my action (for a role one can wait on) and where each
 * stands. Each row offers the steps the server says
 * this viewer may take now, in dialogs (components/backlog/). The service
 * coordinator logs a back job from here.
 */
const Backlog = () => {
    const props = usePage<BacklogProps>().props;
    const { can } = usePermissions();
    const [logging, setLogging] = useState(false);
    const { open, dialogs } = useBackJobDialogs();

    const columns: DataTableColumn<BackJobRow>[] = [
        {
            key: 'reference',
            header: 'Back job',
            cell: (row) => (
                <div className="min-w-0">
                    <span className="font-bold">{row.reference}</span>
                    <p className="max-w-56 truncate text-xs text-secondary-foreground">
                        {row.title}
                    </p>
                </div>
            ),
        },
        {
            key: 'inquiry',
            header: 'Inquiry',
            cell: (row) => (
                <div className="min-w-0">
                    <span className="font-medium">{row.inquiry.reference}</span>
                    <p className="max-w-44 truncate text-xs text-secondary-foreground">
                        {row.inquiry.client}
                    </p>
                </div>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            cell: (row) => (
                <div className="flex flex-row items-center gap-1.5">
                    <BackJobStatusBadge status={row.status} />
                    {isFinishedBackJob(row.status) ? null : (
                        <StatusAge
                            since={row.lastChangedAt}
                            testId="back-job-status-age"
                        />
                    )}
                    {row.awaitingQuotationApproval ? (
                        <AwaitingApprovalBadge />
                    ) : null}
                </div>
            ),
        },
        {
            key: 'logged',
            header: 'Logged',
            cell: (row) => formatDate(row.createdAt),
        },
        {
            key: 'actions',
            header: 'Actions',
            className: 'text-right',
            cell: (row) => (
                <RowActions
                    actions={['view', ...row.actions]}
                    subject={row.reference}
                    maxInline={3}
                    handlers={{
                        view: () =>
                            router.visit(backJobShow.url(row.reference)),
                        edit: () => open('edit', row),
                        'status.sales': () => open('status.sales', row),
                        'status.payment': () => open('status.payment', row),
                        scope: () => open('scope', row),
                        handOff: () => open('handOff', row),
                        propose: () => open('propose', row),
                        decideSchedule: () => open('decideSchedule', row),
                        process: () => open('process', row),
                        cancel: () => open('cancel', row),
                    }}
                />
            ),
        },
    ];

    return (
        <div className="w-full min-w-0">
            {can(permissions.backlogCreate) ? (
                <PageHeader
                    variant="action"
                    title="Backlog"
                    subtitle="Clients' concerns after their project closed, and where each stands"
                    action={
                        <Button type="button" onClick={() => setLogging(true)}>
                            Log back job
                        </Button>
                    }
                />
            ) : (
                <PageHeader
                    title="Backlog"
                    subtitle="Clients' concerns after their project closed, and where each stands"
                />
            )}

            <DataTable
                rows={props.backJobs.data}
                meta={props.backJobs.meta}
                filters={props.filters}
                columns={columns}
                rowKey={(row) => row.reference}
                only={['backJobs', 'filters', 'statusOptions']}
                searchPlaceholder="Search back jobs, inquiries or clients"
                emptyTitle="No back jobs here"
                statusOptions={props.statusOptions}
                emptyDescription={
                    props.filters.status === 'mine'
                        ? 'Nothing waits on you right now.'
                        : 'No back job matches.'
                }
            />

            <BackJobFormDialog
                open={logging}
                onOpenChange={setLogging}
                inquiries={props.loggableInquiries}
                editing={null}
            />

            {dialogs}
        </div>
    );
};

export default Backlog;
