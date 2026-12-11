import { Link, usePage } from '@inertiajs/react';
import { MessageCircle, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { usePermissions } from '@/hooks/use-permissions';
import { permissions } from '@/layouts/workspace-layout';
import { index as inboxIndex } from '@/routes/inbox';
import type { Auth } from '@/types';

/**
 * How long after the page opens the card comes up: two minutes, as Sir Mark
 * asked, so it offers help to someone who is finding the form hard rather than
 * to everyone as they arrive.
 */
const DELAY_MS = 2 * 60 * 1000;

/**
 * A client's new inquiry, as the CEO asked: a card that comes up after two
 * minutes to say our sales team can help with the quote if the process is
 * proving hard, with Talk to sales (their messages, where the Regray team
 * answers) and an X. It comes up on every new inquiry: closed, it stays closed
 * for that visit only. Inquire has no floating Message us, so this is the way
 * to the team from it. Only for a client who may message.
 */
const InquiryAgentPopup = () => {
    const { auth } = usePage<{ auth: Auth }>().props;
    const { can } = usePermissions();
    const isClient = (auth.roles ?? []).includes('client');
    const canMessage = can(permissions.messagesView);
    const [open, setOpen] = useState(false);

    useEffect(() => {
        if (!isClient || !canMessage) {
            return;
        }

        const timer = window.setTimeout(() => setOpen(true), DELAY_MS);

        return () => window.clearTimeout(timer);
    }, [isClient, canMessage]);

    const close = () => setOpen(false);

    if (!open) {
        return null;
    }

    return (
        <aside
            aria-label="Help with your quote"
            className="fixed right-4 bottom-[max(1rem,env(safe-area-inset-bottom,0px))] left-4 z-40 page-enter rounded-md border border-border bg-background p-4 pr-12 shadow-[0_12px_32px_rgb(0_0_0/0.18)] motion-reduce:animate-none sm:left-auto sm:w-96"
            data-testid="inquiry-agent-popup"
        >
            <button
                type="button"
                onClick={close}
                aria-label="Close"
                className="absolute top-2 right-2 grid size-9 cursor-pointer place-items-center rounded-md opacity-70 transition-opacity hover:opacity-100"
            >
                <X className="size-4" aria-hidden />
            </button>
            <div className="flex gap-3">
                <span className="grid size-10 shrink-0 place-items-center rounded-md bg-primary text-primary-foreground">
                    <MessageCircle className="size-5" aria-hidden />
                </span>
                <div className="min-w-0">
                    <p className="text-[0.9375rem] font-bold tracking-[-0.01em]">
                        Need help with your quote?
                    </p>
                    <p className="mt-1 text-sm leading-snug text-secondary-foreground">
                        Our sales team can help with quoting in case
                        you&rsquo;re having a hard time with the process.
                    </p>
                    <Button asChild size="sm" className="mt-3">
                        <Link href={inboxIndex.url()} onClick={close}>
                            Talk to sales
                        </Link>
                    </Button>
                </div>
            </div>
        </aside>
    );
};

export default InquiryAgentPopup;
