import { ArrowLeft, UserPlus } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/hooks/use-initials';
import { ACTIVE_NOW, groupActivityLabel, lastSeenLabel } from '@/lib/last-seen';
import type { ConversationSummary } from '@/types/message';

const MINUTE = 60_000;

/**
 * The thread's header: who it is with, what the thread is ("Handled by …" on
 * a Regray Team thread, the member count of a group), how recently the person
 * it is with was active ("Active now", "Active 10 min ago") or, in a group, how
 * many of the others are ("3 active now"), and, for a sales member of an
 * inquiry's group chat, adding accounting or logistics.
 */
const ThreadHeader = ({
    conversation,
    subtitle,
    onBack,
    onAddMembers,
}: {
    conversation: ConversationSummary;
    subtitle: string | null;
    onBack: () => void;
    onAddMembers: () => void;
}) => {
    const getInitials = useInitials();
    // The clock "Last seen" is read against, moved on each minute.
    const [now, setNow] = useState(() => Date.now());

    useEffect(() => {
        const timer = window.setInterval(() => setNow(Date.now()), MINUTE);

        return () => window.clearInterval(timer);
    }, []);

    const lastSeen =
        conversation.type === 'group'
            ? groupActivityLabel(conversation.membersLastSeenAt ?? [], now)
            : lastSeenLabel(conversation.lastSeenAt, now);
    const activeNow =
        lastSeen === ACTIVE_NOW || (lastSeen?.endsWith(' active now') ?? false);
    const secondLine =
        subtitle ??
        (conversation.type === 'group' && conversation.memberCount !== null
            ? `${conversation.memberCount} members`
            : conversation.isSupport && conversation.supportClient
              ? 'Regray Sales Team'
              : null);

    return (
        <header className="flex h-14 shrink-0 items-center gap-3 border-b border-sidebar-border px-4 sm:h-16">
            <Button
                type="button"
                variant="ghost"
                size="icon"
                onClick={onBack}
                aria-label="Back to conversations"
                className="h-11 w-11 shrink-0 cursor-pointer rounded-md md:hidden"
            >
                <ArrowLeft className="size-5" aria-hidden />
            </Button>
            <Avatar className="h-9 w-9 shrink-0 border border-border sm:h-10 sm:w-10">
                {conversation.avatar ? (
                    <AvatarImage src={conversation.avatar} alt="" />
                ) : null}
                <AvatarFallback className="bg-primary text-xs font-bold text-primary-foreground sm:text-sm">
                    {getInitials(conversation.name)}
                </AvatarFallback>
            </Avatar>
            <div className="min-w-0">
                <h2
                    className="truncate text-sm font-bold sm:text-base"
                    data-testid="thread-title"
                >
                    {conversation.name}
                </h2>
                {secondLine || lastSeen ? (
                    <p className="truncate text-xs text-secondary-foreground">
                        {secondLine ? (
                            <span data-testid="thread-subtitle">
                                {secondLine}
                            </span>
                        ) : null}
                        {secondLine && lastSeen ? ' · ' : null}
                        {lastSeen ? (
                            <span
                                className={
                                    activeNow
                                        ? 'font-semibold text-foreground'
                                        : undefined
                                }
                                data-testid="thread-last-seen"
                            >
                                {lastSeen}
                            </span>
                        ) : null}
                    </p>
                ) : null}
            </div>
            <div className="ml-auto flex shrink-0 items-center gap-2">
                {conversation.canAddMembers ? (
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        onClick={onAddMembers}
                        aria-label="Add accounting or logistics"
                        title="Add accounting or logistics"
                        className="cursor-pointer rounded-md"
                    >
                        <UserPlus className="size-5" aria-hidden />
                    </Button>
                ) : null}
            </div>
        </header>
    );
};

export default ThreadHeader;
