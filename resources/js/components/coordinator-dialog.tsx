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

export type CoordinatorOption = { id: number; name: string };

/** Said when there is no service coordinator account to pick. */
export const NO_COORDINATORS =
    'There are no service coordinator accounts yet. Ask an admin to create one.';

/**
 * Gives a closed inquiry its service coordinator, or changes the one it has
 * (the owner and the admin): the Inquiry list's Service coordinator row
 * action. Sent as `coordinatorId`; the server decides who may.
 */
const CoordinatorDialog = ({
    open,
    onOpenChange,
    reference,
    current,
    coordinators,
    submitUrl,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    reference: string;
    /** The coordinator it has now, or null. */
    current: CoordinatorOption | null;
    coordinators: CoordinatorOption[];
    submitUrl: string;
}) => {
    const [chosen, setChosen] = useState('');
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const options = coordinators.filter(
        (coordinator) => coordinator.id !== current?.id,
    );

    useEffect(() => {
        if (open) {
            setChosen('');
            setError(null);
        }
    }, [open]);

    const confirm = () => {
        if (chosen === '') {
            return;
        }

        router.post(
            submitUrl,
            { coordinatorId: Number(chosen) },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => onOpenChange(false),
                onError: (bag) =>
                    setError(
                        (bag as Record<string, string>).coordinatorId ??
                            Object.values(bag)[0] ??
                            null,
                    ),
            },
        );
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => !saving && onOpenChange(next)}
        >
            <DialogContent data-testid="coordinator-dialog">
                <DialogHeader>
                    <DialogTitle className="text-2xl font-bold tracking-[-0.03em]">
                        {current === null
                            ? 'Assign service coordinator'
                            : 'Change service coordinator'}
                    </DialogTitle>
                    <DialogDescription>
                        {current === null
                            ? `Who looks after ${reference}'s client now the project is closed. They join its group chat.`
                            : `${current.name} looks after ${reference}'s client now. The new coordinator takes their place in its group chat.`}
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-3">
                    <Label
                        htmlFor="coordinator-choice"
                        className="text-sm font-bold tracking-[0.05em] uppercase"
                    >
                        Service coordinator
                    </Label>
                    {options.length === 0 ? (
                        <p className="text-sm text-secondary-foreground">
                            {coordinators.length === 0
                                ? NO_COORDINATORS
                                : 'There is no other service coordinator to choose.'}
                        </p>
                    ) : (
                        <Select value={chosen} onValueChange={setChosen}>
                            <SelectTrigger
                                id="coordinator-choice"
                                className="w-full rounded-none"
                            >
                                <SelectValue placeholder="Choose one" />
                            </SelectTrigger>
                            <SelectContent>
                                {options.map((coordinator) => (
                                    <SelectItem
                                        key={coordinator.id}
                                        value={String(coordinator.id)}
                                        className="rounded-none"
                                    >
                                        {coordinator.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                    {error ? (
                        <p className="text-xs text-destructive">{error}</p>
                    ) : null}
                </div>

                <DialogFooter className="mt-2">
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
                        onClick={confirm}
                        disabled={chosen === '' || saving}
                    >
                        {saving ? (
                            <Spinner className="motion-reduce:animate-none" />
                        ) : null}
                        Confirm
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
};

export default CoordinatorDialog;
