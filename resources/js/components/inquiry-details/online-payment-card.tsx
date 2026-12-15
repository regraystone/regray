import { router } from '@inertiajs/react';
import { useId, useState } from 'react';
import {
    CountBadge,
    DetailsCard,
    dateTimeFormatter,
} from '@/components/inquiry-details/shared';
import PayDialog, { type PayTarget } from '@/components/payments/pay-dialog';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { centavosFromPesos, formatCentavos } from '@/lib/convenience-fee';
import type { OnlinePaymentPanel } from '@/types/quote';

/**
 * Accounting asks the client to pay an amount online: what for, how much and
 * an optional note. It posts a payment request card in the inquiry's thread.
 */
const RequestPaymentDialog = ({
    open,
    onOpenChange,
    requestUrl,
    available,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    requestUrl: string;
    /** What may still be asked for: the balance less the open requests. */
    available: number;
}) => {
    const ids = { amount: useId(), label: useId(), note: useId() };
    const [amount, setAmount] = useState('');
    const [label, setLabel] = useState('');
    const [note, setNote] = useState('');
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const centavos = centavosFromPesos(amount);

    const send = () =>
        router.post(
            requestUrl,
            { amount: amount.replaceAll(',', ''), label, note },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    setAmount('');
                    setLabel('');
                    setNote('');
                    onOpenChange(false);
                },
                onError: (bag) => setErrors(bag as Record<string, string>),
            },
        );

    const error = (field: string) =>
        errors[field] ? (
            <p className="text-xs text-destructive" role="alert">
                {errors[field]}
            </p>
        ) : null;

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => !saving && onOpenChange(next)}
        >
            <DialogContent
                className="sm:max-w-lg"
                data-testid="request-payment-dialog"
            >
                <DialogHeader>
                    <DialogTitle className="text-2xl font-bold tracking-[-0.03em]">
                        Request payment
                    </DialogTitle>
                    <DialogDescription>
                        The client gets a card in their chat to pay online. Up
                        to {formatCentavos(available)} may be asked for now.
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-4">
                    <div className="space-y-1.5">
                        <Label htmlFor={ids.label}>What is it for?</Label>
                        <Input
                            id={ids.label}
                            value={label}
                            maxLength={60}
                            placeholder="50% down payment"
                            onChange={(event) => setLabel(event.target.value)}
                        />
                        {error('label')}
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor={ids.amount}>Amount (₱)</Label>
                        <Input
                            id={ids.amount}
                            inputMode="decimal"
                            value={amount}
                            onChange={(event) => setAmount(event.target.value)}
                        />
                        {error('amount')}
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor={ids.note}>
                            Note for the client (optional)
                        </Label>
                        <Textarea
                            id={ids.note}
                            value={note}
                            maxLength={255}
                            onChange={(event) => setNote(event.target.value)}
                        />
                        {error('note')}
                    </div>
                </div>

                <DialogFooter className="mt-2 border-t border-sidebar-border pt-4">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                        disabled={saving}
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        onClick={send}
                        disabled={
                            saving ||
                            centavos === null ||
                            centavos <= 0 ||
                            label.trim() === ''
                        }
                    >
                        {saving ? (
                            <Spinner className="motion-reduce:animate-none" />
                        ) : null}
                        Send request
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
};

/**
 * The Online payments card on an inquiry's page (and on an out-of-scope
 * back job's, for accounting): the balance, each payment
 * request and each online payment's receipt. The client pays from here (Pay
 * on an open request, or Pay balance for an amount of their own); accounting
 * sends and withdraws requests. Who may do what is the server's
 * (InquiryPaymentPanel).
 */
export const OnlinePaymentCard = ({ panel }: { panel: OnlinePaymentPanel }) => {
    const [paying, setPaying] = useState<PayTarget | null>(null);
    const [requesting, setRequesting] = useState(false);
    const available = Math.max(panel.owed - panel.openRequested, 0);

    const withdraw = (cancelUrl: string) => {
        if (window.confirm('Withdraw this payment request?')) {
            router.delete(cancelUrl, { preserveScroll: true });
        }
    };

    return (
        <DetailsCard
            titleId="inquiry-online-payments-title"
            title="Online payments"
            aside={<CountBadge count={panel.receipts.length} />}
            testId="inquiry-online-payments"
            className="lg:col-span-2"
        >
            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-sidebar-border px-4 py-3 sm:px-5">
                <div>
                    <p className="text-xs text-secondary-foreground">Balance</p>
                    <p
                        className="text-2xl font-bold tracking-[-0.03em]"
                        data-testid="online-payments-owed"
                    >
                        {formatCentavos(panel.owed)}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {panel.canPay && panel.payUrl && panel.owed > 0 ? (
                        <Button
                            type="button"
                            onClick={() =>
                                setPaying({
                                    kind: 'balance',
                                    owed: panel.owed,
                                    minimum: panel.minimum,
                                    feeRules: panel.feeRules,
                                    qrphMax: panel.qrphMax,
                                })
                            }
                            data-testid="online-payments-pay-balance"
                        >
                            Pay balance
                        </Button>
                    ) : null}
                    {panel.canRequest && panel.requestUrl ? (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setRequesting(true)}
                            disabled={available <= 0}
                            data-testid="online-payments-request"
                        >
                            Request payment
                        </Button>
                    ) : null}
                </div>
            </div>

            {panel.requests.length > 0 ? (
                <ul className="divide-y divide-dashed divide-sidebar-border border-t border-sidebar-border px-4 sm:px-5">
                    {[...panel.requests].reverse().map((request) => (
                        <li
                            key={request.id}
                            className="flex flex-wrap items-center justify-between gap-3 py-3"
                            data-testid="online-payments-request-row"
                        >
                            <div className="min-w-0">
                                <p className="text-sm font-bold break-words">
                                    {request.label} ·{' '}
                                    {formatCentavos(request.amount)}
                                </p>
                                <p className="text-xs text-secondary-foreground">
                                    {dateTimeFormatter.format(
                                        new Date(request.createdAt),
                                    )}
                                    {request.requestedBy
                                        ? ` · by ${request.requestedBy}`
                                        : ''}
                                    {request.status === 'cancelled' &&
                                    request.cancelReason
                                        ? ` · ${request.cancelReason}`
                                        : ''}
                                </p>
                            </div>
                            <div className="flex items-center gap-2">
                                <Badge
                                    variant={
                                        request.status === 'paid'
                                            ? 'default'
                                            : 'secondary'
                                    }
                                >
                                    {request.statusLabel}
                                </Badge>
                                {panel.canPay &&
                                panel.payUrl &&
                                request.methods.length > 0 ? (
                                    <Button
                                        type="button"
                                        size="sm"
                                        onClick={() =>
                                            setPaying({
                                                kind: 'request',
                                                paymentRequestId: request.id,
                                                label: request.label,
                                                amount: request.amount,
                                                methods: request.methods,
                                            })
                                        }
                                    >
                                        Pay
                                    </Button>
                                ) : null}
                                {request.cancelUrl ? (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            withdraw(request.cancelUrl ?? '')
                                        }
                                    >
                                        Withdraw
                                    </Button>
                                ) : null}
                            </div>
                        </li>
                    ))}
                </ul>
            ) : null}

            {panel.receipts.length > 0 ? (
                <ul className="divide-y divide-dashed divide-sidebar-border border-t border-sidebar-border px-4 sm:px-5">
                    {[...panel.receipts].reverse().map((receipt) => (
                        <li
                            key={receipt.id}
                            className="flex flex-wrap items-baseline justify-between gap-3 py-3"
                            data-testid="online-payments-receipt-row"
                        >
                            <div className="min-w-0">
                                <p className="text-sm font-bold">
                                    {receipt.receiptNumber} ·{' '}
                                    {formatCentavos(receipt.amount)}
                                </p>
                                <p className="text-xs break-words text-secondary-foreground">
                                    {receipt.method}
                                    {receipt.fee > 0
                                        ? ` · ${formatCentavos(receipt.fee)} fee`
                                        : ''}
                                    {` · ${receipt.paymongoReference}`}
                                </p>
                            </div>
                            {receipt.paidAt ? (
                                <time
                                    dateTime={receipt.paidAt}
                                    className="text-xs whitespace-nowrap text-secondary-foreground"
                                >
                                    {dateTimeFormatter.format(
                                        new Date(receipt.paidAt),
                                    )}
                                </time>
                            ) : null}
                        </li>
                    ))}
                </ul>
            ) : null}

            {paying && panel.payUrl ? (
                <PayDialog
                    open
                    onOpenChange={(open) => !open && setPaying(null)}
                    payUrl={panel.payUrl}
                    target={paying}
                />
            ) : null}
            {panel.canRequest && panel.requestUrl ? (
                <RequestPaymentDialog
                    open={requesting}
                    onOpenChange={setRequesting}
                    requestUrl={panel.requestUrl}
                    available={available}
                />
            ) : null}
        </DetailsCard>
    );
};
