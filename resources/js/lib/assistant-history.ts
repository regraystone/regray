/*
 * The AI Assistant's history, grouped by when each conversation last moved.
 * Pure, with no imports, for tests/js.
 */

export type HistoryGroupLabel =
    | 'Pinned'
    | 'Today'
    | 'Yesterday'
    | 'Previous 7 days'
    | 'Older';

type Dated = { updatedAt: string; pinned?: boolean; title: string };

const DAY_MS = 86_400_000;

const startOfDay = (time: number): number => {
    const day = new Date(time);
    day.setHours(0, 0, 0, 0);

    return day.getTime();
};

/** Which group a conversation sits in, `now` being the reader's clock. */
export const historyGroup = (
    conversation: Dated,
    now: number,
): HistoryGroupLabel => {
    if (conversation.pinned) {
        return 'Pinned';
    }

    const today = startOfDay(now);
    const time = new Date(conversation.updatedAt).getTime();

    if (time >= today) {
        return 'Today';
    }

    if (time >= today - DAY_MS) {
        return 'Yesterday';
    }

    if (time >= today - 7 * DAY_MS) {
        return 'Previous 7 days';
    }

    return 'Older';
};

const ORDER: HistoryGroupLabel[] = [
    'Pinned',
    'Today',
    'Yesterday',
    'Previous 7 days',
    'Older',
];

/**
 * The conversations matching `search` (by title), newest first, in their
 * groups, leaving out any group with nothing in it.
 */
export const groupHistory = <T extends Dated>(
    conversations: T[],
    now: number,
    search = '',
): Array<{ label: HistoryGroupLabel; items: T[] }> => {
    const needle = search.trim().toLowerCase();
    const matching = conversations
        .filter((c) => needle === '' || c.title.toLowerCase().includes(needle))
        .sort(
            (a, b) =>
                new Date(b.updatedAt).getTime() -
                new Date(a.updatedAt).getTime(),
        );

    return ORDER.map((label) => ({
        label,
        items: matching.filter((c) => historyGroup(c, now) === label),
    })).filter((group) => group.items.length > 0);
};

/** A new conversation's title: its first message, cut to a line. */
export const titleFrom = (message: string, max = 60): string => {
    const line = message.trim().replace(/\s+/g, ' ');

    return line.length <= max ? line : `${line.slice(0, max - 1).trimEnd()}…`;
};
