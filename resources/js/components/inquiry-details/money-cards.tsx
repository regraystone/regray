import { InquiryFileRow } from '@/components/inquiry-file-row';
import { formatDate } from '@/lib/format-date';
import { formatPeso } from '@/lib/format-money';
import {
    documentGroupLabel,
    DOCUMENT_TYPE_LABELS,
} from '@/lib/inquiry-statuses';
import {
    CountBadge,
    dateTimeFormatter,
    DetailsCard,
    type PaymentRecord,
    type SharedDocument,
} from './shared';

const PAYMENT_RECORD_LABELS: Record<PaymentRecord['kind'], string> = {
    contract: 'Contract total',
    payment: 'Payment',
    refund: 'Refund',
};

/**
 * The payment records, newest first like the activity log: each payment with
 * the balance owed before it, what it paid and the balance remaining, listed
 * one under another, down to the total contract amount billed when payment
 * started. Not shown before then.
 */
export const PaymentRecordsCard = ({
    payments,
}: {
    payments: PaymentRecord[];
}) => (
    <DetailsCard
        titleId="inquiry-payment-records-title"
        title="Payment Records"
        aside={<CountBadge count={payments.length} />}
        testId="inquiry-payment-records"
    >
        <ul className="divide-y divide-dashed divide-sidebar-border border-t border-sidebar-border px-4 sm:px-5">
            {[...payments].reverse().map((record, index) => (
                <li key={record.id} className="space-y-3 py-3">
                    <div className="flex items-baseline justify-between gap-4">
                        <p
                            className={`min-w-0 text-sm font-bold break-words ${
                                index === 0
                                    ? 'text-foreground'
                                    : 'text-secondary-foreground'
                            }`}
                        >
                            {PAYMENT_RECORD_LABELS[record.kind]}
                            {record.kind === 'contract'
                                ? ` ${formatPeso(record.amount)}`
                                : null}
                            {record.method ? (
                                <span
                                    className="font-normal text-secondary-foreground"
                                    data-testid="payment-record-method"
                                >
                                    {` · ${record.method}`}
                                </span>
                            ) : null}
                        </p>
                        <time
                            dateTime={record.at}
                            className="shrink-0 text-right text-xs whitespace-nowrap text-secondary-foreground"
                        >
                            {dateTimeFormatter.format(new Date(record.at))}
                        </time>
                    </div>
                    {record.kind === 'contract' ? null : (
                        <dl className="space-y-1">
                            {[
                                {
                                    label:
                                        record.kind === 'refund'
                                            ? 'Held before'
                                            : 'Current balance',
                                    value: record.currentBalance,
                                },
                                {
                                    label:
                                        record.kind === 'refund'
                                            ? 'Refunded'
                                            : 'Paid',
                                    value: record.amount,
                                },
                                {
                                    label:
                                        record.kind === 'refund'
                                            ? 'Still held'
                                            : 'Remaining balance',
                                    value: record.remainingBalance,
                                },
                            ].map((figure) => (
                                <div
                                    key={figure.label}
                                    className="flex items-baseline justify-between gap-4"
                                >
                                    <dt className="text-xs text-secondary-foreground">
                                        {figure.label}
                                    </dt>
                                    <dd className="text-right text-xs font-bold whitespace-nowrap">
                                        {figure.value === null
                                            ? '—'
                                            : formatPeso(figure.value)}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    )}
                </li>
            ))}
        </ul>
    </DetailsCard>
);

/**
 * The documents the team has shared with the client: the quotation, with its
 * revision (sales and the admin see every revision, everyone else only the
 * latest), and each payment receipt, newest first. Staff also see the job
 * order, which never reaches the client. Each can be previewed or downloaded.
 */
export const DocumentsCard = ({
    documents,
}: {
    documents: SharedDocument[];
}) => (
    <DetailsCard
        titleId="inquiry-documents-title"
        title="Documents"
        aside={
            <CountBadge
                count={documents.reduce(
                    (total, group) => total + group.files.length,
                    0,
                )}
            />
        }
        testId="inquiry-documents"
    >
        <div className="border-t border-sidebar-border p-4 sm:p-5">
            {documents.length > 0 ? (
                <ul className="divide-y divide-dashed divide-sidebar-border">
                    {[...documents].reverse().map((group) => (
                        <li
                            key={group.id}
                            className="py-3 first:pt-0 last:pb-0"
                            data-testid="inquiry-document-group"
                        >
                            <p className="text-sm font-bold">
                                {documentGroupLabel(
                                    group.status,
                                    group.revision,
                                )}{' '}
                                · {formatDate(group.at)}
                            </p>
                            <ul className="mt-2 space-y-4">
                                {group.files.map((file) => (
                                    <InquiryFileRow
                                        key={file.id}
                                        file={file}
                                        heading={
                                            DOCUMENT_TYPE_LABELS[file.type]
                                        }
                                    />
                                ))}
                            </ul>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="text-sm text-secondary-foreground">
                    Quotations, billing statements, receipts and invoices from
                    the team will appear here.
                </p>
            )}
        </div>
    </DetailsCard>
);
