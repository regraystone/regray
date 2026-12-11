import { ArrowUp, Square } from 'lucide-react';
import { useEffect, useRef, useState, type KeyboardEvent } from 'react';
import { cn } from '@/lib/utils';

const MAX_HEIGHT_PX = 220;

/**
 * Where the reader writes to the assistant. Enter sends and Shift+Enter starts
 * a new line; the box grows with what is written, up to a point. While a reply
 * is arriving, Send becomes Stop.
 */
const ChatComposer = ({
    onSend,
    onStop,
    isStreaming,
    disabled = false,
    disclaimer,
    maxLength,
    autoFocus = false,
}: {
    onSend: (text: string) => void;
    onStop: () => void;
    isStreaming: boolean;
    disabled?: boolean;
    /** The line under the box, from the AI Settings. */
    disclaimer?: string;
    /** The longest message the server takes. */
    maxLength?: number;
    autoFocus?: boolean;
}) => {
    const [text, setText] = useState('');
    const textareaRef = useRef<HTMLTextAreaElement>(null);
    const canSend = text.trim() !== '' && !isStreaming && !disabled;

    // Grow with the text, then scroll inside.
    useEffect(() => {
        const box = textareaRef.current;

        if (!box) {
            return;
        }

        box.style.height = 'auto';
        box.style.height = `${Math.min(box.scrollHeight, MAX_HEIGHT_PX)}px`;
    }, [text]);

    useEffect(() => {
        if (autoFocus) {
            textareaRef.current?.focus();
        }
    }, [autoFocus]);

    const send = () => {
        if (!canSend) {
            return;
        }

        onSend(text.trim());
        setText('');
    };

    const onKeyDown = (event: KeyboardEvent<HTMLTextAreaElement>) => {
        if (
            event.key === 'Enter' &&
            !event.shiftKey &&
            !event.nativeEvent.isComposing
        ) {
            event.preventDefault();
            send();
        }
    };

    return (
        <div className="mx-auto w-full max-w-3xl">
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    send();
                }}
                className="flex items-end gap-2 rounded-md border border-border bg-background p-2 shadow-xs transition-[box-shadow,border-color] focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50"
            >
                <textarea
                    ref={textareaRef}
                    value={text}
                    onChange={(event) => setText(event.target.value)}
                    onKeyDown={onKeyDown}
                    rows={1}
                    disabled={disabled}
                    maxLength={maxLength}
                    placeholder="Ask about sales, projects, collections, schedules or backlog…"
                    aria-label="Message the AI Assistant"
                    className="max-h-[220px] min-h-9 flex-1 resize-none bg-transparent px-2 py-2 text-base outline-none placeholder:text-muted-foreground disabled:opacity-50 md:text-sm"
                    data-testid="assistant-composer"
                />

                {isStreaming ? (
                    <button
                        type="button"
                        onClick={onStop}
                        className="flex size-9 shrink-0 items-center justify-center rounded-md border border-primary bg-background text-foreground hover:bg-secondary"
                        aria-label="Stop the reply"
                        data-testid="assistant-stop"
                    >
                        <Square className="size-3.5 fill-current" aria-hidden />
                    </button>
                ) : (
                    <button
                        type="submit"
                        disabled={!canSend}
                        className={cn(
                            'flex size-9 shrink-0 items-center justify-center rounded-md bg-primary text-primary-foreground transition-opacity',
                            !canSend && 'opacity-30',
                        )}
                        aria-label="Send"
                        data-testid="assistant-send"
                    >
                        <ArrowUp className="size-4" aria-hidden />
                    </button>
                )}
            </form>
            {disclaimer ? (
                <p className="mt-2 px-2 text-center text-[0.6875rem] text-secondary-foreground">
                    {disclaimer}
                </p>
            ) : null}
        </div>
    );
};

export default ChatComposer;
