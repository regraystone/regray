import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';

/**
 * Naming a folder, when it is made on the Saved page or renamed on its own
 * page. The caller owns the request; this is the form.
 */
const FolderNameDialog = ({
    open,
    onOpenChange,
    title,
    description,
    submitLabel,
    name,
    onNameChange,
    error,
    processing,
    onSubmit,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description: string;
    submitLabel: string;
    name: string;
    onNameChange: (name: string) => void;
    error?: string;
    processing: boolean;
    onSubmit: () => void;
}) => (
    <Dialog open={open} onOpenChange={onOpenChange}>
        <DialogContent className="sm:max-w-md">
            <form
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    onSubmit();
                }}
                className="grid gap-5"
            >
                <div>
                    <DialogTitle className="text-lg font-bold">
                        {title}
                    </DialogTitle>
                    <DialogDescription className="mt-1 text-sm text-secondary-foreground">
                        {description}
                    </DialogDescription>
                </div>
                <div className="grid gap-2">
                    <label htmlFor="folder-name" className="text-sm font-bold">
                        Folder name
                    </label>
                    <Input
                        id="folder-name"
                        autoFocus
                        maxLength={50}
                        placeholder="Like Living room or Kitchen ideas"
                        value={name}
                        onChange={(event) => onNameChange(event.target.value)}
                        aria-invalid={error ? true : undefined}
                        aria-describedby={
                            error ? 'folder-name-error' : undefined
                        }
                    />
                    {error ? (
                        <p
                            id="folder-name-error"
                            className="text-sm text-destructive"
                        >
                            {error}
                        </p>
                    ) : null}
                </div>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="ghost"
                        onClick={() => onOpenChange(false)}
                    >
                        Cancel
                    </Button>
                    <Button
                        type="submit"
                        disabled={processing || name.trim() === ''}
                    >
                        {submitLabel}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
);

export default FolderNameDialog;
