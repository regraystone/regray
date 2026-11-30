/*
 * The Inbox header's "Last seen", the way Viber and WhatsApp write it. Pure,
 * with no imports, for tests/js.
 */

const MINUTE = 60_000;
const HOUR = 60 * MINUTE;

/**
 * Within this of their last request they count as online. The server stamps
 * `last_seen_at` at most once a minute (TouchLastSeen), so this is two of those.
 */
export const ONLINE_WITHIN_MS = 2 * MINUTE;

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
 * "Online", "Last seen 10 min ago", "Last seen today at 3:45 PM", "Last seen
 * yesterday at 9:05 AM", then "Last seen Nov 28" (with the year once it is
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
        return 'Online';
    }

    if (elapsed < HOUR) {
        return `Last seen ${Math.floor(elapsed / MINUTE)} min ago`;
    }

    if (dayOf(at, timeZone) === dayOf(now, timeZone)) {
        return `Last seen today at ${timeOf(at, timeZone)}`;
    }

    if (dayOf(at, timeZone) === dayOf(now - 24 * HOUR, timeZone)) {
        return `Last seen yesterday at ${timeOf(at, timeZone)}`;
    }

    const sameYear =
        dayOf(at, timeZone).slice(0, 4) === dayOf(now, timeZone).slice(0, 4);

    return `Last seen ${new Date(at).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: sameYear ? undefined : 'numeric',
        timeZone,
    })}`;
};
