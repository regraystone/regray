import { usePage } from '@inertiajs/react';
import { Handshake } from 'lucide-react';
import { useState } from 'react';
import SavedFolders from '@/components/saved/saved-folders';
import SavedHeading from '@/components/saved/saved-heading';
import type { SavedView } from '@/components/saved/saved-heading';
import SavedListTools from '@/components/saved/saved-list-tools';
import SavedProductCard from '@/components/saved/saved-product-card';
import { Button } from '@/components/ui/button';
import { useInquiryEntry } from '@/hooks/use-inquiry-entry';
import { useSavedFurniture, useSavedStones } from '@/hooks/use-saved-stones';
import { withBack } from '@/lib/back-target';
import { show as brandFurnitureShow } from '@/routes/dashboard/brands/furniture';
import { show as brandStoneShow } from '@/routes/dashboard/brands/stones';
import type { FurnitureCardData } from '@/types/home';
import type { SavedFolderTile } from '@/types/saved';
import type { StoneCardData } from '@/types/stone';

type SavedPageProps = {
    savedStones: { data: StoneCardData[] };
    savedFurniture: { data: FurnitureCardData[] };
    folders: SavedFolderTile[];
};

type ProductFilter = 'all' | 'stone' | 'furniture';

const PRODUCT_FILTERS = [
    { value: 'all', label: 'All products' },
    { value: 'stone', label: 'Natural stone' },
    { value: 'furniture', label: 'Furniture' },
];

/** One saved piece, stone or furniture, as the Products list shows it. */
type SavedProduct = {
    key: string;
    kind: 'stone' | 'furniture';
    name: string;
    thumbnail: string | null;
    detail: string;
    href?: string;
    onUnsave?: () => void;
};

/** `?view=boards` opens Saved on the boards (a board's page links back so). */
const viewFromUrl = (url: string): SavedView =>
    new URLSearchParams(url.split('?')[1] ?? '').get('view') === 'boards'
        ? 'boards'
        : 'products';

/**
 * Saved, in Sir Mark's concept: a Products and Boards switch over the page.
 * Products lists every stone and piece of furniture the reader has saved,
 * as cards (picture, name, maker and kind), with Search, a Filter by kind
 * and "Ready to source these pieces?" below them; the bar sticks to the
 * bottom of the screen while the list runs past it, so Request a quote is
 * always in reach. Boards are the reader's folders (Pinterest's boards),
 * each with its own page and quote.
 */
const Saved = ({ savedStones, savedFurniture, folders }: SavedPageProps) => {
    const { toggleSave, canSave } = useSavedStones({
        refresh: ['savedStones'],
    });
    const furnitureSaves = useSavedFurniture({
        refresh: ['savedFurniture'],
    });
    // The entry hook owns the click: a saved draft is offered the choice of
    // continuing it or starting fresh before the stepper is opened.
    // Back on Inquire, a stone's and a piece's page (phones and tablets) returns to Saved.
    const here = usePage().url;
    const { inquire, onInquireClick, draftPrompt } = useInquiryEntry({
        back: here,
    });
    const [view, setView] = useState<SavedView>(() =>
        canSave ? viewFromUrl(here) : 'products',
    );
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState<ProductFilter>('all');

    const products: SavedProduct[] = [
        ...savedStones.data.map((stone): SavedProduct => ({
            key: `stone-${stone.slug}`,
            kind: 'stone',
            name: stone.name,
            thumbnail: stone.thumbnail,
            detail: `${stone.brand.name} • ${stone.type.name}`,
            // Kept as history once its brand is archived, but its page is gone.
            href: stone.brand.archived
                ? undefined
                : withBack(
                      brandStoneShow.url({
                          brand: stone.brand.slug,
                          stone: stone.slug,
                      }),
                      here,
                  ),
            onUnsave: canSave ? () => toggleSave(stone.slug) : undefined,
        })),
        ...savedFurniture.data.map((item): SavedProduct => ({
            key: `furniture-${item.slug}`,
            kind: 'furniture',
            name: item.name,
            thumbnail: item.thumbnail,
            detail: `${item.brand.name} • ${item.furnitureType.name}`,
            href: item.brand.archived
                ? undefined
                : withBack(
                      brandFurnitureShow.url({
                          brand: item.brand.slug,
                          furniture: item.slug,
                      }),
                      here,
                  ),
            onUnsave: furnitureSaves.canSave
                ? () => furnitureSaves.toggleSave(item.slug)
                : undefined,
        })),
    ];
    const savedCount = products.length;
    const needle = search.trim().toLocaleLowerCase();
    const shown = products.filter(
        (product) =>
            (filter === 'all' || product.kind === filter) &&
            `${product.name} ${product.detail}`
                .toLocaleLowerCase()
                .includes(needle),
    );

    return (
        <div className="w-full">
            {canSave ? (
                <SavedHeading view={view} onViewChange={setView} />
            ) : null}

            {view === 'boards' ? (
                <SavedFolders folders={folders} />
            ) : (
                <section
                    id="saved-panel-products"
                    role={canSave ? 'tabpanel' : undefined}
                    aria-labelledby={
                        canSave ? 'saved-tab-products' : 'saved-products'
                    }
                    className="border-t border-border pt-8"
                >
                    <SavedListTools
                        id="saved-products"
                        title="Your saved products"
                        count={savedCount}
                        search={search}
                        onSearch={setSearch}
                        searchLabel="Search your saved products"
                        filterLabel="Show"
                        filterOptions={PRODUCT_FILTERS}
                        filter={filter}
                        onFilter={(value) => setFilter(value as ProductFilter)}
                    />

                    {savedCount === 0 ? (
                        <p className="py-10 text-center text-sm font-semibold text-secondary-foreground">
                            Nothing saved yet — tap the heart on a stone or a
                            piece of furniture to save it here.
                        </p>
                    ) : (
                        <>
                            {shown.length === 0 ? (
                                <p className="py-10 text-center text-sm text-secondary-foreground">
                                    No saved product matches. Try another search
                                    or filter.
                                </p>
                            ) : (
                                <ul className="grid grid-cols-2 gap-3.5 md:grid-cols-3 md:gap-5 xl:grid-cols-4">
                                    {shown.map((product) => (
                                        <li key={product.key}>
                                            <SavedProductCard
                                                name={product.name}
                                                thumbnail={product.thumbnail}
                                                detail={product.detail}
                                                href={product.href}
                                                onUnsave={product.onUnsave}
                                            />
                                        </li>
                                    ))}
                                </ul>
                            )}

                            <div
                                data-testid="saved-quote-bar"
                                className={`z-20 mt-8 flex items-center justify-between gap-4 rounded-md border border-border bg-background/95 p-3 pl-4 shadow-[0_8px_24px_rgb(0_0_0/0.08)] backdrop-blur-md sm:gap-8 sm:p-4 sm:pl-6 lg:gap-12 ${
                                    inquire
                                        ? 'sticky bottom-[max(0.75rem,env(safe-area-inset-bottom,0px))] sm:bottom-5'
                                        : ''
                                }`}
                            >
                                <div className="flex min-w-0 items-center gap-4">
                                    <span className="hidden size-11 shrink-0 place-items-center rounded-md bg-primary text-primary-foreground sm:grid">
                                        <Handshake
                                            className="size-5"
                                            aria-hidden
                                        />
                                    </span>
                                    <div className="min-w-0">
                                        <h3 className="text-[0.9375rem] leading-snug font-bold tracking-[-0.02em] sm:text-xl">
                                            Ready to source these pieces?
                                        </h3>
                                        <p className="mt-0.5 hidden text-sm text-secondary-foreground sm:block">
                                            Inquire about your {savedCount}{' '}
                                            saved{' '}
                                            {savedCount === 1
                                                ? 'piece'
                                                : 'pieces'}{' '}
                                            and our team will get back to you
                                            with a quote.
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
            )}

            {draftPrompt}
        </div>
    );
};

export default Saved;
