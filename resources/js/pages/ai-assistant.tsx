import { Head, Link, router, usePage } from '@inertiajs/react';
import { History, Settings2, Sparkles, SquarePen } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import ChatComposer from '@/components/assistant/chat-composer';
import ChatThread from '@/components/assistant/chat-thread';
import ChatUnavailable from '@/components/assistant/chat-unavailable';
import HistorySidebar from '@/components/assistant/history-sidebar';
import ConfirmDialog from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/hooks/use-permissions';
import {
    AssistantRequestError,
    sendAssistantMessage,
    type AssistantStreamEvent,
} from '@/lib/assistant-api';
import { cn } from '@/lib/utils';
import { permissions } from '@/layouts/workspace-layout';
import {
    index as assistantIndex,
    settings as assistantSettings,
} from '@/routes/assistant';
import {
    destroy as destroyConversation,
    update as updateConversation,
} from '@/routes/assistant/conversations';
import type { Auth } from '@/types';
import type {
    AssistantAvailability,
    AssistantConversation,
    AssistantInfo,
    AssistantMessage,
    AssistantOpenConversation,
} from '@/types/assistant';

type PageProps = {
    auth: Auth;
    conversations: AssistantConversation[];
    conversation: AssistantOpenConversation | null;
    assistant: AssistantInfo;
};

/** What a reload of the chat brings back: never the whole page. */
const RELOADED = ['conversations', 'conversation', 'assistant'];

let nextId = 0;
const localId = (prefix: string) => `${prefix}-${Date.now()}-${nextId++}`;

/**
 * A saved reply still marked as arriving is not arriving on this page (its
 * request ended elsewhere): it shows as stopped.
 */
const settled = (messages: AssistantMessage[]): AssistantMessage[] =>
    messages.map((message) =>
        message.status === 'streaming'
            ? { ...message, status: 'stopped' }
            : message,
    );

/**
 * The AI Assistant's chat: the reader's saved chats on the left, the open one
 * (`?chat=`) on the right, and the box to write in under it. On a phone the
 * history opens over the chat from its header.
 *
 * A reply streams in from the server (lib/assistant-api.ts) and is saved
 * there as it arrives; once it ends the page reloads the chat from the
 * server, so what shows is what was saved.
 */
const AiAssistant = () => {
    const { auth, conversations, conversation, assistant } =
        usePage<PageProps>().props;
    const firstName = auth.user.name.split(' ')[0] ?? auth.user.name;
    const { can } = usePermissions();
    const canManage = can(permissions.assistantManage);

    const [messages, setMessages] = useState<AssistantMessage[]>(() =>
        settled(conversation?.messages ?? []),
    );
    const [activeId, setActiveId] = useState<number | null>(
        conversation?.id ?? null,
    );
    const [title, setTitle] = useState<string | null>(
        conversation?.title ?? null,
    );
    const [availability, setAvailability] = useState<AssistantAvailability>(
        assistant.availability,
    );
    const [isStreaming, setIsStreaming] = useState(false);
    const [historyOpen, setHistoryOpen] = useState(false);
    const [renaming, setRenaming] = useState<AssistantConversation | null>(
        null,
    );
    const [renameTo, setRenameTo] = useState('');
    const [deleting, setDeleting] = useState<AssistantConversation | null>(
        null,
    );
    const abortRef = useRef<AbortController | null>(null);

    // The server's chat replaces the page's own copy whenever it changes,
    // except while a reply is arriving.
    useEffect(() => {
        if (abortRef.current !== null) {
            return;
        }

        setMessages(settled(conversation?.messages ?? []));
        setActiveId(conversation?.id ?? null);
        setTitle(conversation?.title ?? null);
    }, [conversation]);

    useEffect(() => {
        setAvailability(assistant.availability);
    }, [assistant.availability]);

    useEffect(() => () => abortRef.current?.abort(), []);

    const chatUrl = (id: number | null) =>
        id === null
            ? assistantIndex.url()
            : assistantIndex.url({ query: { chat: id } });

    const updateReply = (
        replyId: string,
        change: (reply: AssistantMessage) => Partial<AssistantMessage>,
    ) =>
        setMessages((all) =>
            all.map((message) =>
                message.id === replyId
                    ? { ...message, ...change(message) }
                    : message,
            ),
        );

    const send = async (text: string) => {
        if (isStreaming || availability !== 'ready') {
            return;
        }

        const question: AssistantMessage = {
            id: localId('u'),
            role: 'user',
            text,
        };
        const replyId = localId('a');
        setMessages((all) => [
            ...all,
            question,
            { id: replyId, role: 'assistant', text: '', status: 'streaming' },
        ]);
        setIsStreaming(true);

        const controller = new AbortController();
        abortRef.current = controller;
        let conversationId = activeId;

        const onEvent = (event: AssistantStreamEvent) => {
            switch (event.type) {
                case 'conversation':
                    conversationId = event.id;
                    setActiveId(event.id);
                    setTitle(event.title);
                    break;
                case 'tool':
                    updateReply(replyId, (reply) => ({
                        tools: [...(reply.tools ?? []), { label: event.label }],
                    }));
                    break;
                case 'delta':
                    updateReply(replyId, (reply) => ({
                        text: reply.text + event.text,
                    }));
                    break;
                case 'sources':
                    updateReply(replyId, () => ({ sources: event.sources }));
                    break;
                case 'done':
                    updateReply(replyId, () => ({ status: 'complete' }));
                    break;
                case 'error':
                    updateReply(replyId, () => ({ status: 'failed' }));
                    break;
            }
        };

        try {
            await sendAssistantMessage({
                text,
                conversationId,
                signal: controller.signal,
                onEvent,
            });
        } catch (error) {
            if (controller.signal.aborted) {
                updateReply(replyId, () => ({ status: 'stopped' }));
            } else if (error instanceof AssistantRequestError) {
                // Nothing was saved: take the question back off the page.
                setMessages((all) =>
                    all.filter(
                        (message) =>
                            message.id !== question.id &&
                            message.id !== replyId,
                    ),
                );
                toast.error(error.message);

                if (error.availability !== null) {
                    setAvailability(error.availability);
                }
            } else {
                updateReply(replyId, () => ({ status: 'failed' }));
            }
        } finally {
            abortRef.current = null;
            setIsStreaming(false);
            // What the server saved, with the history and today's count.
            router.visit(chatUrl(conversationId), {
                only: RELOADED,
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        }
    };

    const stop = () => abortRef.current?.abort();

    /** Ask the last question again, as a new message. */
    const retry = () => {
        const lastQuestion = messages.findLast(
            (message) => message.role === 'user',
        );

        if (lastQuestion) {
            void send(lastQuestion.text);
        }
    };

    const open = (id: number | null) => {
        abortRef.current?.abort();
        setHistoryOpen(false);

        if (id === null) {
            setMessages([]);
            setActiveId(null);
            setTitle(null);
        }

        router.visit(chatUrl(id), {
            only: RELOADED,
            preserveState: true,
        });
    };

    const patch = (
        target: AssistantConversation,
        data: { title?: string; pinned?: boolean },
    ) =>
        router.patch(updateConversation.url(target.id), data, {
            only: RELOADED,
            preserveState: true,
            preserveScroll: true,
            onSuccess: () => {
                if (data.title !== undefined && target.id === activeId) {
                    setTitle(data.title);
                }
            },
        });

    const confirmRename = () => {
        const newTitle = renameTo.trim();

        if (renaming && newTitle !== '') {
            patch(renaming, { title: newTitle });
        }

        setRenaming(null);
    };

    const confirmDelete = () => {
        if (!deleting) {
            return;
        }

        const target = deleting;
        setDeleting(null);

        router.delete(destroyConversation.url(target.id), {
            only: RELOADED,
            preserveState: true,
            preserveScroll: true,
            onSuccess: () => {
                if (target.id === activeId) {
                    open(null);
                }
            },
        });
    };

    const showCount =
        availability === 'ready' &&
        assistant.remainingToday <= 10 &&
        !isStreaming;

    return (
        <div className="w-full">
            <Head title="AI Assistant" />

            <div
                className="flex h-[calc(100dvh-3.5rem)] min-h-0 flex-col overflow-hidden bg-background md:h-[calc(100svh-7.5rem)] md:min-h-[28rem] md:flex-row md:rounded-md md:border md:border-sidebar-border lg:h-[calc(100svh-8rem)]"
                data-testid="assistant-shell"
            >
                <HistorySidebar
                    conversations={conversations}
                    selectedId={activeId}
                    onSelect={open}
                    onNew={() => open(null)}
                    onRename={(target) => {
                        setRenameTo(target.title);
                        setRenaming(target);
                    }}
                    onTogglePin={(target) =>
                        patch(target, { pinned: !target.pinned })
                    }
                    onDelete={setDeleting}
                    className={cn(
                        historyOpen ? 'flex flex-1' : 'hidden',
                        'md:flex md:flex-none',
                    )}
                />

                <section
                    className={cn(
                        'flex min-h-0 min-w-0 flex-1 flex-col',
                        historyOpen && 'hidden md:flex',
                    )}
                    aria-label="Chat"
                >
                    <header className="flex h-14 shrink-0 items-center gap-2 border-b border-sidebar-border px-3 md:px-5">
                        <button
                            type="button"
                            onClick={() => setHistoryOpen(true)}
                            className="flex size-9 items-center justify-center rounded-md hover:bg-secondary md:hidden"
                            aria-label="Show chat history"
                        >
                            <History className="size-5" aria-hidden />
                        </button>
                        <div className="flex min-w-0 flex-1 items-center gap-2">
                            <Sparkles
                                className="hidden size-4 shrink-0 md:block"
                                aria-hidden
                            />
                            <h1 className="truncate text-sm font-bold">
                                {title ?? 'New chat'}
                            </h1>
                        </div>
                        <button
                            type="button"
                            onClick={() => open(null)}
                            className="flex size-9 items-center justify-center rounded-md hover:bg-secondary md:hidden"
                            aria-label="New chat"
                        >
                            <SquarePen className="size-5" aria-hidden />
                        </button>
                        {canManage ? (
                            <Button
                                asChild
                                variant="ghost"
                                size="sm"
                                className="gap-1.5"
                            >
                                <Link href={assistantSettings.url()}>
                                    <Settings2 aria-hidden />
                                    <span className="hidden sm:inline">
                                        Settings
                                    </span>
                                </Link>
                            </Button>
                        ) : null}
                    </header>

                    <ChatThread
                        messages={messages}
                        assistantName={assistant.name}
                        firstName={firstName}
                        onPick={(prompt) => void send(prompt)}
                        onRetry={retry}
                        canAsk={availability === 'ready'}
                    />

                    <div className="shrink-0 px-3 pt-2 pb-3 md:px-6 md:pb-4">
                        {availability === 'ready' ? (
                            <>
                                {showCount ? (
                                    <p className="mx-auto mb-2 w-full max-w-3xl px-2 text-xs text-secondary-foreground">
                                        {assistant.remainingToday === 1
                                            ? '1 message left today.'
                                            : `${assistant.remainingToday} messages left today.`}
                                    </p>
                                ) : null}
                                <ChatComposer
                                    key={activeId ?? 'new'}
                                    onSend={(text) => void send(text)}
                                    onStop={stop}
                                    isStreaming={isStreaming}
                                    disclaimer={assistant.disclaimer}
                                    maxLength={assistant.maxLength}
                                    autoFocus
                                />
                            </>
                        ) : (
                            <ChatUnavailable
                                availability={availability}
                                dailyLimit={assistant.dailyLimit}
                                canManage={canManage}
                            />
                        )}
                    </div>
                </section>
            </div>

            <Dialog
                open={renaming !== null}
                onOpenChange={(isOpen) => !isOpen && setRenaming(null)}
            >
                <DialogContent className="sm:w-full sm:max-w-xl">
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            confirmRename();
                        }}
                        className="space-y-4"
                    >
                        <DialogHeader>
                            <DialogTitle className="text-lg font-bold tracking-[-0.03em]">
                                Rename chat
                            </DialogTitle>
                        </DialogHeader>
                        <Input
                            value={renameTo}
                            onChange={(event) =>
                                setRenameTo(event.target.value)
                            }
                            aria-label="Chat name"
                            maxLength={120}
                            autoFocus
                        />
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setRenaming(null)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={renameTo.trim() === ''}
                            >
                                Save
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(isOpen) => !isOpen && setDeleting(null)}
                title="Delete this chat?"
                description={`“${deleting?.title ?? ''}” and its messages will be deleted for good.`}
                confirmLabel="Delete chat"
                cancelLabel="Keep chat"
                onConfirm={confirmDelete}
                destructive
            />
        </div>
    );
};

export default AiAssistant;
