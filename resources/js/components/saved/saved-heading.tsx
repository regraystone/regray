import { Link } from '@inertiajs/react';
import { Box, LayoutGrid } from 'lucide-react';
import type { KeyboardEvent } from 'react';
import { index as homeIndex } from '@/routes/home';

export type SavedView = 'products' | 'boards';

const VIEWS = [
    {
        view: 'products',
        label: 'Products',
        icon: Box,
        title: 'Products',
        text: 'Save your favourite stones and furniture in one place.',
    },
    {
        view: 'boards',
        label: 'Boards',
        icon: LayoutGrid,
        title: 'Boards',
        text: 'Organise your ideas, materials and products into boards.',
    },
] as const;

/**
 * The Saved page's opening, in Sir Mark's concept: a Products and Boards
 * switch, then the chosen view's icon, name, a line on what it holds
 * and Explore collections (the Home catalogue). The switch is a pair of
 * tabs: arrow keys move between them, and each controls its panel below.
 */
export default function SavedHeading({
    view,
    onViewChange,
}: {
    view: SavedView;
    onViewChange: (view: SavedView) => void;
}) {
    const current = VIEWS.find((item) => item.view === view) ?? VIEWS[0];
    const Icon = current.icon;

    const onKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
        if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') {
            return;
        }

        event.preventDefault();
        const next = view === 'products' ? 'boards' : 'products';
        onViewChange(next);
        document.getElementById(`saved-tab-${next}`)?.focus();
    };

    return (
        <section className="pt-4 sm:pt-6">
            <div
                role="tablist"
                aria-label="Saved"
                onKeyDown={onKeyDown}
                className="mx-auto grid w-full max-w-md grid-cols-2 rounded-full border border-border bg-background p-1"
            >
                {VIEWS.map((item) => {
                    const selected = item.view === view;
                    const TabIcon = item.icon;

                    return (
                        <button
                            key={item.view}
                            id={`saved-tab-${item.view}`}
                            type="button"
                            role="tab"
                            aria-selected={selected}
                            aria-controls={`saved-panel-${item.view}`}
                            tabIndex={selected ? 0 : -1}
                            onClick={() => onViewChange(item.view)}
                            className={`inline-flex min-h-11 cursor-pointer items-center justify-center gap-2.5 rounded-full px-4 text-[0.9375rem] font-medium transition-colors ${
                                selected
                                    ? 'bg-foreground text-background'
                                    : 'text-foreground hover:bg-muted'
                            }`}
                            data-testid={`saved-tab-${item.view}`}
                        >
                            <TabIcon
                                className="size-5"
                                strokeWidth={1.5}
                                aria-hidden
                            />
                            {item.label}
                        </button>
                    );
                })}
            </div>

            <div className="mt-6 flex flex-col items-center gap-3 border-t border-border pt-8 pb-10 text-center sm:pb-12">
                <Icon
                    aria-hidden
                    strokeWidth={1.25}
                    className="size-11 text-foreground"
                />
                <h1 className="text-[clamp(1.875rem,3.2vw,2.625rem)] leading-tight font-medium tracking-[-0.01em]">
                    {current.title}
                </h1>
                <p className="max-w-xl text-[0.9375rem] leading-relaxed text-secondary-foreground sm:text-base">
                    {current.text}
                </p>
                <Link
                    href={homeIndex.url()}
                    className="mt-2 border-b border-foreground px-3 pb-3 text-[0.8125rem] tracking-[0.16em] uppercase transition-opacity hover:opacity-70"
                >
                    Explore collections
                </Link>
            </div>
        </section>
    );
}
