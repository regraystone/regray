import { router, useHttp, usePage } from '@inertiajs/react';
import { Check, Plus } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import FolderCover from '@/components/saved/folder-cover';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { closeSaveTo, useSaveToPiece } from '@/lib/save-to-folder';
import { index, store } from '@/routes/saved/folders';
import {
    destroy as removePiece,
    store as addPiece,
} from '@/routes/saved/folders/pieces';
import type { SavedFolderTile, SavedPiece } from '@/types/saved';

type FoldersResponse = { folders: SavedFolderTile[] };

const countLabel = (count: number): string =>
    `${count} ${count === 1 ? 'piece' : 'pieces'}`;

/**
 * "Save to", as Pinterest asks it: a heart has just saved a piece, and this
 * offers the client's folders to put it in as well, each a picture tile, with
 * Create for a new one (which takes the piece in). A tap puts the piece in a
 * folder or takes it out (the check says which); closing leaves it saved
 * either way. Drawn once by the workspace layout; any heart opens it
 * (lib/save-to-folder.ts). The Saved page's folders follow when it closes.
 */
const SaveToFolderSheet = () => {
    const piece = useSaveToPiece();
    const page = usePage();
    const [folders, setFolders] = useState<SavedFolderTile[] | null>(null);
    const [creating, setCreating] = useState(false);
    const [busyFolder, setBusyFolder] = useState<number | null>(null);
    const list = useHttp<Record<string, never>, FoldersResponse>({});
    const toggle = useHttp<SavedPiece, FoldersResponse>({
        kind: 'stone',
        slug: '',
    });
    const create = useHttp<
        { name: string; kind: string; slug: string },
        FoldersResponse & { folder: { id: number; name: string } }
    >({ name: '', kind: '', slug: '' });
    const pieceKey = piece === null ? null : `${piece.kind}:${piece.slug}`;

    useEffect(() => {
        if (piece === null) {
            return;
        }

        setFolders(null);
        setCreating(false);
        create.resetAndClearErrors();

        list.get(index.url({ query: { kind: piece.kind, slug: piece.slug } }))
            .then((response) => setFolders(response.folders))
            .catch(() => setFolders([]));
        // The piece's kind and slug say when to load; the requests' own objects change every render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [pieceKey]);

    const close = () => {
        closeSaveTo();

        // The Saved page and a folder's page show the folders' pieces: bring them up to date.
        if ('folders' in page.props || 'folder' in page.props) {
            router.reload({
                only: ['folders', 'folderStones', 'folderFurniture'],
            });
        }
    };

    const togglePiece = async (folder: SavedFolderTile) => {
        if (piece === null || busyFolder !== null) {
            return;
        }

        setBusyFolder(folder.id);
        // Shown at once; the answer puts the folders as they now are.
        setFolders(
            (current) =>
                current?.map((entry) =>
                    entry.id === folder.id
                        ? {
                              ...entry,
                              hasPiece: !entry.hasPiece,
                              count: entry.count + (entry.hasPiece ? -1 : 1),
                          }
                        : entry,
                ) ?? null,
        );
        toggle.transform(() => ({ kind: piece.kind, slug: piece.slug }));

        try {
            const route = folder.hasPiece ? removePiece : addPiece;
            const response = folder.hasPiece
                ? await toggle.delete(route.url({ folder: folder.id }))
                : await toggle.put(route.url({ folder: folder.id }));

            setFolders(response.folders);

            if (!folder.hasPiece) {
                toast.success(`Saved to ${folder.name}`);
            }
        } catch {
            setFolders(
                (current) =>
                    current?.map((entry) =>
                        entry.id === folder.id ? folder : entry,
                    ) ?? null,
            );
            toast.error('That folder could not be changed. Please try again.');
        } finally {
            setBusyFolder(null);
        }
    };

    const submitCreate = async (event: FormEvent) => {
        event.preventDefault();

        if (piece === null) {
            return;
        }

        create.transform((data) => ({
            ...data,
            kind: piece.kind,
            slug: piece.slug,
        }));

        try {
            const response = await create.post(store.url());

            setFolders(response.folders);
            setCreating(false);
            create.reset();
            toast.success(`Saved to ${response.folder.name}`);
        } catch (error) {
            // A refused name shows under the field; anything else, as a toast.
            if (
                (error as { response?: { status?: number } }).response
                    ?.status !== 422
            ) {
                toast.error('The folder could not be made. Please try again.');
            }
        }
    };

    return (
        <Dialog
            open={piece !== null}
            onOpenChange={(open) => (open ? undefined : close())}
        >
            <DialogContent className="sm:max-w-xl" data-testid="save-to-sheet">
                <div className="text-center">
                    <DialogTitle className="text-lg font-bold">
                        Save to
                    </DialogTitle>
                    <DialogDescription className="mt-1 text-sm text-secondary-foreground">
                        Saved. Put it in a folder too, or just close this.
                    </DialogDescription>
                </div>

                {creating ? (
                    <form
                        onSubmit={submitCreate}
                        className="grid gap-3"
                        data-testid="save-to-create"
                    >
                        <label
                            htmlFor="save-to-folder-name"
                            className="text-sm font-bold"
                        >
                            Folder name
                        </label>
                        <Input
                            id="save-to-folder-name"
                            autoFocus
                            maxLength={50}
                            placeholder="Like Living room or Kitchen ideas"
                            value={create.data.name}
                            onChange={(event) =>
                                create.setData('name', event.target.value)
                            }
                            aria-invalid={create.errors.name ? true : undefined}
                            aria-describedby={
                                create.errors.name
                                    ? 'save-to-folder-name-error'
                                    : undefined
                            }
                        />
                        {create.errors.name ? (
                            <p
                                id="save-to-folder-name-error"
                                className="text-sm text-destructive"
                            >
                                {create.errors.name}
                            </p>
                        ) : null}
                        <div className="flex justify-end gap-2">
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => {
                                    setCreating(false);
                                    create.resetAndClearErrors();
                                }}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    create.processing ||
                                    create.data.name.trim() === ''
                                }
                            >
                                Create
                            </Button>
                        </div>
                    </form>
                ) : (
                    <ul className="grid grid-cols-2 gap-x-3 gap-y-4 sm:grid-cols-3">
                        <li>
                            <button
                                type="button"
                                onClick={() => setCreating(true)}
                                className="group w-full cursor-pointer text-left"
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
                            </button>
                        </li>
                        {folders === null
                            ? [0, 1].map((placeholder) => (
                                  <li
                                      key={placeholder}
                                      aria-hidden
                                      className="animate-pulse"
                                  >
                                      <div className="aspect-[3/2] w-full rounded-md bg-muted" />
                                      <div className="mt-2 h-4 w-2/3 rounded bg-muted" />
                                  </li>
                              ))
                            : folders.map((folder) => (
                                  <li key={folder.id}>
                                      <button
                                          type="button"
                                          onClick={() => togglePiece(folder)}
                                          disabled={busyFolder === folder.id}
                                          aria-pressed={folder.hasPiece}
                                          className="group w-full cursor-pointer text-left disabled:cursor-wait"
                                      >
                                          <span className="relative block">
                                              <FolderCover
                                                  covers={folder.covers}
                                                  className="transition-opacity group-hover:opacity-90"
                                              />
                                              {folder.hasPiece ? (
                                                  <span className="absolute top-2 right-2 grid size-7 place-items-center rounded-full bg-primary text-primary-foreground shadow">
                                                      <Check
                                                          className="size-4"
                                                          aria-hidden
                                                      />
                                                  </span>
                                              ) : null}
                                          </span>
                                          <span className="mt-2 block truncate text-sm font-bold">
                                              {folder.name}
                                          </span>
                                          <span className="block text-xs text-secondary-foreground">
                                              {countLabel(folder.count)}
                                              {folder.hasPiece
                                                  ? ' · Saved here'
                                                  : ''}
                                          </span>
                                      </button>
                                  </li>
                              ))}
                    </ul>
                )}
            </DialogContent>
        </Dialog>
    );
};

export default SaveToFolderSheet;
