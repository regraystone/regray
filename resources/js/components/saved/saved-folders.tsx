import { Link, router, useHttp } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import ConfirmDialog from '@/components/confirm-dialog';
import FolderCover from '@/components/saved/folder-cover';
import FolderNameDialog from '@/components/saved/folder-name-dialog';
import SavedListTools from '@/components/saved/saved-list-tools';
import { destroy, show, store } from '@/routes/saved/folders';
import type { SavedFolderTile } from '@/types/saved';

type BoardSort = 'newest' | 'name' | 'most';

const BOARD_SORT_OPTIONS = [
    { value: 'newest', label: 'Newest first' },
    { value: 'name', label: 'Name, A to Z' },
    { value: 'most', label: 'Most pieces' },
];

const BOARD_SORTS: Record<
    BoardSort,
    (left: SavedFolderTile, right: SavedFolderTile) => number
> = {
    // The server sends them newest first.
    newest: () => 0,
    name: (left, right) => left.name.localeCompare(right.name),
    most: (left, right) => right.count - left.count,
};

/**
 * The Saved page's Boards, in Sir Mark's concept (Pinterest's boards; a
 * board is a saved folder underneath): Your boards with Search (by name),
 * Filter (the order) and Edit, then each board as a card of its cover, name
 * and count, opening its own page, and Create new board last. A board made
 * here starts empty; a heart's "Save to" puts pieces in. Edit, as Airbnb's
 * wishlists have it, puts an X on each board to delete it, once asked (its
 * pieces stay saved); Done puts the boards back to opening.
 */
const SavedFolders = ({ folders }: { folders: SavedFolderTile[] }) => {
    const [creating, setCreating] = useState(false);
    const [editing, setEditing] = useState(false);
    const [search, setSearch] = useState('');
    const [sort, setSort] = useState<BoardSort>('newest');
    const [deleteTarget, setDeleteTarget] = useState<SavedFolderTile | null>(
        null,
    );
    const [isDeleting, setIsDeleting] = useState(false);
    // Nothing left to edit once the last board goes.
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
                toast.success(`Board ${name} deleted`);
            },
            onError: () =>
                toast.error(
                    'The board could not be deleted. Please try again.',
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
            toast.success(`Board ${response.folder.name} made`);
            router.reload({ only: ['folders'] });
        } catch (error) {
            if (
                (error as { response?: { status?: number } }).response
                    ?.status !== 422
            ) {
                toast.error('The board could not be made. Please try again.');
            }
        }
    };

    const needle = search.trim().toLocaleLowerCase();
    const shown = folders
        .filter((folder) => folder.name.toLocaleLowerCase().includes(needle))
        .sort(BOARD_SORTS[sort]);

    return (
        <section
            id="saved-panel-boards"
            role="tabpanel"
            aria-labelledby="saved-tab-boards"
            className="border-t border-border pt-8"
        >
            <SavedListTools
                id="saved-boards"
                title="Your boards"
                count={folders.length}
                search={search}
                onSearch={setSearch}
                searchLabel="Search your boards"
                filterLabel="Sort boards"
                filterOptions={BOARD_SORT_OPTIONS}
                filter={sort}
                onFilter={(value) => setSort(value as BoardSort)}
                extra={
                    folders.length > 0 ? (
                        <button
                            type="button"
                            onClick={() => setEditing(!isEditing)}
                            aria-pressed={isEditing}
                            className="inline-flex min-h-10 cursor-pointer items-center px-2 text-xs font-semibold tracking-[0.16em] uppercase underline-offset-4 transition-opacity hover:opacity-70 aria-pressed:underline"
                            data-testid="saved-folders-edit"
                        >
                            {isEditing ? 'Done' : 'Edit'}
                        </button>
                    ) : null
                }
            />

            {needle !== '' && shown.length === 0 ? (
                <p className="pb-6 text-sm text-secondary-foreground">
                    No board is called &ldquo;{search.trim()}&rdquo;.
                </p>
            ) : null}

            <ul className="grid grid-cols-2 gap-3.5 md:grid-cols-3 md:gap-5">
                {shown.map((folder) => (
                    <li key={folder.id} className="relative">
                        {isEditing ? (
                            <button
                                type="button"
                                onClick={() => setDeleteTarget(folder)}
                                aria-label={`Delete ${folder.name}`}
                                className="absolute top-2.5 left-2.5 z-10 grid size-8 cursor-pointer place-items-center rounded-full border border-border bg-background shadow-md transition-transform hover:scale-105 active:scale-95"
                                data-testid="saved-folder-delete"
                            >
                                <X className="size-4" aria-hidden />
                            </button>
                        ) : null}
                        <Link
                            href={show.url({ folder: folder.id })}
                            // While editing, a board is for its X, not for opening.
                            onClick={(event) => {
                                if (isEditing) {
                                    event.preventDefault();
                                }
                            }}
                            tabIndex={isEditing ? -1 : undefined}
                            aria-disabled={isEditing || undefined}
                            className="group block h-full overflow-hidden rounded-xl border border-border bg-background transition-shadow hover:shadow-[0_8px_24px_rgb(0_0_0/0.08)]"
                        >
                            <FolderCover
                                covers={folder.covers}
                                className="rounded-none transition-opacity group-hover:opacity-90"
                            />
                            <span className="block px-3.5 pt-3 pb-3.5 sm:px-4">
                                <span className="block truncate text-[0.9375rem] font-semibold sm:text-base">
                                    {folder.name}
                                </span>
                                <span className="mt-0.5 block text-[0.8125rem] text-secondary-foreground sm:text-sm">
                                    {folder.count}{' '}
                                    {folder.count === 1 ? 'piece' : 'pieces'}
                                </span>
                            </span>
                        </Link>
                    </li>
                ))}
                {needle === '' ? (
                    <li>
                        <button
                            type="button"
                            onClick={() => setCreating(true)}
                            className="flex h-full min-h-40 w-full cursor-pointer flex-col items-center justify-center gap-2 rounded-xl bg-muted/70 p-4 text-center transition-colors hover:bg-muted"
                            data-testid="saved-create-folder"
                        >
                            <Plus
                                className="size-8"
                                strokeWidth={1.25}
                                aria-hidden
                            />
                            <span className="text-[0.9375rem] font-semibold sm:text-base">
                                Create new board
                            </span>
                            {folders.length === 0 ? (
                                <span className="text-[0.8125rem] text-secondary-foreground">
                                    Group pieces for a room or a project
                                </span>
                            ) : null}
                        </button>
                    </li>
                ) : null}
            </ul>

            <ConfirmDialog
                open={deleteTarget !== null}
                onOpenChange={(open) =>
                    open ? undefined : setDeleteTarget(null)
                }
                title={`Delete ${deleteTarget?.name ?? 'this board'}?`}
                description="The board goes. Its pieces stay in your saved products."
                confirmLabel="Delete board"
                cancelLabel="Keep board"
                destructive
                processing={isDeleting}
                onConfirm={deleteFolder}
            />

            <FolderNameDialog
                open={creating}
                onOpenChange={close}
                title="Create new board"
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
