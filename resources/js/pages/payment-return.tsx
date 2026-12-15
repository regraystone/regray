import { Head, Link, usePage, usePoll } from '@inertiajs/react';
import { CheckCircle2, Clock, XCircle } from 'lucide-react';
import { useEffect } from 'react';
import { Button } from '@/components/ui/button';
import { formatCentavos } from '@/lib/convenience-fee';

type PaymentReturnProps = {
    payment: {
        id: number;
        status: 'pending' | 'paid' | 'failed' | 'expired';
        method: string;
        amount: number;
        fee: number;
        total: number;
        receiptNumber: string | null;
        paidAt: string | null;
        /** The client left PayMongo's page without paying. */
        cancelled: boolean;
    };
    /** paidToward: the inquiry's reference, or the back job's (BJ-…) it paid toward. */
    inquiry: {
        reference: string;
        name: string;
        url: string;
        paidToward: string;
    };
};

/** How often the page asks again while PayMongo is still confirming. */
const CHECK_EVERY = 4000;

/** How long it keeps asking before leaving it to the receipt in the chat. */
const STOP_AFTER = 3 * 60 * 1000;

/**
 * Where PayMongo's checkout sends the client back. It shows the payment as
 * PayMongo reports it to the server (OnlinePaymentController), never as the
 * URL says: paid with its receipt, still being confirmed (asking again every
 * few seconds), or not paid.
 */
const PaymentReturn = () => {
    const { payment, inquiry } = usePage<PaymentReturnProps>().props;
    const isPending = payment.status === 'pending' && !payment.cancelled;
    const { stop } = usePoll(
        CHECK_EVERY,
        { only: ['payment'] },
        { autoStart: isPending },
    );

    useEffect(() => {
        if (!isPending) {
            stop();

            return;
        }

        const timer = window.setTimeout(stop, STOP_AFTER);

        return () => window.clearTimeout(timer);
    }, [isPending, stop]);

    const outcome =
        payment.status === 'paid'
            ? {
                  Icon: CheckCircle2,
                  title: 'Payment received',
                  text: `Thank you. ${formatCentavos(payment.amount)} is now recorded toward ${inquiry.paidToward}. Your receipt ${payment.receiptNumber ?? ''} is in your chat with us and in your email.`,
              }
            : isPending
              ? {
                    Icon: Clock,
                    title: 'Confirming your payment',
                    text: 'PayMongo is confirming your payment. This usually takes a few seconds; you may also leave this page, and your receipt will appear in your chat with us once it goes through.',
                }
              : {
                    Icon: XCircle,
                    title: 'Payment not completed',
                    text: 'Nothing was charged. You can try again from the payment request in your chat or from your inquiry.',
                };

    return (
        <>
            <Head title={outcome.title} />

            <div className="mx-auto flex w-full max-w-md flex-col items-center gap-4 px-5 py-16 text-center">
                <outcome.Icon
                    className="size-12 text-secondary-foreground"
                    strokeWidth={1.5}
                    aria-hidden
                />
                <h1
                    className="text-2xl font-bold tracking-[-0.03em]"
                    data-testid="payment-return-title"
                >
                    {outcome.title}
                </h1>
                <p className="text-sm text-secondary-foreground">
                    {outcome.text}
                </p>

                {payment.status === 'paid' ? (
                    <dl className="w-full space-y-1 rounded-md border border-sidebar-border p-4 text-left text-sm">
                        <div className="flex justify-between gap-4">
                            <dt className="text-secondary-foreground">
                                Paid with
                            </dt>
                            <dd>{payment.method}</dd>
                        </div>
                        {payment.fee > 0 ? (
                            <div className="flex justify-between gap-4">
                                <dt className="text-secondary-foreground">
                                    Convenience fee
                                </dt>
                                <dd>{formatCentavos(payment.fee)}</dd>
                            </div>
                        ) : null}
                        <div className="flex justify-between gap-4 font-bold">
                            <dt>Total charged</dt>
                            <dd>{formatCentavos(payment.total)}</dd>
                        </div>
                    </dl>
                ) : null}

                <Button asChild>
                    <Link href={inquiry.url}>Back to {inquiry.reference}</Link>
                </Button>
            </div>
        </>
    );
};

export default PaymentReturn;
