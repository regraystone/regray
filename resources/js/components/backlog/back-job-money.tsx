import {
    dateTimeFormatter,
    SummaryRow,
} from '@/components/inquiry-details/shared';
import { formatPeso } from '@/lib/format-money';
import type { BackJobDetails } from '@/types/back-job';

const DOCUMENT_LABELS: Record<
    BackJobDetails['documents'][number]['type'],
    string
> = {
    quotation: 'Quotation',
    job_order: 'Job order',
    billing_statement: 'Billing statement',
    receipt: 'Receipt',
    invoice: 'Invoice',
};

/**
 * Release 2: an out-of-scope back job's money: the quoted and contract
 * totals and what is paid, each payment, and each document (a quotation with
 * its revision). On the back job's page and the inquiry's Documents &
 * payments tab.
 */
const BackJobMoney = ({
    backJob,
}: {
    backJob: Pick<
        BackJobDetails,
        'quotedTotal' | 'contractTotal' | 'paidTotal' | 'payments' | 'documents'
    >;
}) => (
    <div className="space-y-4 border-t border-sidebar-border p-4 sm:p-5">
        <dl>
            <SummaryRow
                label="Quoted"
                value={
                    backJob.quotedTotal
                        ? formatPeso(backJob.quotedTotal)
                        : 'Not quoted yet'
                }
            />
            <SummaryRow
                label="Contract total"
                value={
                    backJob.contractTotal
                        ? formatPeso(backJob.contractTotal)
                        : 'Not billed yet'
                }
            />
            <SummaryRow label="Paid" value={formatPeso(backJob.paidTotal)} />
        </dl>
        {backJob.payments.length > 0 ? (
            <ul className="space-y-1 text-sm">
                {backJob.payments.map((payment) => (
                    <li key={payment.id} className="flex justify-between gap-4">
                        <span>
                            {dateTimeFormatter.format(new Date(payment.at))}
                            {payment.method ? (
                                <span className="text-secondary-foreground">
                                    {` · ${payment.method}`}
                                </span>
                            ) : null}
                        </span>
                        <span className="font-bold">
                            {formatPeso(payment.amount)}
                        </span>
                    </li>
                ))}
            </ul>
        ) : null}
        {backJob.documents.length > 0 ? (
            <ul className="space-y-1 text-sm">
                {backJob.documents.map((document) => (
                    <li key={document.id}>
                        <a
                            href={document.url}
                            target="_blank"
                            rel="noreferrer"
                            className="underline underline-offset-2"
                        >
                            {DOCUMENT_LABELS[document.type]}
                            {document.revision
                                ? ` (revision ${document.revision})`
                                : ''}
                            : {document.name}
                        </a>
                    </li>
                ))}
            </ul>
        ) : null}
    </div>
);

export default BackJobMoney;
