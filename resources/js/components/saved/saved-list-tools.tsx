import { Search, SlidersHorizontal, X } from 'lucide-react';
import type { ReactNode } from 'react';
import { useRef, useState } from 'react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

export type SavedFilterOption = { value: string; label: string };

const toolClass =
    'inline-flex min-h-10 cursor-pointer items-center gap-2 px-2 text-xs font-semibold tracking-[0.16em] uppercase transition-opacity hover:opacity-70';

/**
 * The head of a Saved list, as Sir Mark's concept draws it: its name in
 * capitals on the left ("Your saved products", "Your boards") and Search and
 * Filter on the right. Search opens a box under the row that narrows the
 * list by name as the reader types; Filter is a short menu of one choice.
 * `extra` sits after them (the boards' Edit).
 */
export default function SavedListTools({
    id,
    title,
    count,
    search,
    onSearch,
    searchLabel,
    filterLabel,
    filterOptions,
    filter,
    onFilter,
    extra,
}: {
    id: string;
    title: string;
    count: number;
    search: string;
    onSearch: (value: string) => void;
    searchLabel: string;
    filterLabel: string;
    filterOptions: SavedFilterOption[];
    filter: string;
    onFilter: (value: string) => void;
    extra?: ReactNode;
}) {
    const [searching, setSearching] = useState(search !== '');
    const input = useRef<HTMLInputElement>(null);
    const isFiltered = filter !== filterOptions[0]?.value;

    const openSearch = () => {
        setSearching(true);
        requestAnimationFrame(() => input.current?.focus());
    };

    const closeSearch = () => {
        onSearch('');
        setSearching(false);
    };

    return (
        <div className="mb-6">
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                <h2
                    id={id}
                    className="font-sans text-sm font-semibold tracking-[0.18em] uppercase"
                >
                    {title}
                    {count > 0 ? (
                        <span className="ml-2 font-normal text-secondary-foreground tabular-nums">
                            ({count})
                        </span>
                    ) : null}
                </h2>
                <div className="-mr-2 flex items-center divide-x divide-border">
                    <button
                        type="button"
                        onClick={searching ? closeSearch : openSearch}
                        aria-expanded={searching}
                        className={toolClass}
                        data-testid={`${id}-search`}
                    >
                        <Search className="size-4" aria-hidden />
                        Search
                    </button>
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <button
                                type="button"
                                className={toolClass}
                                data-testid={`${id}-filter`}
                            >
                                <SlidersHorizontal
                                    className="size-4"
                                    aria-hidden
                                />
                                Filter
                                {isFiltered ? (
                                    <span
                                        className="size-1.5 rounded-full bg-foreground"
                                        aria-label="(on)"
                                    />
                                ) : null}
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="min-w-48">
                            <DropdownMenuLabel>{filterLabel}</DropdownMenuLabel>
                            <DropdownMenuRadioGroup
                                value={filter}
                                onValueChange={onFilter}
                            >
                                {filterOptions.map((option) => (
                                    <DropdownMenuRadioItem
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </DropdownMenuRadioItem>
                                ))}
                            </DropdownMenuRadioGroup>
                        </DropdownMenuContent>
                    </DropdownMenu>
                    {extra}
                </div>
            </div>
            {searching ? (
                <div className="relative mt-3">
                    <Search
                        className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-secondary-foreground"
                        aria-hidden
                    />
                    <input
                        ref={input}
                        type="search"
                        value={search}
                        onChange={(event) => onSearch(event.target.value)}
                        onKeyDown={(event) => {
                            if (event.key === 'Escape') {
                                closeSearch();
                            }
                        }}
                        aria-label={searchLabel}
                        placeholder={searchLabel}
                        className="h-11 w-full rounded-full border border-border bg-background pr-11 pl-10 text-[0.9375rem] outline-none focus-visible:ring-2 focus-visible:ring-ring [&::-webkit-search-cancel-button]:hidden"
                    />
                    <button
                        type="button"
                        onClick={closeSearch}
                        aria-label="Close search"
                        className="absolute top-1/2 right-1.5 grid size-8 -translate-y-1/2 cursor-pointer place-items-center rounded-full transition-colors hover:bg-muted"
                    >
                        <X className="size-4" aria-hidden />
                    </button>
                </div>
            ) : null}
        </div>
    );
}
