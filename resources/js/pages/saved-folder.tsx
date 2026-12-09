import { router, useForm, useHttp, usePage } from '@inertiajs/react';
import { Handshake, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import ConfirmDialog from '@/components/confirm-dialog';
import ProductCard from '@/components/product-card';
import FolderNameDialog from '@/components/saved/folder-name-dialog';
import { Button } from '@/components/ui/button';
import { useInquiryEntry } from '@/hooks/use-inquiry-entry';
import { useSavedFurniture, useSavedStones } from '@/hooks/use-saved-stones';
import { withBack } from '@/lib/back-target';
import { show as brandFurnitureShow } from '@/routes/dashboard/brands/furniture';
import { show as brandStoneShow } from '@/routes/dashboard/brands/stones';
import { destroy, update } from '@/routes/saved/folders';
import { destroy as removePiece } from '@/routes/saved/folders/pieces';
import type { FurnitureCardData } from '@/types/home';
import type { SavedPieceKind } from '@/types/saved';
import type { StoneCardData } from '@/types/stone';

type SavedFolderPageProps = {
    folder: { id: number; name: string };
    folderStones: { data: StoneCardData[] };
    folderFurniture: { data: FurnitureCardData[] };
};

const RELOAD = ['folder', 'folderStones', 'folderFurniture'];

/**
 * One of the client's saved folders, as a Pinterest board opens: its name,
 * its pieces (the heart still unsaves one everywhere; Remove from folder only
 * takes it out of here), Rename and Delete (its pieces stay saved), and
 * Request a quote for this folder, which opens Inquire with its pieces filled
 * in (`?folder=`): each piece of furniture a product of its own, and its
 * stones picked in one more.
 */
const SavedFolder = ({
    folder,
    folderStones,
    folderFurniture,
}: SavedFolderPageProps) => {
    const here = usePage().url;
    const stones = folderStones.data;
    const furniture = folderFurniture.data;
    const count = stones.length + furniture.length;
    const stoneSaves = useSavedStones({ refresh: RELOAD });
    const furnitureSaves = useSavedFurniture({ refresh: RELOAD });
    const { inquire, onInquireClick, draftPrompt } = useInquiryEntry({
        back: here,
        query: { folder: String(folder.id) },
    });
    const [renaming, setRenaming] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);
    const rename = useForm({ name: folder.name });
    const remove = useHttp<{ kind: SavedPieceKind; slug: string }>({
        kind: 'stone',
        slug: '',
    });

    const takeOut = async (
        kind: SavedPieceKind,
        slug: string,
        name: string,
    ) => {
        remove.transform(() => ({ kind, slug }));

        try {
            await remove.delete(removePiece.url({ folder: folder.id }));
            toast.success(`${name} taken out of ${folder.name}`);
            router.reload({ only: RELOAD });
        } catch {
            toast.error('That piece could not be taken out. Please try again.');
        }
    };

    const removeButton = (kind: SavedPieceKind, slug: string, name: string) => (
        <button
            type="button"
            onClick={() => takeOut(kind, slug, name)}
            disabled={remove.processing}
            className="mt-1 cursor-pointer text-xs font-semibold text-secondary-foreground underline-offset-4 hover:underline disabled:cursor-wait"
        >
            Remove from folder
        </button>
    );

    return (
        <div className="w-full">
            <header className="flex flex-col items-center gap-3 pt-6 pb-10 text-center sm:pt-10">
                <h1 className="text-[clamp(1.875rem,3.2vw,2.625rem)] leading-tight font-normal tracking-[-0.01em] break-words">
                    {folder.name}
                </h1>
                <p className="text-sm text-secondary-foreground tabular-nums">
                    {count} {count === 1 ? 'piece' : 'pieces'}
                </p>
                <div className="flex gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => {
                            rename.setData('name', folder.name);
                            rename.clearErrors();
                            setRenaming(true);
                        }}
                    >
                        <Pencil aria-hidden />
                        Rename
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setDeleting(true)}
                    >
                        <Trash2 aria-hidden />
                        Delete
                    </Button>
                </div>
            </header>

            <section className="border-t border-border pt-8">
                {count === 0 ? (
                    <p className="py-10 text-center text-sm font-semibold text-secondary-foreground">
                        Nothing in this folder yet. Tap the heart on a stone or
                        a piece of furniture, then pick {folder.name}.
                    </p>
                ) : (
                    <>
                        <ul className="grid grid-cols-2 gap-3.5 md:grid-cols-3 md:gap-4 lg:grid-cols-3 lg:gap-5">
                            {stones.map((stone) => (
                                <li key={`stone-${stone.slug}`}>
                                    <ProductCard
                                        product={{
                                            id: stone.slug,
                                            slug: stone.slug,
                                            name: stone.name,
                                            thumbnail: stone.thumbnail,
                                            category: stone.type,
                                        }}
                                        href={
                                            stone.brand.archived
                                                ? undefined
                                                : withBack(
                                                      brandStoneShow.url({
                                                          brand: stone.brand
                                                              .slug,
                                                          stone: stone.slug,
                                                      }),
                                                      here,
                                                  )
                                        }
                                        saved
                                        onToggleSave={
                                            stoneSaves.canSave
                                                ? () =>
                                                      stoneSaves.toggleSave(
                                                          stone.slug,
                                                      )
                                                : undefined
                                        }
                                    />
                                    {removeButton(
                                        'stone',
                                        stone.slug,
                                        stone.name,
                                    )}
                                </li>
                            ))}
                            {furniture.map((item) => (
                                <li key={`furniture-${item.slug}`}>
                                    <ProductCard
                                        product={{
                                            ...item,
                                            category: item.furnitureType,
                                        }}
                                        href={
                                            item.brand.archived
                                                ? undefined
                                                : withBack(
                                                      brandFurnitureShow.url({
                                                          brand: item.brand
                                                              .slug,
                                                          furniture: item.slug,
                                                      }),
                                                      here,
                                                  )
                                        }
                                        saved
                                        onToggleSave={
                                            furnitureSaves.canSave
                                                ? () =>
                                                      furnitureSaves.toggleSave(
                                                          item.slug,
                                                      )
                                                : undefined
                                        }
                                    />
                                    {removeButton(
                                        'furniture',
                                        item.slug,
                                        item.name,
                                    )}
                                </li>
                            ))}
                        </ul>

                        <div
                            data-testid="folder-quote-bar"
                            className={`z-20 mt-8 flex items-center justify-between gap-4 rounded-md border border-border bg-background/95 p-3 pl-4 shadow-[0_8px_24px_rgb(0_0_0/0.08)] backdrop-blur-md sm:gap-8 sm:p-4 sm:pl-6 lg:gap-12 ${
                                inquire
                                    ? 'sticky bottom-[max(0.75rem,env(safe-area-inset-bottom,0px))] sm:bottom-5'
                                    : ''
                            }`}
                        >
                            <div className="flex min-w-0 items-center gap-4">
                                <span className="hidden size-11 shrink-0 place-items-center rounded-md bg-primary text-primary-foreground sm:grid">
                                    <Handshake className="size-5" aria-hidden />
                                </span>
                                <div className="min-w-0">
                                    <h2 className="text-[0.9375rem] leading-snug font-bold tracking-[-0.02em] sm:text-xl">
                                        Get a quote for {folder.name}
                                    </h2>
                                    <p className="mt-0.5 hidden text-sm text-secondary-foreground sm:block">
                                        Its {count}{' '}
                                        {count === 1
                                            ? 'piece is'
                                            : 'pieces are'}{' '}
                                        filled in for you. Add the sizes and
                                        where it goes, and our team will get
                                        back to you with a quote.
                                    </p>
                                </div>
                            </div>
                            {inquire ? (
                                <Button
                                    type="button"
                                    className="h-10 shrink-0 px-4 sm:h-11 sm:px-6"
                                    onClick={onInquireClick}
                                >
                                    Request a quote
                                </Button>
                            ) : null}
                        </div>
                    </>
                )}
            </section>

            <FolderNameDialog
                open={renaming}
                onOpenChange={setRenaming}
                title="Rename folder"
                description="The pieces in it stay as they are."
                submitLabel="Save"
                name={rename.data.name}
                onNameChange={(name) => rename.setData('name', name)}
                error={rename.errors.name}
                processing={rename.processing}
                onSubmit={() =>
                    rename.patch(update.url({ folder: folder.id }), {
                        preserveScroll: true,
                        onSuccess: () => setRenaming(false),
                    })
                }
            />

            <ConfirmDialog
                open={deleting}
                onOpenChange={setDeleting}
                title={`Delete ${folder.name}?`}
                description="The folder goes. Its pieces stay in your saved collection."
                confirmLabel="Delete folder"
                cancelLabel="Keep folder"
                destructive
                processing={isDeleting}
                onConfirm={() =>
                    router.delete(destroy.url({ folder: folder.id }), {
                        onStart: () => setIsDeleting(true),
                        onFinish: () => setIsDeleting(false),
                    })
                }
            />

            {draftPrompt}
        </div>
    );
};

export default SavedFolder;
