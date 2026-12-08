import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { reassign } from '@/routes/inquiries/staff';
import type { QuoteInquiryDetails } from '@/types/quote';

export type ReassignableStaff = NonNullable<
    QuoteInquiryDetails['staffReassignment']
>[number];

/**
 * The admin replacing one of the inquiry's assigned staff with another active
 * staff member of the same role. Sent as `fromUserId` and `toUserId`; the
 * server decides who may (the admin alone) and whom.
 */
const ReassignStaffDialog = ({
    reference,
    member,
    onClose,
}: {
    reference: string;
    /** Who is being replaced; null while closed. */
    member: ReassignableStaff | null;
    onClose: () => void;
}) => {
    const [chosen, setChosen] = useState('');
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        if (member !== null) {
            setChosen('');
            setError(null);
        }
    }, [member]);

    const confirm = () => {
        if (member === null || chosen === '') {
            return;
        }

        router.post(
            reassign.url(reference),
            { fromUserId: member.userId, toUserId: Number(chosen) },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => onClose(),
                onError: (bag) =>
                    setError(
                        (bag as Record<string, string>).toUserId ??
                            Object.values(bag)[0] ??
                            null,
                    ),
            },
        );
    };

    const role = member?.roleLabel ?? 'staff member';

    return (
        <Dialog
            open={member !== null}
            onOpenChange={(next) => !next && !saving && onClose()}
        >
            <DialogContent data-testid="reassign-staff-dialog">
                <DialogHeader>
                    <DialogTitle className="text-2xl font-bold tracking-[-0.03em]">
                        Reassign {role}
                    </DialogTitle>
                    <DialogDescription>
                        {member === null
                            ? null
                            : `${member.name} is ${reference}'s ${role} now. Whoever you choose takes over the inquiry and their place in its group chat, if it has one. Its details, files, messages and history stay as they are.`}
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-3">
                    <Label
                        htmlFor="reassign-staff-choice"
                        className="text-sm font-bold tracking-[0.05em] uppercase"
                    >
                        New {role}
                    </Label>
                    {member !== null && member.options.length === 0 ? (
                        <p className="text-sm text-secondary-foreground">
                            There is no other active {role} to choose.
                        </p>
                    ) : (
                        <Select value={chosen} onValueChange={setChosen}>
                            <SelectTrigger
                                id="reassign-staff-choice"
                                className="w-full rounded-none"
                            >
                                <SelectValue placeholder="Choose one" />
                            </SelectTrigger>
                            <SelectContent>
                                {(member?.options ?? []).map((option) => (
                                    <SelectItem
                                        key={option.id}
                                        value={String(option.id)}
                                        className="rounded-none"
                                    >
                                        {option.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                    {error ? (
                        <p className="text-xs text-destructive" role="alert">
                            {error}
                        </p>
                    ) : null}
                </div>

                <DialogFooter className="mt-2">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={onClose}
                        disabled={saving}
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        onClick={confirm}
                        disabled={chosen === '' || saving}
                    >
                        {saving ? (
                            <Spinner className="motion-reduce:animate-none" />
                        ) : null}
                        Reassign
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
};

export default ReassignStaffDialog;
