import { useForm } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { REWARD_ICONS } from '@/components/rewards/rewards-sections';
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
import { Textarea } from '@/components/ui/textarea';
import { formatPoints, pointsValue } from '@/lib/rewards';
import type { RewardKindName } from '@/lib/rewards';
import { cn } from '@/lib/utils';
import { store } from '@/routes/rewards/redemptions';
import type { RewardKindOption } from '@/types/rewards';

/**
 * Redeem Points: the client picks a reward and how many points, and the
 * request goes to the team, holding the points until it is approved. Too few
 * points to redeem leaves the button off, with why.
 */
export default function RedeemDialog({
    available,
    minimum,
    rewardKinds,
}: {
    available: number;
    minimum: number;
    rewardKinds: RewardKindOption[];
}) {
    const [open, setOpen] = useState(false);
    const form = useForm<{
        reward: RewardKindName | '';
        points: string;
        note: string;
    }>({ reward: '', points: '', note: '' });
    const canRedeem = available >= minimum;
    const points = Number.parseInt(form.data.points, 10);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setOpen(false);
            },
        });
    };

    return (
        <>
            <Button
                type="button"
                size="lg"
                className="w-full bg-[#f4efe7] text-[#1d1b19] hover:bg-white"
                disabled={!canRedeem}
                onClick={() => setOpen(true)}
            >
                Redeem Points <ArrowRight aria-hidden="true" />
            </Button>
            {!canRedeem ? (
                <p className="text-sm text-white/70">
                    You can redeem once you have {formatPoints(minimum)} points.
                </p>
            ) : null}

            <Dialog
                open={open}
                onOpenChange={(next) => {
                    setOpen(next);

                    if (!next) {
                        form.clearErrors();
                    }
                }}
            >
                <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-lg">
                    <form onSubmit={submit} className="flex flex-col gap-5">
                        <DialogHeader>
                            <DialogTitle>Redeem points</DialogTitle>
                            <DialogDescription>
                                You have {formatPoints(available)} points (
                                {pointsValue(available)}). Our team will review
                                your request and let you know once it is
                                approved.
                            </DialogDescription>
                        </DialogHeader>

                        <fieldset className="flex flex-col gap-2">
                            <legend className="mb-2 text-sm font-medium">
                                Reward
                            </legend>
                            <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                {rewardKinds.map((kind) => {
                                    const Icon = REWARD_ICONS[kind.value];
                                    const selected =
                                        form.data.reward === kind.value;

                                    return (
                                        <label
                                            key={kind.value}
                                            className={cn(
                                                'flex cursor-pointer items-center gap-3 rounded-lg border p-3 text-sm transition-colors',
                                                selected
                                                    ? 'border-foreground bg-muted'
                                                    : 'hover:bg-muted/60',
                                            )}
                                        >
                                            <input
                                                type="radio"
                                                name="reward"
                                                value={kind.value}
                                                checked={selected}
                                                onChange={() =>
                                                    form.setData(
                                                        'reward',
                                                        kind.value,
                                                    )
                                                }
                                                className="sr-only"
                                            />
                                            <Icon
                                                className="size-5 shrink-0 stroke-[1.4]"
                                                aria-hidden="true"
                                            />
                                            {kind.label}
                                        </label>
                                    );
                                })}
                            </div>
                            <InputError message={form.errors.reward} />
                        </fieldset>

                        <div className="flex flex-col gap-2">
                            <Label htmlFor="redeem-points">Points</Label>
                            <Input
                                id="redeem-points"
                                type="number"
                                inputMode="numeric"
                                min={minimum}
                                max={available}
                                step={1}
                                value={form.data.points}
                                onChange={(event) =>
                                    form.setData('points', event.target.value)
                                }
                                placeholder={`${formatPoints(minimum)} to ${formatPoints(available)}`}
                                required
                            />
                            <p className="text-sm text-muted-foreground">
                                {Number.isFinite(points) && points > 0
                                    ? `Worth ${pointsValue(points)}`
                                    : `At least ${formatPoints(minimum)} points. 1 point is worth ₱0.25.`}
                            </p>
                            <InputError message={form.errors.points} />
                        </div>

                        <div className="flex flex-col gap-2">
                            <Label htmlFor="redeem-note">
                                Note for our team (optional)
                            </Label>
                            <Textarea
                                id="redeem-note"
                                maxLength={500}
                                value={form.data.note}
                                onChange={(event) =>
                                    form.setData('note', event.target.value)
                                }
                                placeholder="Which project or item it is for"
                            />
                            <InputError message={form.errors.note} />
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setOpen(false)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    form.processing || form.data.reward === ''
                                }
                            >
                                Send request
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
