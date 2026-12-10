import { store as sendMessage } from '@/routes/assistant/messages';
import type { AssistantAvailability, AssistantSource } from '@/types/assistant';
import { parseEvents } from './assistant-stream';
import { TOO_MANY_REQUESTS, tooManyRequestsMessage } from './rate-limit';
import { readXsrfToken } from './xsrf';

/** What the reply stream tells the chat page, in order (AssistantChatService::reply()). */
export type AssistantStreamEvent =
    | { type: 'conversation'; id: number; title: string; replyId: number }
    | { type: 'tool'; label: string }
    | { type: 'delta'; text: string }
    | { type: 'sources'; sources: AssistantSource[] }
    | { type: 'done'; status: string }
    | { type: 'error'; message: string };

/**
 * A message the server would not take: the assistant is not set up, turned
 * off or out of today's messages (`availability`), or the reader is sending
 * too fast.
 */
export class AssistantRequestError extends Error {
    constructor(
        public readonly status: number,
        message: string,
        public readonly availability: AssistantAvailability | null = null,
    ) {
        super(message);
    }
}

/**
 * Send `text` to the assistant, in `conversationId` or a new chat, and read
 * the reply as it streams, one event at a time. Aborting `signal` stops the
 * reply; the server keeps what had arrived.
 */
export const sendAssistantMessage = async ({
    text,
    conversationId,
    signal,
    onEvent,
}: {
    text: string;
    conversationId: number | null;
    signal: AbortSignal;
    onEvent: (event: AssistantStreamEvent) => void;
}): Promise<void> => {
    const response = await fetch(sendMessage.url(), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'text/event-stream, application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': readXsrfToken(),
        },
        body: JSON.stringify({ text, conversation_id: conversationId }),
        signal,
    });

    if (!response.ok || response.body === null) {
        const body = (await response.json().catch(() => ({}))) as {
            message?: string;
            availability?: AssistantAvailability;
        };

        if (
            response.status === TOO_MANY_REQUESTS &&
            body.availability === undefined
        ) {
            throw new AssistantRequestError(
                response.status,
                tooManyRequestsMessage(response.headers.get('Retry-After')),
            );
        }

        throw new AssistantRequestError(
            response.status,
            body.message ??
                'The assistant couldn’t answer just now. Try again in a moment.',
            body.availability ?? null,
        );
    }

    const reader = response.body.getReader();
    const decoder = new TextDecoder();
    let buffer = '';

    for (;;) {
        const { done, value } = await reader.read();

        if (done) {
            break;
        }

        buffer += decoder.decode(value, { stream: true });
        const { events, rest } = parseEvents(buffer);
        buffer = rest;

        for (const { event, data } of events) {
            onEvent({
                type: event,
                ...(data as object),
            } as AssistantStreamEvent);
        }
    }
};
