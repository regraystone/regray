import { CheckCircle2, CircleSlash, Wallet } from 'lucide-react';
import { useState } from 'react';
import {
    CARD_COLUMN,
    CARD_DETAILS,
    CARD_MEDIA,
    CARD_SURFACE,
} from '@/components/conversations/card-layout';
import CardHeader from '@/components/conversations/card-header';
import PayDialog from '@/components/payments/pay-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatCentavos } from '@/lib/convenience-fee';
import type { PaymentRequestCard as PaymentRequestCardData } from '@/types/message';

const STATUS_ICONS = {
    open: Wallet,
    paid: CheckCircle2,
    cancelled: CircleSlash,
} as const;

/**
 * A payment request accounting sent, as a card in a thread, built from the
 * `payment_request_card` message. It reads the request as it is now: once
 * paid or cancelled it says so in place, and Pay is gone.
 *
 * Pay is there only for the inquiry's own client while the request is open
 * (`canPay`); it opens the pay dialog, which goes on to PayMongo's checkout.
 * Everyone else sees the card without it.
 */
const PaymentRequestCard = ({ card }: { card: PaymentRequestCardData }) => {
    const [paying, setPaying] = useState(false);
    const Icon = STATUS_ICONS[card.status];

    return (
        <div className={CARD_COLUMN} data-testid="payment-request-card">
            <CardHeader
                headline="Payment request"
                occurredAt={card.occurredAt}
                label
            />

            <div className={CARD_SURFACE}>
                <span
                    aria-hidden
                    className={`${CARD_MEDIA} flex flex-col items-center justify-center gap-1 text-secondary-foreground`}
                >
                    <Icon className="size-10" strokeWidth={1.5} />
                    <span className="text-[0.65rem] font-bold tracking-wider uppercase">
                        {card.backJob?.reference ?? card.reference}
                    </span>
                </span>

                <div className={CARD_DETAILS}>
                    <div className="flex items-start justify-between gap-2">
                        <p
                            className="min-w-0 truncate text-sm font-bold text-foreground"
                            title={card.label}
                        >
                            {card.label}
                        </p>
                        <Badge
                            variant={
                                card.status === 'paid' ? 'default' : 'secondary'
                            }
                            className="shrink-0"
                            data-testid="payment-request-card-status"
                        >
                            {card.statusLabel}
                        </Badge>
                    </div>
                    <p
                        className="text-2xl font-bold tracking-[-0.03em]"
                        data-testid="payment-request-card-amount"
                    >
                        {formatCentavos(card.amount)}
                    </p>
                    <p
                        className="truncate text-xs text-secondary-foreground"
                        data-testid="payment-request-card-for"
                    >
                        {card.backJob
                            ? `Back job: ${card.backJob.title} (${card.reference})`
                            : card.inquiryName}
                    </p>
                    {card.note ? (
                        <p className="text-xs break-words text-secondary-foreground">
                            {card.note}
                        </p>
                    ) : null}
                    {card.status === 'cancelled' && card.cancelReason ? (
                        <p className="text-xs text-secondary-foreground">
                            {card.cancelReason}
                        </p>
                    ) : null}

                    {card.canPay && card.payUrl ? (
                        <div className="mt-auto pt-1">
                            <Button
                                type="button"
                                size="sm"
                                onClick={() => setPaying(true)}
                                data-testid="payment-request-card-pay"
                            >
                                Pay {formatCentavos(card.amount)}
                            </Button>
                            <PayDialog
                                open={paying}
                                onOpenChange={setPaying}
                                payUrl={card.payUrl}
                                target={{
                                    kind: 'request',
                                    paymentRequestId: card.id,
                                    label: card.label,
                                    amount: card.amount,
                                    methods: card.methods,
                                }}
                            />
                        </div>
                    ) : null}
                </div>
            </div>
        </div>
    );
};

export default PaymentRequestCard;
