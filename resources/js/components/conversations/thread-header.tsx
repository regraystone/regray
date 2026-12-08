import { ArrowLeft, Info, UserPlus } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/hooks/use-initials';
import { ACTIVE_NOW, groupActivityLabel, lastSeenLabel } from '@/lib/last-seen';
import { cn } from '@/lib/utils';
import type { ConversationSummary } from '@/types/message';

const MINUTE = 60_000;

/**
 * What the thread is, under its name: the subtitle the thread gives ("Handled
 * by …"), else a group's member count, else the team a client's Regray Team
 * thread is with. Shared by the header and the info panel.
 */
export const threadSubtitle = (
    conversation: ConversationSummary,
    subtitle: string | null,
): string | null =>
    subtitle ??
    (conversation.type === 'group' && conversation.memberCount !== null
        ? `${conversation.memberCount} members`
        : conversation.isSupport && conversation.supportClient
          ? 'Regray Sales Team'
          : null);

/**
 * The thread's header: who it is with, what the thread is (the name of whoever
 * handles a Regray Team thread, the member count of a group), how recently the person
 * it is with was active ("Active now", "Active 10 min ago") or, in a group, how
 * many of the others are ("3 active now"), for a sales member of an
 * inquiry's group chat, adding accounting or logistics, and the ⓘ that opens
 * the thread's info panel.
 */
const ThreadHeader = ({
    conversation,
    subtitle,
    onBack,
    onAddMembers,
    infoOpen,
    onToggleInfo,
}: {
    conversation: ConversationSummary;
    subtitle: string | null;
    onBack: () => void;
    onAddMembers: () => void;
    infoOpen: boolean;
    onToggleInfo: () => void;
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
    const secondLine = threadSubtitle(conversation, subtitle);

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
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    onClick={onToggleInfo}
                    aria-label="Conversation details"
                    aria-expanded={infoOpen}
                    title="Conversation details"
                    className={cn(
                        'cursor-pointer rounded-md',
                        infoOpen &&
                            'bg-primary text-primary-foreground hover:bg-primary/90 hover:text-primary-foreground',
                    )}
                    data-testid="thread-info-toggle"
                >
                    <Info className="size-5" aria-hidden />
                </Button>
            </div>
        </header>
    );
};

export default ThreadHeader;
