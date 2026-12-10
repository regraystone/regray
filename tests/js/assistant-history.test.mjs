/* oxlint-disable typescript/no-floating-promises -- node:test registers each test; there is nothing to await. */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    groupHistory,
    historyGroup,
    titleFrom,
} from '../../resources/js/lib/assistant-history.ts';

const NOW = new Date('2026-12-09T15:00:00').getTime();
const at = (iso) => new Date(iso).toISOString();

describe('the AI Assistant history', () => {
    it('puts a conversation in the group its last message falls in', () => {
        assert.equal(
            historyGroup(
                { title: 'a', updatedAt: at('2026-12-09T08:00:00') },
                NOW,
            ),
            'Today',
        );
        assert.equal(
            historyGroup(
                { title: 'a', updatedAt: at('2026-12-08T23:00:00') },
                NOW,
            ),
            'Yesterday',
        );
        assert.equal(
            historyGroup(
                { title: 'a', updatedAt: at('2026-12-04T10:00:00') },
                NOW,
            ),
            'Previous 7 days',
        );
        assert.equal(
            historyGroup(
                { title: 'a', updatedAt: at('2026-11-01T10:00:00') },
                NOW,
            ),
            'Older',
        );
    });

    it('keeps a pinned conversation on top, whenever it last moved', () => {
        assert.equal(
            historyGroup(
                {
                    title: 'a',
                    pinned: true,
                    updatedAt: at('2026-01-01T10:00:00'),
                },
                NOW,
            ),
            'Pinned',
        );
    });

    it('searches titles and leaves empty groups out, newest first', () => {
        const groups = groupHistory(
            [
                {
                    title: 'Sales summary',
                    updatedAt: at('2026-12-09T08:00:00'),
                },
                { title: 'Care tips', updatedAt: at('2026-12-09T10:00:00') },
                { title: 'Old sales', updatedAt: at('2026-10-01T10:00:00') },
            ],
            NOW,
            'sales',
        );

        assert.deepEqual(
            groups.map((g) => [g.label, g.items.map((i) => i.title)]),
            [
                ['Today', ['Sales summary']],
                ['Older', ['Old sales']],
            ],
        );
    });

    it('titles a new chat after its first message, cut to a line', () => {
        assert.equal(
            titleFrom('  Summarize\n November  sales '),
            'Summarize November sales',
        );
        assert.equal(titleFrom('x'.repeat(80), 10), `${'x'.repeat(9)}…`);
    });
});
