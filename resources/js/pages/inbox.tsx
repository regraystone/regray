import { router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import ConversationList, {
    ConversationRowSkeletons,
} from '@/components/conversations/list';
import NewGroupDialog from '@/components/conversations/new-group-dialog';
import Thread from '@/components/conversations/thread';
import { Skeleton } from '@/components/ui/skeleton';
import { useIsMobile } from '@/hooks/use-is-mobile';
import { usePermissions } from '@/hooks/use-permissions';
import { usePhoneInboxViewport } from '@/hooks/use-phone-inbox-viewport';
import { permissions } from '@/layouts/workspace-layout';
import { conversationListSkeleton } from '@/lib/conversation-skeleton';
import { getEcho, listenTo, onReconnect } from '@/lib/echo';
import { onUnreadChanged } from '@/lib/unread-badge';
import { markDelivered } from '@/lib/message-api';
import { cn } from '@/lib/utils';
import { index as inboxIndex } from '@/routes/inbox';
import type {
    ConversationSummary,
    InboxPageProps,
    Realtime,
} from '@/types/message';

type PageProps = InboxPageProps & { realtime?: Realtime };

type Filters = InboxPageProps['filters'];

/** Coarse pointers (fingers) get press-and-hold and Enter-adds-a-line. */
const useIsTouch = (): boolean => {
    const isMobile = useIsMobile();
    const [coarse, setCoarse] = useState(false);

    useEffect(() => {
        const query = window.matchMedia('(pointer: coarse)');
        const update = () => setCoarse(query.matches);

        update();
        query.addEventListener('change', update);

        return () => query.removeEventListener('change', update);
    }, []);

    return isMobile || coarse;
};

const InboxSkeleton = () => (
    <div className="w-full">
        <div className="flex h-[calc(100dvh-3.5rem)] min-h-0 flex-col overflow-hidden bg-background md:h-[calc(100svh-7.5rem)] md:min-h-[24rem] md:flex-row md:rounded-md md:border md:border-sidebar-border lg:h-[calc(100svh-8rem)]">
            <div className="flex w-full min-w-0 flex-col md:w-80 md:shrink-0 md:border-r md:border-sidebar-border lg:w-96">
                <div className="shrink-0 border-b border-sidebar-border p-3">
                    <Skeleton className="h-11 w-full rounded-none" />
                    <div className="mt-3 flex gap-2.5">
                        <Skeleton className="h-8 w-12 rounded-md" />
                        <Skeleton className="h-8 w-16 rounded-md" />
                    </div>
                </div>
                <ConversationRowSkeletons />
            </div>
            <div className="hidden min-w-0 flex-1 md:flex" />
        </div>
    </div>
);

const urlWithConversation = (id: number | null): string => {
    const url = new URL(window.location.href);

    if (id === null) {
        url.searchParams.delete('conversation');
    } else {
        url.searchParams.set('conversation', String(id));
    }

    return `${url.pathname}${url.search}`;
};

/**
 * The Inbox page: the conversation list on the left and the open thread on
 * the right (one at a time on a phone).
 *
 * The page owns which conversation is open (kept in `?conversation=`) and the
 * list-level live updates: the user's inbox channel, and for the support pool
 * the pool channel, which is how a thread somebody else claims disappears from
 * this list.
 */
const Inbox = () => {
    const { props } = usePage<PageProps>();
    const {
        conversations,
        filters,
        activeConversation,
        currentUserId,
        isClient,
        canCreateGroup,
    } = props;
    const realtime = props.realtime;
    const isInPool = usePermissions().can(permissions.supportClaim);
    const isTouch = useIsTouch();
    const rows = conversations?.data ?? [];

    const [selected, setSelected] = useState<ConversationSummary | null>(
        activeConversation,
    );
    const [isUpdating, setIsUpdating] = useState(false);
    const [groupOpen, setGroupOpen] = useState(false);
    const selectedRef = useRef(selected);
    const refreshTimer = useRef<number | null>(null);

    useEffect(() => {
        selectedRef.current = selected;
    }, [selected]);

    /** Read the list again from page one, a moment after a burst of changes. */
    const refreshList = useCallback(() => {
        if (refreshTimer.current !== null) {
            window.clearTimeout(refreshTimer.current);
        }

        refreshTimer.current = window.setTimeout(() => {
            router.reload({
                only: ['conversations'],
                reset: ['conversations'],
            });
        }, 300);
    }, []);

    // Reading a thread here is not announced to this reader's inbox, so the
    // row's unread count is asked for again directly, as the sidebar's is.
    useEffect(() => onUnreadChanged(refreshList), [refreshList]);

    const applyFilters = (next: Filters) => {
        const query: Record<string, string> = {};
        const search = next.search.trim();

        if (search !== '') {
            query.search = search;
        }

        if (next.filter !== 'all') {
            query.filter = next.filter;
        }

        if (selectedRef.current !== null) {
            query.conversation = String(selectedRef.current.id);
        }

        router.get(inboxIndex.url({ query }), undefined, {
            replace: true,
            preserveState: true,
            preserveScroll: true,
            only: ['conversations', 'filters'],
            reset: ['conversations'],
            onStart: () => setIsUpdating(true),
            onFinish: () => setIsUpdating(false),
        });
    };

    const select = (conversation: ConversationSummary) => {
        setSelected(conversation);
        window.history.replaceState(
            window.history.state,
            '',
            urlWithConversation(conversation.id),
        );
    };

    const close = () => {
        setSelected(null);
        window.history.replaceState(
            window.history.state,
            '',
            urlWithConversation(null),
        );
    };

    const handleLostAccess = useCallback(
        (conversationId: number, assigneeName: string | null) => {
            if (selectedRef.current?.id === conversationId) {
                setSelected(null);
                window.history.replaceState(
                    window.history.state,
                    '',
                    urlWithConversation(null),
                );
                toast.info(
                    assigneeName === null
                        ? 'You no longer have access to that conversation.'
                        : `${assigneeName} is handling that conversation now.`,
                );
            }

            refreshList();
        },
        [refreshList],
    );

    const handleSummaryChange = useCallback(
        (conversation: ConversationSummary) => {
            setSelected((previous) =>
                previous?.id === conversation.id ? conversation : previous,
            );
        },
        [],
    );

    // The inbox and, for the support pool, the pool.
    useEffect(() => {
        const echo = getEcho(realtime);

        if (echo === null) {
            return;
        }

        const inbox = `user.${currentUserId}`;

        const stopInbox = listenTo(echo.private(inbox), {
            '.conversation.activity': (event: {
                conversationId: number;
                lastMessageId?: number | null;
            }) => {
                refreshList();

                // The message reached this browser: delivered, though not read
                // unless the thread is open (the thread reads it itself).
                if (
                    event.lastMessageId &&
                    selectedRef.current?.id !== event.conversationId
                ) {
                    void markDelivered(
                        event.conversationId,
                        event.lastMessageId,
                    ).catch(() => undefined);
                }
            },
            '.conversation.added': () => refreshList(),
            // Taken out of an inquiry's group chat (the admin reassigned its staff):
            // it leaves the list, and if it is open here, the thread's own catch-up
            // gets a 403 and closes it, as with a claimed support thread.
            '.conversation.removed': () => refreshList(),
        });

        // Only the pool joins the pool's channel: it admits `support.claim`
        // holders and refuses everyone else, staff included.
        const stopPool = isInPool
            ? listenTo(echo.private('support.pool'), {
                  '.conversation.activity': () => refreshList(),
                  // A claimed thread leaves every other pool member's list. If it
                  // is open here, the thread's own catch-up gets a 403 and closes it.
                  '.support.claimed': () => refreshList(),
              })
            : null;

        const stopReconnect = onReconnect(echo, refreshList);

        /*
         * Only this page's listeners go; the channels stay joined, because the
         * layout listens on the same two for the Inbox badge.
         */
        return () => {
            stopReconnect();
            stopInbox();
            stopPool?.();
        };
    }, [realtime, currentUserId, isInPool, refreshList]);

    useEffect(
        () => () => {
            if (refreshTimer.current !== null) {
                window.clearTimeout(refreshTimer.current);
            }
        },
        [],
    );

    // On a phone: sized above the keyboard, and the page kept at the top, so the thread's header stays in view.
    const phoneHeight = usePhoneInboxViewport();

    const initial = conversationListSkeleton({
        isFetching: conversations === undefined,
        hasRows: false,
        mode: 'initial',
    });

    if (initial.rows) {
        return <InboxSkeleton />;
    }

    return (
        <div className="w-full">
            <div
                className="flex h-[calc(100dvh-3.5rem)] min-h-0 flex-col overflow-hidden bg-background md:h-[calc(100svh-7.5rem)] md:min-h-[24rem] md:flex-row md:rounded-md md:border md:border-sidebar-border lg:h-[calc(100svh-8rem)]"
                style={
                    phoneHeight === undefined
                        ? undefined
                        : { height: phoneHeight }
                }
                data-testid="inbox-shell"
            >
                <ConversationList
                    conversations={rows}
                    selectedId={selected?.id ?? null}
                    onSelect={select}
                    filters={filters}
                    onFiltersChange={applyFilters}
                    isUpdating={isUpdating}
                    canCreateGroup={canCreateGroup}
                    onNewGroup={() => setGroupOpen(true)}
                    className={cn(selected && 'hidden md:flex')}
                />

                {selected ? (
                    <Thread
                        key={selected.id}
                        conversationId={selected.id}
                        initialSummary={selected}
                        currentUserId={currentUserId}
                        isClient={isClient}
                        isTouch={isTouch}
                        realtime={realtime}
                        onBack={close}
                        onLostAccess={handleLostAccess}
                        onSummaryChange={handleSummaryChange}
                    />
                ) : (
                    <div className="hidden min-w-0 flex-1 items-center justify-center p-4 md:flex">
                        <p className="text-center text-sm font-semibold text-secondary-foreground">
                            Select a conversation to start messaging
                        </p>
                    </div>
                )}
            </div>

            {canCreateGroup ? (
                <NewGroupDialog
                    open={groupOpen}
                    onOpenChange={setGroupOpen}
                    onCreated={(conversation) => {
                        toast.success(`${conversation.name} created`);
                        select(conversation);
                        refreshList();
                    }}
                />
            ) : null}
        </div>
    );
};

export default Inbox;
