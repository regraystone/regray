import { router } from '@inertiajs/react';
import { LockKeyhole } from 'lucide-react';
import { useId, useMemo, useState } from 'react';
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
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Spinner } from '@/components/ui/spinner';
import {
    centavosFromPesos,
    convenienceFee,
    formatCentavos,
    type FeeRule,
} from '@/lib/convenience-fee';
import type { PaymentMethodOption } from '@/types/message';

/**
 * What the client is paying: a payment request accounting sent (its amount
 * and each method's figures, from the server), or an amount of their own
 * toward the balance (figures worked out here from the fee rules as they
 * type). Amounts are whole centavos.
 */
export type PayTarget =
    | {
          kind: 'request';
          paymentRequestId: number;
          label: string;
          amount: number;
          methods: PaymentMethodOption[];
      }
    | {
          kind: 'balance';
          owed: number;
          minimum: number;
          feeRules: FeeRule[];
          qrphMax: number;
      };

/**
 * Pay online: choose how, see the convenience fee and the total before
 * paying, then go to PayMongo's secure checkout to finish. Card details are
 * typed on PayMongo's page, never on Regray's. The server works out the
 * amount and the fee again; what is charged is its figure, which these match.
 */
const PayDialog = ({
    open,
    onOpenChange,
    payUrl,
    target,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    payUrl: string;
    target: PayTarget;
}) => {
    const headingId = useId();
    const amountId = useId();
    const [typed, setTyped] = useState(
        target.kind === 'balance' ? (target.owed / 100).toFixed(2) : '',
    );
    const [method, setMethod] = useState<string>('');
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const amount =
        target.kind === 'request' ? target.amount : centavosFromPesos(typed);
    const amountProblem =
        target.kind === 'request'
            ? null
            : amount === null
              ? 'Enter an amount in pesos.'
              : amount > target.owed
                ? `Pay at most the balance of ${formatCentavos(target.owed)}.`
                : amount < Math.min(target.minimum, target.owed)
                  ? `Pay at least ${formatCentavos(Math.min(target.minimum, target.owed))}.`
                  : null;

    const methods = useMemo<PaymentMethodOption[]>(() => {
        if (target.kind === 'request') {
            return target.methods;
        }

        return target.feeRules.map((rule) => {
            const figures = convenienceFee(rule, amount ?? 0);
            const overCap =
                rule.method === 'qrph' && figures.total > target.qrphMax;

            return {
                method: rule.method,
                label: rule.label,
                ...figures,
                available: !overCap,
                reason: overCap
                    ? `QR Ph takes up to ${formatCentavos(target.qrphMax)} at a time.`
                    : null,
            };
        });
    }, [target, amount]);

    const chosen = methods.find(
        (option) => option.method === method && option.available,
    );
    const canPay =
        chosen !== undefined && amountProblem === null && amount !== null;

    const pay = () => {
        if (!canPay) {
            return;
        }

        router.post(
            payUrl,
            {
                method,
                ...(target.kind === 'request'
                    ? { paymentRequestId: target.paymentRequestId }
                    : { amount: (amount / 100).toFixed(2) }),
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onError: (bag) => setErrors(bag as Record<string, string>),
            },
        );
    };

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
                className="max-h-[90svh] overflow-y-auto sm:max-w-lg"
                data-testid="pay-dialog"
            >
                <DialogHeader>
                    <DialogTitle className="text-2xl font-bold tracking-[-0.03em]">
                        {target.kind === 'request'
                            ? `Pay ${formatCentavos(target.amount)}`
                            : 'Pay toward your balance'}
                    </DialogTitle>
                    <DialogDescription>
                        {target.kind === 'request'
                            ? target.label
                            : `Your balance is ${formatCentavos(target.owed)}. You may pay all of it or part of it.`}
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-5">
                    {target.kind === 'balance' ? (
                        <div className="space-y-1.5">
                            <Label htmlFor={amountId}>Amount (₱)</Label>
                            <Input
                                id={amountId}
                                inputMode="decimal"
                                value={typed}
                                onChange={(event) =>
                                    setTyped(event.target.value)
                                }
                                aria-invalid={amountProblem !== null}
                                data-testid="pay-dialog-amount"
                            />
                            {amountProblem ? (
                                <p className="text-xs text-destructive">
                                    {amountProblem}
                                </p>
                            ) : null}
                            {error('amount')}
                        </div>
                    ) : null}

                    <div className="space-y-2">
                        <p
                            id={headingId}
                            className="text-sm font-bold text-foreground"
                        >
                            How would you like to pay?
                        </p>
                        <RadioGroup
                            value={method}
                            onValueChange={setMethod}
                            aria-labelledby={headingId}
                            className="grid gap-2"
                        >
                            {methods.map((option) => (
                                <label
                                    key={option.method}
                                    className={`flex items-start gap-3 rounded-md border-2 border-sidebar-border p-3 transition-colors ${
                                        option.available
                                            ? 'cursor-pointer hover:border-foreground'
                                            : 'cursor-not-allowed opacity-60'
                                    }`}
                                    data-testid={`pay-method-${option.method}`}
                                >
                                    <RadioGroupItem
                                        value={option.method}
                                        disabled={!option.available}
                                        className="mt-0.5"
                                    />
                                    <span className="min-w-0 flex-1 text-sm">
                                        <span className="block font-bold">
                                            {option.label}
                                        </span>
                                        <span className="block text-xs text-secondary-foreground">
                                            {option.reason ??
                                                (option.fee > 0
                                                    ? `+ ${formatCentavos(option.fee)} convenience fee`
                                                    : 'No convenience fee')}
                                        </span>
                                    </span>
                                    {option.available && amount !== null ? (
                                        <span className="shrink-0 text-sm font-bold whitespace-nowrap">
                                            {formatCentavos(option.total)}
                                        </span>
                                    ) : null}
                                </label>
                            ))}
                        </RadioGroup>
                        {error('method')}
                    </div>

                    {chosen && amount !== null && amountProblem === null ? (
                        <dl
                            className="space-y-1 rounded-md bg-secondary p-3 text-sm"
                            data-testid="pay-dialog-summary"
                        >
                            <div className="flex justify-between gap-4">
                                <dt className="text-secondary-foreground">
                                    Toward your project
                                </dt>
                                <dd>{formatCentavos(amount)}</dd>
                            </div>
                            <div className="flex justify-between gap-4">
                                <dt className="text-secondary-foreground">
                                    Convenience fee
                                </dt>
                                <dd>{formatCentavos(chosen.fee)}</dd>
                            </div>
                            <div className="flex justify-between gap-4 border-t border-sidebar-border pt-1 font-bold">
                                <dt>You pay</dt>
                                <dd>{formatCentavos(chosen.total)}</dd>
                            </div>
                        </dl>
                    ) : null}

                    <p className="flex items-start gap-2 text-xs text-secondary-foreground">
                        <LockKeyhole
                            className="mt-0.5 size-3.5 shrink-0"
                            aria-hidden
                        />
                        You will finish on PayMongo&apos;s secure page. Regray
                        never sees your card details. Your receipt appears in
                        your chat with us once the payment goes through.
                    </p>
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
                        onClick={pay}
                        disabled={!canPay || saving}
                        data-testid="pay-dialog-submit"
                    >
                        {saving ? (
                            <Spinner className="motion-reduce:animate-none" />
                        ) : null}
                        {chosen && amountProblem === null
                            ? `Pay ${formatCentavos(chosen.total)}`
                            : 'Pay'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
};

export default PayDialog;
