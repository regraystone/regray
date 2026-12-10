import type { Crumb } from '@/lib/catalogue-breadcrumbs';

/**
 * Pages that draw their own way back, so the workspace adds none: a
 * showcase's Return, an inquiry's Back to inquiries, Inbox, whose open
 * conversation has its own back arrow on a phone, and the AI Assistant's chat,
 * which fills the screen with its own History button.
 */
export const OWN_BACK_COMPONENTS = [
    'inbox',
    'ai-assistant',
    'showcase-profile',
    'inquiry-details',
];

/**
 * Where the Back button on a phone or tablet goes: the page one level up,
 * which is the nearest earlier crumb with a link (Saved / Stone goes to
 * Saved, Home / Brand to Home), or the landing page when the trail has none
 * (Saved goes Home). Null where there is no Back: on a landing page, and on a
 * page with its own. It goes up the trail rather than back through the
 * browser's history, which may lead out of Regray when the page was opened
 * from a link.
 */
export const backTarget = ({
    component,
    url,
    crumbs,
    landingUrls,
    landing,
}: {
    component: string;
    url: string;
    crumbs: Crumb[];
    landingUrls: string[];
    landing: string;
}): string | null => {
    const path = url.split('?')[0];

    if (OWN_BACK_COMPONENTS.includes(component) || landingUrls.includes(path)) {
        return null;
    }

    const parent = crumbs
        .slice(0, -1)
        .reverse()
        .find((crumb) => crumb.href && crumb.href.split('?')[0] !== path);

    return parent?.href ?? landing;
};

/**
 * The query parameter a link puts the page it was opened from in, so the
 * Back button on a phone or tablet returns there instead of up the trail:
 * Ask a quote from a brand, a stone or a piece, Book a visit, Saved's Ready to
 * source, a lead's Inquiry, an inquiry card in Inbox, a notification.
 */
export const BACK_PARAM = 'back';

/**
 * The page a `back` value names, or null when it is not a path on this site:
 * a pasted link must never send anyone elsewhere (`//host` and `/\host` are
 * other sites to a browser).
 */
export const safeBack = (value: unknown): string | null =>
    typeof value === 'string' &&
    value.startsWith('/') &&
    !value.startsWith('//') &&
    !value.includes('\\')
        ? value
        : null;

/**
 * The `back` a page's URL (path and query) carries, if it is a safe one and
 * names another page: one naming the page itself is no way back.
 */
export const backFromUrl = (url: string): string | null => {
    const [path, query] = url.split('#')[0].split('?');
    const back =
        query === undefined
            ? null
            : safeBack(new URLSearchParams(query).get(BACK_PARAM));

    return back !== null && back.split(/[?#]/)[0] !== path ? back : null;
};

/**
 * `url` with `back` set to `from`, the page (path and query) the link is on.
 * A relative URL stays relative; an absolute one on this site (`origin`)
 * becomes its path, and one on another site is left as it is.
 */
export const withBack = (
    url: string,
    from: string,
    origin: string = typeof window === 'undefined'
        ? 'http://localhost'
        : window.location.origin,
): string => {
    const target = new URL(url, origin);

    if (target.origin !== origin) {
        return url;
    }

    target.searchParams.set(BACK_PARAM, from);

    return `${target.pathname}${target.search}${target.hash}`;
};
