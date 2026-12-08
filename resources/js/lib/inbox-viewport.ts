/*
 * The Inbox on phones. Pure, with no imports, for tests/js.
 */

/** Below Tailwind's `md`, where the Inbox fills the screen under the top bar. */
export const PHONE_INBOX_QUERY = '(max-width: 767px)';

/** The workspace's top bar on phones (`h-14`). */
const TOP_BAR_PX = 56;

/**
 * How tall the Inbox is on a phone: the part of the screen the reader can see
 * (`visualViewport.height`, which shrinks while the keyboard is open) less the
 * top bar, so the composer sits just above the keyboard and the page has
 * nothing left to scroll. Undefined until it is known, for the CSS fallback.
 */
export const phoneInboxHeight = (
    visibleHeight: number | null,
): string | undefined =>
    visibleHeight === null || visibleHeight <= TOP_BAR_PX
        ? undefined
        : `${Math.round(visibleHeight - TOP_BAR_PX)}px`;
