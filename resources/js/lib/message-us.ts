/**
 * Pages with no Message us, as Sir Mark asked: Inbox, where the chats already
 * are, a stone's, a piece's and a brand's page, whose own bar holds Ask a
 * quote, Saved and a saved folder's page, whose bars hold Request a quote, the
 * Quotations page and an inquiry's own page, and Inquire (sending or editing
 * a request), where it distracted from the form.
 */
const HIDDEN = [
    'inbox',
    'stone-profile',
    'furniture-profile',
    'brand-profile',
    'saved',
    'saved-folder',
    'quote',
    'inquiry-details',
    'inquire',
];

/**
 * Where the floating Message us button sits on a platform page, or null where
 * it is not shown. It is a client's way to the team, so staff (who work in
 * Inbox) do not get it. Nor do the pages in HIDDEN.
 */
export const messageUsPlacement = ({
    component,
    roles,
    canMessage,
}: {
    component: string;
    roles: string[];
    canMessage: boolean;
}): string | null => {
    if (
        !roles.includes('client') ||
        !canMessage ||
        HIDDEN.includes(component)
    ) {
        return null;
    }

    return 'bottom-[max(1rem,env(safe-area-inset-bottom,0px))]';
};
