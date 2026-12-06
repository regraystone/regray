/* oxlint-disable typescript/no-floating-promises -- node:test registers each test; there is nothing to await. */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    groupActivityLabel,
    lastSeenLabel,
} from '../../resources/js/lib/last-seen.ts';

const ZONE = 'Asia/Manila';
// 2026-11-30 4:00 PM in Manila.
const NOW = Date.parse('2026-11-30T16:00:00+08:00');
const at = (local) => `${local}+08:00`;

describe('lastSeenLabel', () => {
    it('says nothing for someone not seen yet', () => {
        assert.equal(lastSeenLabel(null, NOW, ZONE), null);
    });

    it('is Active now within two minutes', () => {
        assert.equal(
            lastSeenLabel(at('2026-11-30T15:59:00'), NOW, ZONE),
            'Active now',
        );
        assert.equal(
            lastSeenLabel(at('2026-11-30T16:00:00'), NOW, ZONE),
            'Active now',
        );
    });

    it('counts minutes within the hour', () => {
        assert.equal(
            lastSeenLabel(at('2026-11-30T15:50:00'), NOW, ZONE),
            'Active 10 min ago',
        );
        assert.equal(
            lastSeenLabel(at('2026-11-30T15:01:00'), NOW, ZONE),
            'Active 59 min ago',
        );
    });

    it('gives the time for earlier today and yesterday', () => {
        assert.equal(
            lastSeenLabel(at('2026-11-30T09:05:00'), NOW, ZONE),
            'Active today at 9:05 AM',
        );
        assert.equal(
            lastSeenLabel(at('2026-11-29T21:30:00'), NOW, ZONE),
            'Active yesterday at 9:30 PM',
        );
    });

    it('gives the date before that, with the year once it is another year', () => {
        assert.equal(
            lastSeenLabel(at('2026-11-28T10:00:00'), NOW, ZONE),
            'Active Nov 28',
        );
        assert.equal(
            lastSeenLabel(at('2025-12-31T10:00:00'), NOW, ZONE),
            'Active Dec 31, 2025',
        );
    });

    it('reads the day in the reader’s time zone', () => {
        // 11:30 PM on the 29th in Manila is 3:30 PM on the 29th in UTC, where
        // it would still be yesterday; the label reads Manila's own day.
        assert.equal(
            lastSeenLabel(at('2026-11-29T23:30:00'), NOW, ZONE),
            'Active yesterday at 11:30 PM',
        );
    });
});

describe('groupActivityLabel', () => {
    it('says nothing when none of the others has been seen', () => {
        assert.equal(groupActivityLabel([], NOW, ZONE), null);
    });

    it('counts the others active now', () => {
        assert.equal(
            groupActivityLabel(
                [
                    at('2026-11-30T16:00:00'),
                    at('2026-11-30T15:59:30'),
                    at('2026-11-30T15:59:00'),
                    at('2026-11-30T15:30:00'),
                ],
                NOW,
                ZONE,
            ),
            '3 active now',
        );
        assert.equal(
            groupActivityLabel(
                [at('2026-11-30T15:59:00'), at('2026-11-29T10:00:00')],
                NOW,
                ZONE,
            ),
            '1 active now',
        );
    });

    it('says when the latest of them was active, once none is', () => {
        assert.equal(
            groupActivityLabel(
                [
                    at('2026-11-30T09:00:00'),
                    at('2026-11-30T15:50:00'),
                    at('2026-11-28T10:00:00'),
                ],
                NOW,
                ZONE,
            ),
            'Active 10 min ago',
        );
        assert.equal(
            groupActivityLabel([at('2026-11-29T21:30:00')], NOW, ZONE),
            'Active yesterday at 9:30 PM',
        );
    });
});
