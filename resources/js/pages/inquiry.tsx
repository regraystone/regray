import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import DataTable, {
    type DataTableColumn,
    type DataTableFilterOption,
    type DataTableFilters,
} from '@/components/data-table/data-table';
import { AwaitingApprovalBadge } from '@/components/awaiting-approval-badge';
import RowActions from '@/components/data-table/row-actions';
import { DueBadge, type DueStatus } from '@/components/due-badge';
import { StatusBadge } from '@/components/inquiry-status-badge';
import PageHeader from '@/components/page-header';
import CoordinatorDialog, {
    NO_COORDINATORS,
    type CoordinatorOption,
} from '@/components/coordinator-dialog';
import StatusUpdateDialog from '@/components/status-update-dialog';
import { Button } from '@/components/ui/button';
import { useInquiryEntry } from '@/hooks/use-inquiry-entry';
import type { TableMeta } from '@/lib/data-table';
import { formatDate } from '@/lib/format-date';
import {
    statusLabel,
    type InquiryStatus,
    type PaymentStatus,
    type ProcessStatus,
    type SalesStatus,
} from '@/lib/inquiry-statuses';
import {
    allowedTargets,
    approverChoice,
    canRequestRefund,
    extraField,
    isQuoteMove,
    JOB_ORDER_GROUP,
    type QuotationApprover,
    requiredFileGroups,
    requiresCoordinator,
    type StatusTrack,
} from '@/lib/status-rules';
import { edit as inquiryEdit, show as inquiryShow } from '@/routes/inquiry';
import {
    coordinator as inquiryCoordinatorRoute,
    jobOrder as inquiryJobOrderRoute,
    status as inquiryStatusRoute,
} from '@/routes/inquiries';

/** One inquiry as a row of the Inquiry page, as `InquiryRowResource` sends it. */
type InquiryRow = {
    reference: string;
    createdAt: string;
    client: string;
    /** The client's phone number. */
    contact: string | null;
    status: InquiryStatus;
    salesStatus: SalesStatus | null;
    /** A quotation was ever sent, which opens sales' revision and won. */
    hasBeenQuoted: boolean;
    /** A quotation waits for the owner's approval: no other quote, and no win, until it is decided. */
    awaitingQuotationApproval: boolean;
    /** The owner on its quotation letter, who approves its quotation by default. */
    quotationOwnerId: number | null;
    paymentStatus: PaymentStatus | null;
    processStatus: ProcessStatus | null;
    /** The date the project is needed by (its schedule), or null without one. */
    deadline: string | null;
    /** The date the project was completed, or null until then. */
    completedAt: string | null;
    /** How it stands against the deadline, by today or, once completed, by that day; null without one or once cancelled. */
    due: DueStatus | null;
    /** A closed inquiry's service coordinator, null until one is picked. */
    coordinator: CoordinatorOption | null;
    /** The actions this reader has on this row, decided by the server. */
    actions: string[];
};

type InquiryPageProps = {
    inquiries: { data: InquiryRow[]; meta: TableMeta };
    filters: DataTableFilters & { status?: string };
    statusOptions: DataTableFilterOption[];
    /** Whom a close, or the Service coordinator action, may name. */
    coordinators: CoordinatorOption[];
    /** Whom a quotation asks to approve it; null when the dialog asks no one. */
    quotationApprovers: QuotationApprover[] | null;
};

const currentOf = (row: InquiryRow, track: StatusTrack): string | null =>
    track === 'sales'
        ? row.salesStatus
        : track === 'payment'
          ? row.paymentStatus
          : row.processStatus;

/**
 * The Inquiry page: every inquiry, the same columns for every staff role, and
 * the row actions the server says this reader has (view, edit, and the status
 * of the tracks they own). Add, for those who may open an inquiry, asks
 * Platform or Direct first.
 */
const Inquiry = () => {
    const { props } = usePage<InquiryPageProps>();
    const { inquire, onInquireClick, draftPrompt } = useInquiryEntry();
    const [editing, setEditing] = useState<{
        row: InquiryRow;
        track: StatusTrack;
    } | null>(null);
    /** The won inquiry whose job order sales is uploading on its own. */
    const [uploadingJobOrder, setUploadingJobOrder] =
        useState<InquiryRow | null>(null);
    /** The closed inquiry whose service coordinator is being given or changed. */
    const [coordinating, setCoordinating] = useState<InquiryRow | null>(null);
    const columns: DataTableColumn<InquiryRow>[] = [
        {
            key: 'date',
            header: 'Date',
            cell: (row) => formatDate(row.createdAt),
        },
        {
            key: 'reference',
            header: 'Inquiry No.',
            cell: (row) => <span className="font-bold">{row.reference}</span>,
        },
        { key: 'client', header: 'Client', cell: (row) => row.client },
        {
            key: 'contact',
            header: 'Contact',
            cell: (row) => row.contact ?? '—',
        },
        {
            key: 'status',
            header: 'Status',
            // The payment status beside the inquiry status, once it has started.
            cell: (row) => (
                <div className="flex flex-row items-center gap-1.5 whitespace-nowrap">
                    <StatusBadge group="inquiry" status={row.status} />
                    <StatusBadge group="payment" status={row.paymentStatus} />
                    {row.awaitingQuotationApproval ? (
                        <AwaitingApprovalBadge />
                    ) : null}
                </div>
            ),
        },
        {
            key: 'due',
            header: 'Due',
            cell: (row) => (
                <DueBadge
                    due={row.due}
                    deadline={row.deadline}
                    completedAt={row.completedAt}
                />
            ),
        },
        {
            key: 'actions',
            header: 'Actions',
            className: 'text-right',
            cell: (row) => (
                <RowActions
                    actions={row.actions}
                    subject={row.reference}
                    handlers={{
                        view: () =>
                            router.visit(inquiryShow.url(row.reference)),
                        edit: () =>
                            router.visit(inquiryEdit.url(row.reference)),
                        'status.sales': () =>
                            setEditing({ row, track: 'sales' }),
                        'status.payment': () =>
                            setEditing({ row, track: 'payment' }),
                        'status.process': () =>
                            setEditing({ row, track: 'process' }),
                        job_order: () => setUploadingJobOrder(row),
                        coordinator: () => setCoordinating(row),
                    }}
                />
            ),
        },
    ];

    const track = editing?.track ?? null;
    const current =
        editing === null || track === null
            ? null
            : currentOf(editing.row, track);

    return (
        <div className="w-full min-w-0">
            {inquire ? (
                <PageHeader
                    variant="action"
                    title="Inquiry"
                    subtitle="Every inquiry, where it stands, and what you can do with it"
                    action={
                        <Button type="button" onClick={onInquireClick}>
                            Add inquiry
                        </Button>
                    }
                />
            ) : (
                <PageHeader
                    title="Inquiry"
                    subtitle="Every inquiry, where it stands, and what you can do with it"
                />
            )}

            <DataTable
                rows={props.inquiries.data}
                meta={props.inquiries.meta}
                filters={props.filters}
                columns={columns}
                rowKey={(row) => row.reference}
                only={['inquiries', 'filters']}
                searchPlaceholder="Search inquiries"
                emptyTitle="No inquiries found"
                emptyDescription="No inquiry matches this search."
                statusOptions={props.statusOptions}
            />

            {editing !== null && track !== null ? (
                <StatusUpdateDialog
                    open
                    onOpenChange={(open) => {
                        if (!open) {
                            setEditing(null);
                        }
                    }}
                    current={
                        current === null ? null : (
                            <StatusBadge
                                group={track}
                                status={current as never}
                            />
                        )
                    }
                    targets={allowedTargets(
                        track,
                        current,
                        editing.row.hasBeenQuoted,
                        editing.row.salesStatus,
                        canRequestRefund(
                            editing.row.paymentStatus,
                            editing.row.processStatus,
                        ),
                        editing.row.awaitingQuotationApproval,
                    ).map((value) => ({
                        value,
                        label: statusLabel(track, value as never),
                    }))}
                    fileGroups={(to) => requiredFileGroups(track, to)}
                    extraFieldFor={(to) => extraField(track, to)}
                    choiceFor={(to) =>
                        isQuoteMove(track, to)
                            ? approverChoice(
                                  props.quotationApprovers,
                                  editing.row.quotationOwnerId,
                              )
                            : requiresCoordinator(track, to)
                              ? {
                                    field: 'coordinatorId',
                                    label: 'Service coordinator',
                                    options: props.coordinators.map(
                                        (coordinator) => ({
                                            value: String(coordinator.id),
                                            label: coordinator.name,
                                        }),
                                    ),
                                    emptyMessage: NO_COORDINATORS,
                                }
                              : null
                    }
                    submitUrl={inquiryStatusRoute.url(editing.row.reference)}
                    payload={{ track }}
                />
            ) : null}

            {uploadingJobOrder !== null ? (
                <StatusUpdateDialog
                    open
                    onOpenChange={(open) => {
                        if (!open) {
                            setUploadingJobOrder(null);
                        }
                    }}
                    current={null}
                    targets={[
                        {
                            value: 'order_received',
                            label: statusLabel('process', 'order_received'),
                        },
                    ]}
                    initialTarget="order_received"
                    fileGroups={() => [JOB_ORDER_GROUP]}
                    extraFieldFor={() => null}
                    submitUrl={inquiryJobOrderRoute.url(
                        uploadingJobOrder.reference,
                    )}
                />
            ) : null}

            {coordinating !== null ? (
                <CoordinatorDialog
                    open
                    onOpenChange={(open) => {
                        if (!open) {
                            setCoordinating(null);
                        }
                    }}
                    reference={coordinating.reference}
                    current={coordinating.coordinator}
                    coordinators={props.coordinators}
                    submitUrl={inquiryCoordinatorRoute.url(
                        coordinating.reference,
                    )}
                />
            ) : null}

            {draftPrompt}
        </div>
    );
};

export default Inquiry;
