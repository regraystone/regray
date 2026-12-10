/*
 * Reading the AI Assistant's reply stream: server-sent events, each an
 * `event:` name and a JSON `data:` line, separated by a blank line
 * (Laravel's response()->eventStream()). Pure, with no imports, for tests/js.
 */

export type StreamEvent = { event: string; data: unknown };

/**
 * The complete events at the start of `buffer`, and what is left over: the
 * start of an event still arriving, kept for the next chunk.
 */
export const parseEvents = (
    buffer: string,
): { events: StreamEvent[]; rest: string } => {
    const normalized = buffer.replace(/\r\n?/g, '\n');
    const blocks = normalized.split('\n\n');
    const rest = blocks.pop() ?? '';
    const events: StreamEvent[] = [];

    for (const block of blocks) {
        let event = 'message';
        const data: string[] = [];

        for (const line of block.split('\n')) {
            if (line.startsWith('event:')) {
                event = line.slice(6).trim();
            } else if (line.startsWith('data:')) {
                data.push(line.slice(5).replace(/^ /, ''));
            }
        }

        if (data.length === 0) {
            continue;
        }

        const raw = data.join('\n');
        let parsed: unknown = raw;

        try {
            parsed = JSON.parse(raw);
        } catch {
            // Not JSON: keep the text as it came.
        }

        events.push({ event, data: parsed });
    }

    return { events, rest };
};
