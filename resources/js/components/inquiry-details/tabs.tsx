import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState, type ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { CountBadge } from './shared';

export type DetailsTab<T extends string> = {
    value: T;
    label: string;
    /** A count beside the label, such as the back jobs. */
    count?: number;
};

/**
 * The `?tab=` of the page's URL (Inertia's, so the server and the browser
 * read the same), when it is one of `tabs`.
 */
const tabFromUrl = <T extends string>(
    url: string,
    tabs: readonly DetailsTab<T>[],
): T | null => {
    const value = new URL(url, 'http://localhost').searchParams.get('tab');

    return tabs.find((tab) => tab.value === value)?.value ?? null;
};

/**
 * Which tab is open, kept in the URL (`?tab=`) so a reload, a shared link or
 * a notification opens the same one. Changing it replaces the history entry
 * rather than adding one, and leaves the rest of the query (`?back=`) alone.
 * The first tab is the default and leaves no `tab` in the URL.
 */
export const useDetailsTab = <T extends string>(
    tabs: readonly DetailsTab<T>[],
): [T, (tab: T) => void] => {
    const { url } = usePage();
    const fallback = tabs[0].value;
    const [active, setActive] = useState<T>(
        () => tabFromUrl(url, tabs) ?? fallback,
    );

    // A tab that is no longer offered (a client opening a staff link) falls back.
    useEffect(() => {
        if (!tabs.some((tab) => tab.value === active)) {
            setActive(fallback);
        }
    }, [tabs, active, fallback]);

    const choose = useCallback(
        (tab: T) => {
            setActive(tab);

            const url = new URL(window.location.href);

            if (tab === fallback) {
                url.searchParams.delete('tab');
            } else {
                url.searchParams.set('tab', tab);
            }

            window.history.replaceState(window.history.state, '', url);
        },
        [fallback],
    );

    return [active, choose];
};

const tabId = (value: string) => `inquiry-tab-${value}`;
const panelId = (value: string) => `inquiry-panel-${value}`;

/**
 * The tab bar of the inquiry details page: a row of tabs under the header,
 * the open one underlined. Scrolls sideways on a phone rather than wrapping.
 * Arrow keys move between tabs, as a tablist's should.
 */
export const DetailsTabList = <T extends string>({
    tabs,
    active,
    onChange,
}: {
    tabs: readonly DetailsTab<T>[];
    active: T;
    onChange: (tab: T) => void;
}) => {
    const move = (offset: number) => {
        const index = tabs.findIndex((tab) => tab.value === active);
        const next = tabs[(index + offset + tabs.length) % tabs.length];

        onChange(next.value);
        document.getElementById(tabId(next.value))?.focus();
    };

    return (
        <div
            role="tablist"
            aria-label="Inquiry sections"
            className="mb-6 flex gap-1 overflow-x-auto border-b border-sidebar-border"
            data-testid="inquiry-tabs"
            onKeyDown={(event) => {
                if (event.key === 'ArrowRight') {
                    event.preventDefault();
                    move(1);
                } else if (event.key === 'ArrowLeft') {
                    event.preventDefault();
                    move(-1);
                }
            }}
        >
            {tabs.map((tab) => {
                const isActive = tab.value === active;

                return (
                    <button
                        key={tab.value}
                        id={tabId(tab.value)}
                        type="button"
                        role="tab"
                        aria-selected={isActive}
                        aria-controls={panelId(tab.value)}
                        tabIndex={isActive ? 0 : -1}
                        onClick={() => onChange(tab.value)}
                        className={cn(
                            '-mb-px flex shrink-0 cursor-pointer items-center gap-2 border-b-2 px-3 pt-1 pb-2.5 text-[0.9375rem] whitespace-nowrap transition-colors',
                            isActive
                                ? 'border-foreground font-semibold text-foreground'
                                : 'border-transparent text-secondary-foreground hover:text-foreground',
                        )}
                    >
                        {tab.label}
                        {tab.count === undefined ? null : (
                            <CountBadge count={tab.count} />
                        )}
                    </button>
                );
            })}
        </div>
    );
};

/** The open tab's content, labelled by its tab. */
export const DetailsTabPanel = ({
    value,
    children,
}: {
    value: string;
    children: ReactNode;
}) => (
    <div
        id={panelId(value)}
        role="tabpanel"
        aria-labelledby={tabId(value)}
        data-testid={panelId(value)}
    >
        {children}
    </div>
);
