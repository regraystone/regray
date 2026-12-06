import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { QuoteInquiryDetails } from '@/types/quote';

/*
 * The pieces every card of the inquiry details page shares: how a moment is
 * written, the count beside a card's title, the card itself, and the rows
 * inside it.
 */

export type HistoryEntry = QuoteInquiryDetails['history'][number];
export type SharedDocument = QuoteInquiryDetails['documents'][number];
export type PaymentRecord = QuoteInquiryDetails['payments'][number];
export type AssignedStaffMember = QuoteInquiryDetails['assignedStaff'][number];

/**
 * When the inquiry was sent, or a status moved, read the way a reader would
 * say it aloud.
 *
 * `Intl` rather than `toISOString()`, which reports UTC: a reader east of
 * Greenwich would be shown a day and an hour the record never had. `undefined`
 * as the locale is the reader's own, for the same reason.
 */
export const dateTimeFormatter = new Intl.DateTimeFormat(undefined, {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
});

/** "by Ana Cruz · Accounting", for staff; null when nobody is named. */
export const changedByLabel = (by: HistoryEntry['by']): string | null =>
    by ? `by ${by.name}${by.roleLabel ? ` · ${by.roleLabel}` : ''}` : null;

/** The small square count a card reports on itself. */
export const CountBadge = ({ count }: { count: number }) => (
    <Badge
        variant="secondary"
        className="shrink-0 rounded-md px-2 py-0.5 text-[0.65rem] font-bold"
    >
        {count}
    </Badge>
);

/**
 * One card of the page: a bordered section with its title (and anything
 * beside it, such as a count) above a rule. `titleId` labels the section for
 * a screen reader.
 */
export const DetailsCard = ({
    titleId,
    title,
    aside,
    testId,
    className,
    children,
}: {
    titleId: string;
    title: ReactNode;
    /** Beside the title, on the right: a count, a status age. */
    aside?: ReactNode;
    testId?: string;
    className?: string;
    children: ReactNode;
}) => (
    <section
        aria-labelledby={titleId}
        className={cn(
            'overflow-hidden rounded-md border border-sidebar-border bg-background',
            className,
        )}
        data-testid={testId}
    >
        <h2 className="flex items-center gap-3 px-4 py-3 sm:px-5">
            <span
                id={titleId}
                className="block min-w-0 flex-1 truncate text-sm font-bold tracking-[0.08em] uppercase"
            >
                {title}
            </span>
            {aside}
        </h2>
        {children}
    </section>
);

/** One answer, or the fact that there was none. */
export const NotProvided = () => (
    <span className="font-normal text-secondary-foreground">Not provided</span>
);

/**
 * A labelled value, in the shape the order summary uses: the question on the
 * left in muted text, the answer on the right. Read as a description list so a
 * screen reader pairs the two, which the visual alignment alone would not.
 */
export const SummaryRow = ({
    label,
    value,
    image = null,
}: {
    label: string;
    value?: string;
    /** A picture choice's picture (a table shape or base), shown before its name. */
    image?: string | null;
}) => (
    <div
        className={`flex justify-between gap-4 border-b border-dashed border-sidebar-border py-3 last:border-b-0 sm:gap-8 ${image ? 'items-center' : 'items-baseline'}`}
    >
        <dt className="text-sm text-secondary-foreground">{label}</dt>
        <dd className="flex min-w-0 items-center justify-end gap-3 text-right text-sm font-bold break-words">
            {image ? (
                <img
                    src={image}
                    alt=""
                    loading="lazy"
                    className="size-12 shrink-0 bg-muted object-cover"
                />
            ) : null}
            {value === undefined || value === '' ? <NotProvided /> : value}
        </dd>
    </div>
);

/**
 * One line of the aside: what happened on the left, when on the right. The
 * date never wraps under the words; a long label wraps on its own side.
 */
export const DatedRow = ({
    label,
    at,
    isCurrent = false,
    detail,
    note,
}: {
    label: string;
    at: string;
    isCurrent?: boolean;
    /** A second line under the label, such as who made the change. */
    detail?: string | null;
    /** What was written with the change, under everything else. */
    note?: string | null;
}) => (
    <div className="min-w-0 flex-1">
        <div className="flex min-w-0 items-baseline justify-between gap-4">
            <p
                className={`min-w-0 text-sm font-bold break-words ${
                    isCurrent ? 'text-foreground' : 'text-secondary-foreground'
                }`}
            >
                {label}
            </p>
            <time
                dateTime={at}
                className="shrink-0 text-right text-xs whitespace-nowrap text-secondary-foreground"
            >
                {dateTimeFormatter.format(new Date(at))}
            </time>
        </div>
        {detail ? (
            <p
                className="mt-0.5 text-xs break-words text-secondary-foreground"
                data-testid="inquiry-activity-by"
            >
                {detail}
            </p>
        ) : null}
        {note ? (
            <p
                className="mt-1.5 border-l-2 border-sidebar-border pl-2 text-sm break-words whitespace-pre-line text-foreground"
                data-testid="inquiry-activity-note"
            >
                {note}
            </p>
        ) : null}
    </div>
);

/**
 * The heading of one part of a card.
 *
 * A heading level below the card's own, so a screen reader reading the page
 * hears where it is: the card is the project, and these are the three answers
 * that made it up. The count beside it is set back to the normal weight so it
 * reads as a tally of the heading rather than as part of the word.
 */
export const SectionLabel = ({
    children,
    count,
}: {
    children: string;
    count?: number;
}) => (
    <h3 className="text-xs font-bold tracking-[0.2em] text-secondary-foreground uppercase">
        {children}
        {count === undefined ? null : (
            <span className="ml-2 font-normal tracking-normal">{count}</span>
        )}
    </h3>
);
