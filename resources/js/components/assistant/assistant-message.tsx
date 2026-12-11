import {
    ChartColumnIncreasing,
    Check,
    Copy,
    Download,
    FileText,
    FolderKanban,
    RotateCcw,
    Search,
    Sparkles,
    CalendarDays,
    ClipboardList,
    Wallet,
} from 'lucide-react';
import { Link } from '@inertiajs/react';
import { useState } from 'react';
import type {
    AssistantMessage as Message,
    AssistantSource,
} from '@/types/assistant';
import Markdown from './markdown';

const SOURCE_ICONS: Record<AssistantSource['kind'], typeof Wallet> = {
    report: ChartColumnIncreasing,
    project: FolderKanban,
    payments: Wallet,
    schedule: CalendarDays,
    backlog: ClipboardList,
    quotation: FileText,
};

/**
 * A quotation letter the assistant drafted or changed, as a card under its
 * reply: open it beside its form, or take the PDF. Without `href` the reader
 * may no longer open it, so it is only named.
 */
const QuotationCard = ({ source }: { source: AssistantSource }) => (
    <div className="flex items-center gap-3 rounded-md border border-sidebar-border px-3 py-2.5">
        <span className="flex size-9 shrink-0 items-center justify-center rounded-md bg-secondary">
            <FileText className="size-4" aria-hidden />
        </span>
        <span className="min-w-0 flex-1 truncate text-sm font-bold">
            {source.title}
        </span>
        {source.href ? (
            <span className="flex shrink-0 items-center gap-1">
                <a
                    href={`${source.href}/pdf?download=1`}
                    aria-label={`Download the PDF of ${source.title}`}
                    title="Download PDF"
                    className="flex size-8 items-center justify-center rounded-md text-secondary-foreground hover:bg-secondary hover:text-foreground"
                >
                    <Download className="size-4" aria-hidden />
                </a>
                <Link
                    href={source.href}
                    className="rounded-md bg-primary px-3 py-1.5 text-xs font-bold text-primary-foreground hover:opacity-90"
                >
                    Open
                </Link>
            </span>
        ) : null}
    </div>
);

/** Three dots while the assistant thinks, before its first word arrives. */
export const ThinkingDots = () => (
    <span
        className="flex h-6 items-center gap-1"
        aria-label="The assistant is thinking"
        role="status"
    >
        {[0, 1, 2].map((dot) => (
            <span
                key={dot}
                className="size-1.5 animate-bounce rounded-full bg-secondary-foreground motion-reduce:animate-none"
                style={{ animationDelay: `${dot * 150}ms` }}
            />
        ))}
    </span>
);

const ActionButton = ({
    label,
    onClick,
    children,
}: {
    label: string;
    onClick: () => void;
    children: React.ReactNode;
}) => (
    <button
        type="button"
        onClick={onClick}
        aria-label={label}
        title={label}
        className="flex size-8 items-center justify-center rounded-md text-secondary-foreground hover:bg-secondary hover:text-foreground"
    >
        {children}
    </button>
);

/**
 * One message in the chat. The reader's own sit on the right in a box; the
 * assistant's read as a page beside its mark, with the lookups it made above
 * and the sources it used below, then Copy, Retry and feedback.
 */
const AssistantMessage = ({
    message,
    isLast,
    onRetry,
}: {
    message: Message;
    isLast: boolean;
    onRetry?: () => void;
}) => {
    const [copied, setCopied] = useState(false);

    if (message.role === 'user') {
        return (
            <div
                className="flex justify-end"
                data-testid="assistant-user-message"
            >
                <div className="max-w-[85%] rounded-md border border-sidebar-border bg-secondary px-4 py-2.5 text-sm break-words whitespace-pre-wrap md:max-w-[75%]">
                    {message.text}
                </div>
            </div>
        );
    }

    const streaming = message.status === 'streaming';
    const waiting = streaming && message.text === '';

    const copy = async () => {
        await navigator.clipboard?.writeText(message.text);
        setCopied(true);
        window.setTimeout(() => setCopied(false), 1500);
    };

    return (
        <div className="flex gap-3" data-testid="assistant-reply">
            <span
                className="flex size-8 shrink-0 items-center justify-center rounded-md bg-primary text-primary-foreground"
                aria-hidden
            >
                <Sparkles className="size-4" />
            </span>

            <div className="min-w-0 flex-1 pt-1">
                {message.tools && message.tools.length > 0 ? (
                    <ul
                        className="mb-3 flex flex-wrap gap-1.5"
                        aria-label="Lookups"
                    >
                        {message.tools.map((tool) => (
                            <li
                                key={tool.label}
                                className="inline-flex items-center gap-1.5 rounded-md border border-sidebar-border px-2 py-1 text-xs text-secondary-foreground"
                            >
                                {streaming ? (
                                    <Search
                                        className="size-3 animate-pulse"
                                        aria-hidden
                                    />
                                ) : (
                                    <Check className="size-3" aria-hidden />
                                )}
                                {tool.label}
                            </li>
                        ))}
                    </ul>
                ) : null}

                {waiting ? <ThinkingDots /> : <Markdown text={message.text} />}

                {message.status === 'stopped' ? (
                    <p className="mt-2 text-xs text-secondary-foreground italic">
                        You stopped this reply.
                    </p>
                ) : null}
                {message.status === 'failed' ? (
                    <p className="mt-2 text-sm text-destructive-foreground">
                        The assistant couldn’t answer just now. Try again in a
                        moment.
                    </p>
                ) : null}

                {!streaming &&
                message.status !== 'failed' &&
                message.sources?.some(
                    (source) => source.kind === 'quotation',
                ) ? (
                    <div className="mt-3 space-y-2">
                        {message.sources
                            .filter((source) => source.kind === 'quotation')
                            .map((source) => (
                                <QuotationCard
                                    key={source.title}
                                    source={source}
                                />
                            ))}
                    </div>
                ) : null}

                {!streaming &&
                message.status !== 'failed' &&
                message.sources &&
                message.sources.some(
                    (source) => source.kind !== 'quotation',
                ) ? (
                    <div className="mt-3">
                        <p className="mb-1.5 text-[0.6875rem] font-bold tracking-[0.08em] text-secondary-foreground uppercase">
                            Sources
                        </p>
                        <ul className="flex flex-wrap gap-1.5">
                            {message.sources
                                .filter((source) => source.kind !== 'quotation')
                                .map((source) => {
                                    const Icon = SOURCE_ICONS[source.kind];

                                    const content = (
                                        <>
                                            <Icon
                                                className="size-3"
                                                aria-hidden
                                            />
                                            {source.title}
                                        </>
                                    );

                                    // A link only when the reader may open the
                                    // page; otherwise just where it came from.
                                    return (
                                        <li key={source.title}>
                                            {source.href ? (
                                                <Link
                                                    href={source.href}
                                                    className="inline-flex items-center gap-1.5 rounded-md bg-secondary px-2 py-1 text-xs underline-offset-2 hover:underline"
                                                >
                                                    {content}
                                                </Link>
                                            ) : (
                                                <span className="inline-flex items-center gap-1.5 rounded-md bg-secondary px-2 py-1 text-xs text-secondary-foreground">
                                                    {content}
                                                </span>
                                            )}
                                        </li>
                                    );
                                })}
                        </ul>
                    </div>
                ) : null}

                {!streaming ? (
                    <div className="mt-2 -ml-2 flex items-center gap-0.5">
                        <ActionButton
                            label={copied ? 'Copied' : 'Copy'}
                            onClick={copy}
                        >
                            {copied ? (
                                <Check className="size-4" aria-hidden />
                            ) : (
                                <Copy className="size-4" aria-hidden />
                            )}
                        </ActionButton>
                        {isLast && onRetry ? (
                            <ActionButton label="Retry" onClick={onRetry}>
                                <RotateCcw className="size-4" aria-hidden />
                            </ActionButton>
                        ) : null}
                    </div>
                ) : null}
            </div>
        </div>
    );
};

export default AssistantMessage;
