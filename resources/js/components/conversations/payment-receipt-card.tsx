import { ReceiptText } from 'lucide-react';
import {
    CARD_COLUMN,
    CARD_DETAILS,
    CARD_MEDIA,
    CARD_SURFACE,
} from '@/components/conversations/card-layout';
import CardHeader from '@/components/conversations/card-header';
import { formatCentavos } from '@/lib/convenience-fee';
import type { PaymentReceiptCard as PaymentReceiptCardData } from '@/types/message';

const paidAtFormatter = new Intl.DateTimeFormat(undefined, {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
});

/**
 * An online payment PayMongo confirmed, as a receipt card in a thread, built
 * from the `payment_receipt_card` message and posted on its own the moment
 * the payment is recorded: what went toward the project, the convenience
 * fee, how and when it was paid, the acknowledgement receipt number and
 * PayMongo's reference.
 */
const PaymentReceiptCard = ({ card }: { card: PaymentReceiptCardData }) => (
    <div className={CARD_COLUMN} data-testid="payment-receipt-card">
        <CardHeader
            headline="Payment received"
            occurredAt={card.occurredAt}
            label
        />

        <div className={CARD_SURFACE}>
            <span
                aria-hidden
                className={`${CARD_MEDIA} flex flex-col items-center justify-center gap-1 text-secondary-foreground`}
            >
                <ReceiptText className="size-10" strokeWidth={1.5} />
                <span className="text-[0.65rem] font-bold tracking-wider uppercase">
                    {card.receiptNumber}
                </span>
            </span>

            <div className={CARD_DETAILS}>
                <p className="truncate text-sm font-bold text-foreground">
                    {card.backJob
                        ? `Back job: ${card.backJob.title} · ${card.backJob.reference}`
                        : `${card.inquiryName} · ${card.reference}`}
                </p>
                <p
                    className="text-2xl font-bold tracking-[-0.03em]"
                    data-testid="payment-receipt-card-amount"
                >
                    {formatCentavos(card.amount)}
                </p>
                <dl className="space-y-0.5 text-xs">
                    {[
                        ...(card.fee > 0
                            ? [
                                  {
                                      label: 'Convenience fee',
                                      value: formatCentavos(card.fee),
                                  },
                                  {
                                      label: 'Total charged',
                                      value: formatCentavos(card.total),
                                  },
                              ]
                            : []),
                        { label: 'Paid with', value: card.method },
                        {
                            label: 'Paid on',
                            value: paidAtFormatter.format(
                                new Date(card.paidAt),
                            ),
                        },
                        { label: 'Receipt', value: card.receiptNumber },
                        { label: 'Reference', value: card.paymongoReference },
                    ].map((row) => (
                        <div
                            key={row.label}
                            className="flex justify-between gap-3"
                        >
                            <dt className="text-secondary-foreground">
                                {row.label}
                            </dt>
                            <dd className="min-w-0 truncate text-right font-medium">
                                {row.value}
                            </dd>
                        </div>
                    ))}
                </dl>
            </div>
        </div>
    </div>
);

export default PaymentReceiptCard;
