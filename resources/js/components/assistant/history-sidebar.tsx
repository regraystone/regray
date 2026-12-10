import {
    Ellipsis,
    MessageSquareText,
    Pencil,
    Pin,
    PinOff,
    Search,
    SquarePen,
    Trash2,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import type { AssistantConversation } from '@/types/assistant';
import { groupHistory } from '@/lib/assistant-history';
import { cn } from '@/lib/utils';

/**
 * The saved conversations, newest first in Pinned / Today / Yesterday /
 * Previous 7 days / Older, with New chat at the top and a search over titles.
 * Each row's ⋯ renames, pins or deletes it.
 */
const HistorySidebar = ({
    conversations,
    selectedId,
    onSelect,
    onNew,
    onRename,
    onTogglePin,
    onDelete,
    className,
}: {
    conversations: AssistantConversation[];
    selectedId: number | null;
    onSelect: (id: number) => void;
    onNew: () => void;
    onRename: (conversation: AssistantConversation) => void;
    onTogglePin: (conversation: AssistantConversation) => void;
    onDelete: (conversation: AssistantConversation) => void;
    className?: string;
}) => {
    const [search, setSearch] = useState('');
    const groups = useMemo(
        () => groupHistory(conversations, Date.now(), search),
        [conversations, search],
    );

    return (
        <aside
            className={cn(
                'flex min-h-0 flex-col border-sidebar-border bg-background md:w-72 md:border-r lg:w-80',
                className,
            )}
            aria-label="Conversation history"
        >
            <div className="space-y-3 border-b border-sidebar-border p-3">
                <Button
                    type="button"
                    onClick={onNew}
                    className="w-full justify-start"
                    data-testid="assistant-new-chat"
                >
                    <SquarePen aria-hidden />
                    New chat
                </Button>
                <div className="relative">
                    <Search
                        className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-secondary-foreground"
                        aria-hidden
                    />
                    <Input
                        type="search"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="Search chats"
                        aria-label="Search chats"
                        className="pl-9"
                    />
                </div>
            </div>

            <div className="min-h-0 flex-1 overflow-y-auto px-2 py-3">
                {groups.length === 0 ? (
                    <p className="px-3 py-8 text-center text-sm text-secondary-foreground">
                        {search
                            ? 'No chats match that search.'
                            : 'Your chats will be saved here.'}
                    </p>
                ) : (
                    groups.map((group) => (
                        <section key={group.label} className="mb-4 last:mb-0">
                            <h3 className="px-3 pb-1.5 text-[0.6875rem] font-bold tracking-[0.08em] text-secondary-foreground uppercase">
                                {group.label}
                            </h3>
                            <ul className="space-y-0.5">
                                {group.items.map((conversation) => {
                                    const isActive =
                                        conversation.id === selectedId;

                                    return (
                                        <li
                                            key={conversation.id}
                                            className={cn(
                                                'group/row flex items-center rounded-md',
                                                isActive
                                                    ? 'bg-primary text-primary-foreground'
                                                    : 'hover:bg-secondary',
                                            )}
                                        >
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    onSelect(conversation.id)
                                                }
                                                aria-current={
                                                    isActive
                                                        ? 'page'
                                                        : undefined
                                                }
                                                className="flex min-h-10 min-w-0 flex-1 items-center gap-2.5 py-2 pl-3 text-left text-sm"
                                            >
                                                <MessageSquareText
                                                    className={cn(
                                                        'size-4 shrink-0',
                                                        isActive
                                                            ? 'opacity-80'
                                                            : 'text-secondary-foreground',
                                                    )}
                                                    aria-hidden
                                                />
                                                <span className="truncate">
                                                    {conversation.title}
                                                </span>
                                            </button>
                                            <DropdownMenu>
                                                <DropdownMenuTrigger
                                                    className={cn(
                                                        'mr-1 flex size-8 shrink-0 items-center justify-center rounded-md opacity-100 md:opacity-0 md:group-hover/row:opacity-100 md:focus-visible:opacity-100 md:data-[state=open]:opacity-100',
                                                        isActive &&
                                                            'md:opacity-100',
                                                    )}
                                                    aria-label={`Options for ${conversation.title}`}
                                                >
                                                    <Ellipsis
                                                        className="size-4"
                                                        aria-hidden
                                                    />
                                                </DropdownMenuTrigger>
                                                <DropdownMenuContent
                                                    align="end"
                                                    className="w-44"
                                                >
                                                    <DropdownMenuItem
                                                        onSelect={() =>
                                                            onRename(
                                                                conversation,
                                                            )
                                                        }
                                                    >
                                                        <Pencil aria-hidden />
                                                        Rename
                                                    </DropdownMenuItem>
                                                    <DropdownMenuItem
                                                        onSelect={() =>
                                                            onTogglePin(
                                                                conversation,
                                                            )
                                                        }
                                                    >
                                                        {conversation.pinned ? (
                                                            <PinOff
                                                                aria-hidden
                                                            />
                                                        ) : (
                                                            <Pin aria-hidden />
                                                        )}
                                                        {conversation.pinned
                                                            ? 'Unpin'
                                                            : 'Pin'}
                                                    </DropdownMenuItem>
                                                    <DropdownMenuSeparator />
                                                    <DropdownMenuItem
                                                        variant="destructive"
                                                        onSelect={() =>
                                                            onDelete(
                                                                conversation,
                                                            )
                                                        }
                                                    >
                                                        <Trash2 aria-hidden />
                                                        Delete
                                                    </DropdownMenuItem>
                                                </DropdownMenuContent>
                                            </DropdownMenu>
                                        </li>
                                    );
                                })}
                            </ul>
                        </section>
                    ))
                )}
            </div>
        </aside>
    );
};

export default HistorySidebar;
