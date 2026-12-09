import { Link, router, useHttp } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import ConfirmDialog from '@/components/confirm-dialog';
import FolderCover from '@/components/saved/folder-cover';
import FolderNameDialog from '@/components/saved/folder-name-dialog';
import { destroy, show, store } from '@/routes/saved/folders';
import type { SavedFolderTile } from '@/types/saved';

/**
 * The Saved page's folders, as Pinterest shows boards: Create folder first,
 * then each folder as its cover, name and count, opening its own page. A
 * folder made here starts empty; a heart's "Save to" puts pieces in. Edit,
 * as Airbnb's wishlists have it, puts an X on each folder to delete it, once
 * asked (its pieces stay saved); Done puts the folders back to opening.
 */
const SavedFolders = ({ folders }: { folders: SavedFolderTile[] }) => {
    const [creating, setCreating] = useState(false);
    const [editing, setEditing] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState<SavedFolderTile | null>(
        null,
    );
    const [isDeleting, setIsDeleting] = useState(false);
    // Nothing left to edit once the last folder goes.
    const isEditing = editing && folders.length > 0;

    const deleteFolder = () => {
        if (deleteTarget === null) {
            return;
        }

        const { id, name } = deleteTarget;

        router.delete(destroy.url({ folder: id }), {
            preserveScroll: true,
            onStart: () => setIsDeleting(true),
            onSuccess: () => {
                setDeleteTarget(null);
                toast.success(`Folder ${name} deleted`);
            },
            onError: () =>
                toast.error(
                    'The folder could not be deleted. Please try again.',
                ),
            onFinish: () => setIsDeleting(false),
        });
    };
    const create = useHttp<{ name: string }, { folder: { name: string } }>({
        name: '',
    });

    const close = (open: boolean) => {
        setCreating(open);

        if (!open) {
            create.resetAndClearErrors();
        }
    };

    const submit = async () => {
        try {
            const response = await create.post(store.url());

            close(false);
            toast.success(`Folder ${response.folder.name} made`);
            router.reload({ only: ['folders'] });
        } catch (error) {
            if (
                (error as { response?: { status?: number } }).response
                    ?.status !== 422
            ) {
                toast.error('The folder could not be made. Please try again.');
            }
        }
    };

    return (
        <section
            aria-labelledby="saved-folders"
            className="mt-8 border-t border-border pt-8"
        >
            <div className="mb-5 flex items-center justify-between gap-4">
                <h2
                    id="saved-folders"
                    className="font-sans text-xs font-bold tracking-[0.16em] uppercase"
                >
                    Your folders
                    {folders.length > 0 ? (
                        <span className="ml-2 font-normal text-secondary-foreground tabular-nums">
                            ({folders.length})
                        </span>
                    ) : null}
                </h2>
                {folders.length > 0 ? (
                    <button
                        type="button"
                        onClick={() => setEditing(!isEditing)}
                        aria-pressed={isEditing}
                        className="min-h-10 cursor-pointer px-2 text-sm font-semibold underline underline-offset-4 transition-opacity hover:opacity-70"
                        data-testid="saved-folders-edit"
                    >
                        {isEditing ? 'Done' : 'Edit'}
                    </button>
                ) : null}
            </div>

            <ul className="grid grid-cols-2 gap-x-3.5 gap-y-5 md:grid-cols-3 md:gap-x-4 lg:grid-cols-4 lg:gap-x-5">
                <li>
                    <button
                        type="button"
                        onClick={() => setCreating(true)}
                        className="group w-full cursor-pointer text-left"
                        data-testid="saved-create-folder"
                    >
                        <span className="grid aspect-[3/2] w-full place-items-center rounded-md border border-dashed border-border bg-muted/50 transition-colors group-hover:bg-muted">
                            <Plus
                                className="size-7"
                                strokeWidth={1.5}
                                aria-hidden
                            />
                        </span>
                        <span className="mt-2 block text-sm font-bold">
                            Create folder
                        </span>
                        <span className="block text-xs text-secondary-foreground">
                            Group pieces for a room or a project
                        </span>
                    </button>
                </li>
                {folders.map((folder) => (
                    <li key={folder.id} className="relative">
                        {isEditing ? (
                            <button
                                type="button"
                                onClick={() => setDeleteTarget(folder)}
                                aria-label={`Delete ${folder.name}`}
                                className="absolute top-2 left-2 z-10 grid size-8 cursor-pointer place-items-center rounded-full border border-border bg-background shadow-md transition-transform hover:scale-105 active:scale-95"
                                data-testid="saved-folder-delete"
                            >
                                <X className="size-4" aria-hidden />
                            </button>
                        ) : null}
                        <Link
                            href={show.url({ folder: folder.id })}
                            // While editing, a folder is for its X, not for opening.
                            onClick={(event) => {
                                if (isEditing) {
                                    event.preventDefault();
                                }
                            }}
                            tabIndex={isEditing ? -1 : undefined}
                            aria-disabled={isEditing || undefined}
                            className="group block"
                        >
                            <FolderCover
                                covers={folder.covers}
                                className="transition-opacity group-hover:opacity-90"
                            />
                            <span className="mt-2 block truncate text-sm font-bold">
                                {folder.name}
                            </span>
                            <span className="block text-xs text-secondary-foreground">
                                {folder.count}{' '}
                                {folder.count === 1 ? 'piece' : 'pieces'}
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>

            <ConfirmDialog
                open={deleteTarget !== null}
                onOpenChange={(open) =>
                    open ? undefined : setDeleteTarget(null)
                }
                title={`Delete ${deleteTarget?.name ?? 'this folder'}?`}
                description="The folder goes. Its pieces stay in your saved collection."
                confirmLabel="Delete folder"
                cancelLabel="Keep folder"
                destructive
                processing={isDeleting}
                onConfirm={deleteFolder}
            />

            <FolderNameDialog
                open={creating}
                onOpenChange={close}
                title="Create folder"
                description="Give it a name, then save pieces to it with the heart."
                submitLabel="Create"
                name={create.data.name}
                onNameChange={(name) => create.setData('name', name)}
                error={create.errors.name}
                processing={create.processing}
                onSubmit={submit}
            />
        </section>
    );
};

export default SavedFolders;
