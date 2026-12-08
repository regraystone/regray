import StatusAge from '@/components/status-age';
import { activityLabel, INQUIRY_SUBMITTED_LABEL } from '@/lib/inquiry-statuses';
import {
    changedByLabel,
    CountBadge,
    DatedRow,
    DetailsCard,
    type HistoryEntry,
} from './shared';

/** One line of a timeline, as ActivityTimeline draws it. */
export type TimelineEntry = {
    key: string;
    label: string;
    at: string;
    detail: string | null;
    note: string | null;
};

/** The inquiry's history, newest first, ending on it being submitted. */
export const inquiryTimeline = (
    history: HistoryEntry[],
    createdAt: string,
): TimelineEntry[] => [
    ...[...history].reverse().map((entry) => ({
        key: `${entry.track}-${entry.status}-${entry.at}`,
        label:
            entry.track === 'coordinator' && entry.coordinator
                ? `${activityLabel(entry)}: ${entry.coordinator}`
                : entry.track === 'staff' && entry.reassigned
                  ? `${activityLabel(entry)}: ${entry.reassigned}`
                  : activityLabel(entry),
        at: entry.at,
        detail: changedByLabel(entry.by),
        note: entry.note ?? null,
    })),
    {
        key: 'submitted',
        label: INQUIRY_SUBMITTED_LABEL,
        at: createdAt,
        detail: null,
        note: null,
    },
];

/**
 * A timeline: one row per entry, newest first, a square on a line down the
 * left, the first square filled as where things stand now.
 */
export const ActivityTimeline = ({
    entries,
    className = 'p-4 sm:p-5',
}: {
    entries: TimelineEntry[];
    className?: string;
}) => (
    <ol className={`space-y-5 ${className}`}>
        {entries.map((entry, index) => {
            const isCurrent = index === 0;

            return (
                <li key={entry.key} className="flex gap-4">
                    <span
                        aria-hidden
                        className="relative flex w-3 shrink-0 justify-center"
                    >
                        <span
                            className={`mt-1 size-3 shrink-0 ${
                                isCurrent
                                    ? 'bg-primary'
                                    : 'border border-sidebar-border'
                            }`}
                        />
                        {index < entries.length - 1 ? (
                            <span className="absolute top-4 bottom-[-1.25rem] w-px bg-sidebar-border" />
                        ) : null}
                    </span>
                    <DatedRow
                        label={entry.label}
                        at={entry.at}
                        isCurrent={isCurrent}
                        detail={entry.detail}
                        note={entry.note}
                    />
                </li>
            );
        })}
    </ol>
);

/**
 * The activity log: what has happened to the inquiry, newest first, ending on
 * it being submitted, in the client's own words ("Quote approved", "Partially
 * paid"). Only sales, payment and logistics, and a cancel: the server never
 * sends anything about the lead. Staff also read who made each change and the
 * note written with it, under the status and its time; the client is sent
 * neither, so their log shows the statuses alone.
 *
 * `showsAge` puts how long the latest entry has stood beside the title, for
 * staff on an open inquiry: a client is never shown "No change for 7d".
 */
export const ActivityLogCard = ({
    history,
    createdAt,
    showsAge,
}: {
    history: HistoryEntry[];
    createdAt: string;
    showsAge: boolean;
}) => {
    const entries = inquiryTimeline(history, createdAt);

    return (
        <DetailsCard
            titleId="inquiry-activity-log-title"
            title="Activity Log"
            aside={
                <>
                    {showsAge ? <StatusAge since={entries[0].at} /> : null}
                    <CountBadge count={entries.length} />
                </>
            }
            testId="inquiry-activity-log"
        >
            <ActivityTimeline
                entries={entries}
                className="border-t border-sidebar-border p-4 sm:p-5"
            />
        </DetailsCard>
    );
};
