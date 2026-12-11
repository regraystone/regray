import { ArrowDown, Sparkles } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import {
    suggestedPrompts,
    type AssistantMessage as Message,
} from '@/types/assistant';
import AssistantMessage from './assistant-message';

/** How near the bottom still counts as "following" the reply as it arrives. */
const FOLLOW_SLACK_PX = 120;

/** What a new chat shows: a greeting and a few things to ask. */
const EmptyChat = ({
    name,
    firstName,
    onPick,
    canAsk,
}: {
    name: string;
    firstName: string;
    onPick: (prompt: string) => void;
    canAsk: boolean;
}) => (
    <div className="mx-auto flex min-h-full w-full max-w-3xl flex-col items-center justify-center px-4 py-10 text-center">
        <span
            className="mb-5 flex size-12 shrink-0 items-center justify-center rounded-md bg-primary text-primary-foreground"
            aria-hidden
        >
            <Sparkles className="size-6" />
        </span>
        <h2 className="text-2xl font-bold tracking-[-0.04em] md:text-3xl">
            Hi {firstName}, how can I help?
        </h2>
        <p className="mt-2 max-w-md text-sm text-secondary-foreground">
            {name} answers about Regray’s sales, projects, collections,
            schedules and backlog, limited to what you can already see.
        </p>
        <ul className="mt-8 grid w-full gap-2 sm:grid-cols-2">
            {suggestedPrompts.map((suggestion) => (
                <li key={suggestion.title}>
                    <button
                        type="button"
                        onClick={() => onPick(suggestion.prompt)}
                        disabled={!canAsk}
                        className="flex h-full w-full flex-col items-start gap-1 rounded-md border border-sidebar-border px-4 py-3 text-left transition-colors hover:bg-secondary disabled:pointer-events-none disabled:opacity-50"
                    >
                        <span className="text-sm font-bold">
                            {suggestion.title}
                        </span>
                        <span className="line-clamp-2 text-xs text-secondary-foreground">
                            {suggestion.prompt}
                        </span>
                    </button>
                </li>
            ))}
        </ul>
    </div>
);

/**
 * The open conversation's messages, scrolled to the newest. While a reply
 * arrives it keeps the bottom in view, unless the reader has scrolled up to
 * read; then a button brings them back down.
 */
const ChatThread = ({
    messages,
    assistantName,
    firstName,
    onPick,
    onRetry,
    canAsk = true,
}: {
    messages: Message[];
    assistantName: string;
    firstName: string;
    onPick: (prompt: string) => void;
    /** False while the chat takes no messages: the suggestions are greyed out. */
    canAsk?: boolean;
    onRetry: () => void;
}) => {
    const scrollRef = useRef<HTMLDivElement>(null);
    const [following, setFollowing] = useState(true);
    const lastText = messages.at(-1)?.text;

    const scrollToBottom = (behavior: ScrollBehavior = 'auto') => {
        const box = scrollRef.current;
        box?.scrollTo({ top: box.scrollHeight, behavior });
    };

    // A new message, or more of the reply: stay at the bottom if following.
    useEffect(() => {
        if (following) {
            scrollToBottom();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [messages.length, lastText]);

    if (messages.length === 0) {
        return (
            <div className="min-h-0 flex-1 overflow-y-auto">
                <EmptyChat
                    name={assistantName}
                    firstName={firstName}
                    onPick={onPick}
                    canAsk={canAsk}
                />
            </div>
        );
    }

    return (
        <div className="relative min-h-0 flex-1">
            <div
                ref={scrollRef}
                onScroll={(event) => {
                    const box = event.currentTarget;
                    setFollowing(
                        box.scrollHeight - box.scrollTop - box.clientHeight <
                            FOLLOW_SLACK_PX,
                    );
                }}
                className="h-full overflow-y-auto"
                data-testid="assistant-thread"
            >
                <div className="mx-auto flex w-full max-w-3xl flex-col gap-7 px-4 py-6 md:px-6">
                    {messages.map((message, index) => (
                        <AssistantMessage
                            key={message.id}
                            message={message}
                            isLast={index === messages.length - 1}
                            onRetry={onRetry}
                        />
                    ))}
                </div>
            </div>

            {!following ? (
                <button
                    type="button"
                    onClick={() => {
                        setFollowing(true);
                        scrollToBottom('smooth');
                    }}
                    className="absolute bottom-3 left-1/2 flex size-9 -translate-x-1/2 items-center justify-center rounded-full border border-sidebar-border bg-background shadow-md"
                    aria-label="Scroll to the newest message"
                >
                    <ArrowDown className="size-4" aria-hidden />
                </button>
            ) : null}
        </div>
    );
};

export default ChatThread;
