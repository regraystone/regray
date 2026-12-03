/* oxlint-disable typescript/no-floating-promises -- node:test registers each test; there is nothing to await. */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    statusAgeLabel,
    statusAgeTone,
} from '../../resources/js/lib/status-age.ts';

const NOW = Date.parse('2026-12-03T12:00:00Z');
const MINUTE = 60_000;
const HOUR = 60 * MINUTE;
const DAY = 24 * HOUR;
const ago = (ms) => new Date(NOW - ms).toISOString();

describe('statusAgeLabel', () => {
    it('reads in the two largest units', () => {
        assert.equal(statusAgeLabel(ago(30_000), NOW), 'Under 1 min');
        assert.equal(statusAgeLabel(ago(10 * MINUTE), NOW), '10 min');
        assert.equal(
            statusAgeLabel(ago(3 * HOUR + 12 * MINUTE), NOW),
            '3h 12min',
        );
        assert.equal(statusAgeLabel(ago(2 * HOUR), NOW), '2h');
        assert.equal(
            statusAgeLabel(ago(DAY + 5 * HOUR + 40 * MINUTE), NOW),
            '1d 5h',
        );
        assert.equal(statusAgeLabel(ago(7 * DAY), NOW), '7d');
    });

    it('reads a time just ahead of the clock as under a minute', () => {
        assert.equal(statusAgeLabel(ago(-5 * MINUTE), NOW), 'Under 1 min');
    });
});

describe('statusAgeTone', () => {
    it('is grey under a day, amber from a day and red from a week', () => {
        assert.equal(statusAgeTone(ago(DAY - MINUTE), NOW), 'slate');
        assert.equal(statusAgeTone(ago(DAY), NOW), 'amber');
        assert.equal(statusAgeTone(ago(7 * DAY - MINUTE), NOW), 'amber');
        assert.equal(statusAgeTone(ago(7 * DAY), NOW), 'red');
    });
});
