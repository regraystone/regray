/* oxlint-disable typescript/no-floating-promises -- node:test registers each test; there is nothing to await. */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { parseEvents } from '../../resources/js/lib/assistant-stream.ts';

describe('reading the AI Assistant reply stream', () => {
    it('reads each complete event as its name and JSON data', () => {
        const { events, rest } = parseEvents(
            'event: delta\ndata: {"text":"Hi"}\n\nevent: done\ndata: {"status":"complete"}\n\n',
        );

        assert.deepEqual(events, [
            { event: 'delta', data: { text: 'Hi' } },
            { event: 'done', data: { status: 'complete' } },
        ]);
        assert.equal(rest, '');
    });

    it('keeps an event still arriving for the next chunk', () => {
        const first = parseEvents(
            'event: delta\ndata: {"text":"A"}\n\nevent: del',
        );
        assert.equal(first.events.length, 1);

        const second = parseEvents(`${first.rest}ta\ndata: {"text":"B"}\n\n`);
        assert.deepEqual(second.events, [
            { event: 'delta', data: { text: 'B' } },
        ]);
    });

    it('joins data split over lines and reads CRLF line ends', () => {
        const { events } = parseEvents(
            'event: note\r\ndata: one\r\ndata: two\r\n\r\n',
        );

        assert.deepEqual(events, [{ event: 'note', data: 'one\ntwo' }]);
    });
});
