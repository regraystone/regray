import {
    ActivityTimeline,
    type TimelineEntry,
} from '@/components/inquiry-details/activity-log';
import { changedByLabel } from '@/components/inquiry-details/shared';
import { visitLabel } from '@/components/backlog/back-job-dialogs';
import { backJobActivityLabel } from '@/lib/back-job-statuses';
import type { BackJobHistoryEntry } from '@/types/back-job';

/**
 * A back job's activity log as a timeline, newest first: what changed, who
 * changed it, the visit it was about, and the note written with it.
 */
export const backJobTimeline = (
    history: BackJobHistoryEntry[],
): TimelineEntry[] =>
    [...history].reverse().map((entry, index) => ({
        key: `${entry.track}-${entry.status ?? ''}-${entry.at}-${index}`,
        label: entry.visit
            ? `${backJobActivityLabel(entry)}: ${visitLabel(entry.visit.startsAt, entry.visit.endsAt)}`
            : backJobActivityLabel(entry),
        at: entry.at,
        detail: changedByLabel(entry.by),
        note: entry.note,
    }));

export const BackJobActivity = ({
    history,
    className,
}: {
    history: BackJobHistoryEntry[];
    className?: string;
}) => (
    <ActivityTimeline
        entries={backJobTimeline(history)}
        className={className}
    />
);
