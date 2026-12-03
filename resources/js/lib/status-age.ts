/*
 * How long an inquiry's status has gone unchanged, for the Activity Log's
 * highlight on staff's inquiry page. Pure, with no imports, for tests/js.
 */

const MINUTE = 60_000;
const HOUR = 60 * MINUTE;
const DAY = 24 * HOUR;

/** "Under 1 min", "10 min", "3h 12min", "1d 5h", "7d": the two largest units. */
export const statusAgeLabel = (
    iso: string,
    now: number = Date.now(),
): string => {
    const elapsed = Math.max(0, now - new Date(iso).getTime());

    if (elapsed < MINUTE) {
        return 'Under 1 min';
    }

    if (elapsed < HOUR) {
        return `${Math.floor(elapsed / MINUTE)} min`;
    }

    if (elapsed < DAY) {
        const hours = Math.floor(elapsed / HOUR);
        const minutes = Math.floor((elapsed % HOUR) / MINUTE);

        return minutes === 0 ? `${hours}h` : `${hours}h ${minutes}min`;
    }

    const days = Math.floor(elapsed / DAY);
    const hours = Math.floor((elapsed % DAY) / HOUR);

    return hours === 0 ? `${days}d` : `${days}d ${hours}h`;
};

/**
 * The highlight's colour (a tone of the status badges): grey under a day,
 * amber from a day, red from a week without a change.
 */
export const statusAgeTone = (
    iso: string,
    now: number = Date.now(),
): 'slate' | 'amber' | 'red' => {
    const elapsed = Math.max(0, now - new Date(iso).getTime());

    if (elapsed >= 7 * DAY) {
        return 'red';
    }

    return elapsed >= DAY ? 'amber' : 'slate';
};
