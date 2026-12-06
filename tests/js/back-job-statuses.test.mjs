/* oxlint-disable typescript/no-floating-promises -- node:test registers each test; there is nothing to await. */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    backJobExtraField,
    backJobFileGroups,
    backJobTargets,
    isFutureVisit,
} from '../../resources/js/lib/back-job-rules.ts';
import {
    BACK_JOB_STATUS_GROUPS,
    BACK_JOB_STATUS_LABELS,
    isFinishedBackJob,
} from '../../resources/js/lib/back-job-statuses.ts';

describe('back job statuses', () => {
    it('labels and groups every status', () => {
        assert.deepEqual(
            Object.keys(BACK_JOB_STATUS_GROUPS).sort(),
            Object.keys(BACK_JOB_STATUS_LABELS).sort(),
        );
        assert.equal(BACK_JOB_STATUS_GROUPS.scheduled, 'scheduling');
        assert.equal(BACK_JOB_STATUS_GROUPS.declined, 'cancelled');
    });

    it('calls completed, declined and cancelled finished', () => {
        assert.equal(isFinishedBackJob('completed'), true);
        assert.equal(isFinishedBackJob('declined'), true);
        assert.equal(isFinishedBackJob('cancelled'), true);
        assert.equal(isFinishedBackJob('on_hold'), false);
    });
});

describe('backJobTargets', () => {
    it('quotes, revises, then wins or loses', () => {
        assert.deepEqual(backJobTargets('sales', null), ['quoted']);
        assert.deepEqual(backJobTargets('sales', 'revision'), [
            'revision',
            'won',
            'rejected',
        ]);
        assert.deepEqual(backJobTargets('sales', 'won'), []);
    });

    it('bills, then takes a partial or the full payment', () => {
        assert.deepEqual(backJobTargets('payment', null), ['awaiting']);
        assert.deepEqual(backJobTargets('payment', 'partial'), ['fully_paid']);
        assert.deepEqual(backJobTargets('payment', 'fully_paid'), []);
    });

    it('moves the process freely until completed', () => {
        assert.deepEqual(backJobTargets('process', null), [
            'in_progress',
            'on_hold',
            'delayed',
            'completed',
        ]);
        assert.deepEqual(backJobTargets('process', 'on_hold'), [
            'in_progress',
            'delayed',
            'completed',
        ]);
        assert.deepEqual(backJobTargets('process', 'completed'), []);
    });

    it('takes a visit only in the future', () => {
        assert.equal(isFutureVisit(2000, 1000), true);
        assert.equal(isFutureVisit(1000, 1000), false);
        assert.equal(isFutureVisit(Number.NaN, 1000), false);
    });
});

describe('backJobFileGroups and backJobExtraField', () => {
    it('asks a quote for the quotation and its total', () => {
        assert.deepEqual(
            backJobFileGroups('sales', 'revision')[0].slots.map(
                (slot) => slot.type,
            ),
            ['quotation'],
        );
        assert.equal(backJobExtraField('sales', 'quoted'), 'quotedTotal');
        assert.deepEqual(backJobFileGroups('sales', 'won'), []);
        assert.equal(backJobExtraField('sales', 'won'), null);
    });

    it('asks a bill for the statement and a payment for receipts, invoice and amount', () => {
        assert.equal(backJobExtraField('payment', 'awaiting'), 'contractTotal');
        assert.deepEqual(
            backJobFileGroups('payment', 'partial')[0].slots.map((slot) => [
                slot.type,
                slot.multiple,
            ]),
            [
                ['receipt', true],
                ['invoice', false],
            ],
        );
        assert.equal(
            backJobExtraField('payment', 'fully_paid'),
            'amountReceived',
        );
    });
});
