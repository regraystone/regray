/*
 * The Inbox header's "Active 3 min ago" for a person and "3 active now" for a
 * group, the way Messenger writes them. Pure, with no imports, for tests/js.
 */

const MINUTE = 60_000;
const HOUR = 60 * MINUTE;

/**
 * Within this of their last request they count as active now. The server
 * stamps `last_seen_at` at most once a minute (TouchLastSeen), so this is two
 * of those.
 */
export const ONLINE_WITHIN_MS = 2 * MINUTE;

export const ACTIVE_NOW = 'Active now';

/** The calendar day of a moment, in the reader's time zone (or the one given). */
const dayOf = (at: number, timeZone?: string): string =>
    new Date(at).toLocaleDateString('en-CA', { timeZone });

const timeOf = (at: number, timeZone?: string): string =>
    new Date(at).toLocaleTimeString('en-US', {
        hour: 'numeric',
        minute: '2-digit',
        timeZone,
    });

/**
 * "Active now", "Active 10 min ago", "Active today at 3:45 PM", "Active
 * yesterday at 9:05 AM", then "Active Nov 28" (with the year once it is
 * another year's). Null when they have not been seen since it was recorded.
 */
export const lastSeenLabel = (
    iso: string | null,
    now: number = Date.now(),
    timeZone?: string,
): string | null => {
    if (iso === null) {
        return null;
    }

    const at = new Date(iso).getTime();
    const elapsed = Math.max(0, now - at);

    if (elapsed < ONLINE_WITHIN_MS) {
        return ACTIVE_NOW;
    }

    if (elapsed < HOUR) {
        return `Active ${Math.floor(elapsed / MINUTE)} min ago`;
    }

    if (dayOf(at, timeZone) === dayOf(now, timeZone)) {
        return `Active today at ${timeOf(at, timeZone)}`;
    }

    if (dayOf(at, timeZone) === dayOf(now - 24 * HOUR, timeZone)) {
        return `Active yesterday at ${timeOf(at, timeZone)}`;
    }

    const sameYear =
        dayOf(at, timeZone).slice(0, 4) === dayOf(now, timeZone).slice(0, 4);

    return `Active ${new Date(at).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: sameYear ? undefined : 'numeric',
        timeZone,
    })}`;
};

/**
 * A group's line from its other members' `last_seen_at`: "3 active now" while
 * any of them is, otherwise when the latest of them was ("Active 10 min ago"),
 * and null when none has been seen.
 */
export const groupActivityLabel = (
    times: readonly string[],
    now: number = Date.now(),
    timeZone?: string,
): string | null => {
    if (times.length === 0) {
        return null;
    }

    const stamps = times.map((iso) => new Date(iso).getTime());
    const active = stamps.filter(
        (at) => Math.max(0, now - at) < ONLINE_WITHIN_MS,
    ).length;

    if (active > 0) {
        return `${active} active now`;
    }

    return lastSeenLabel(
        new Date(Math.max(...stamps)).toISOString(),
        now,
        timeZone,
    );
};
