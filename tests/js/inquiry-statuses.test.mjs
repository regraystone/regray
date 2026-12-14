/* oxlint-disable typescript/no-floating-promises -- node:test registers each test; there is nothing to await. */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    activityLabel,
    documentGroupLabel,
    startedStatuses,
    statusLabel,
    statusTone,
    statusTreatment,
} from '../../resources/js/lib/inquiry-statuses.ts';
import {
    LEAD_STATUSES,
    leadStatusLabel,
    leadTallyLabel,
    leadTallyParts,
} from '../../resources/js/lib/lead-statuses.ts';
import {
    allowedTargets,
    approverChoice,
    isQuoteMove,
} from '../../resources/js/lib/status-rules.ts';

describe('statusTreatment', () => {
    it('draws a positive or reached state solid', () => {
        for (const status of [
            'won',
            'quoted',
            'closed',
            'fully_paid',
            'measure',
            'production',
            'installation',
            'completed',
        ]) {
            assert.equal(statusTreatment(status), 'solid', status);
        }
    });

    it('outlines a state that is still open', () => {
        for (const status of [
            'pending',
            'negotiation',
            'order_received',
            'awaiting',
        ]) {
            assert.equal(statusTreatment(status), 'outline', status);
        }
    });

    it('mutes a state that stopped', () => {
        for (const status of [
            'cancelled',
            'rejected',
            'lost',
            'on_hold',
            'delayed',
        ]) {
            assert.equal(statusTreatment(status), 'secondary', status);
        }
    });
});

describe('statusLabel', () => {
    it('reads a value in its own group', () => {
        assert.equal(statusLabel('inquiry', 'quality_check'), 'Quality check');
        assert.equal(statusLabel('sales', 'on_hold'), 'On hold');
        assert.equal(statusLabel('payment', 'fully_paid'), 'Fully paid');
        assert.equal(statusLabel('process', 'completed'), 'Completed');
    });
});

describe('startedStatuses', () => {
    it('leaves out a null payment, sales or logistics status, so it renders no badge', () => {
        assert.deepEqual(
            startedStatuses([
                { group: 'inquiry', status: 'pending' },
                { group: 'sales', status: null },
                { group: 'process', status: null },
                { group: 'payment', status: null },
            ]),
            [{ group: 'inquiry', status: 'pending' }],
        );
    });

    it('keeps every status once its stage has started, in the order given', () => {
        const entries = [
            { group: 'inquiry', status: 'production' },
            { group: 'sales', status: 'quoted' },
            { group: 'process', status: 'production' },
            { group: 'payment', status: 'partial' },
        ];

        assert.deepEqual(startedStatuses(entries), entries);
    });

    it('never puts a placeholder such as pending in place of a stage not started', () => {
        const shown = startedStatuses([
            { group: 'sales', status: null },
            { group: 'payment', status: null },
        ]);

        assert.equal(shown.length, 0);
    });
});

describe('activityLabel', () => {
    it("says what happened in the client's words, without naming a team", () => {
        assert.equal(
            activityLabel({ track: 'sales', status: 'negotiation' }),
            'In discussion',
        );
        assert.equal(
            activityLabel({ track: 'sales', status: 'quoted' }),
            'Quotation sent',
        );
        assert.equal(
            activityLabel({ track: 'sales', status: 'won' }),
            'Quote approved',
        );
        assert.equal(
            activityLabel({ track: 'payment', status: 'partial' }),
            'Partially paid',
        );
        assert.equal(
            activityLabel({ track: 'process', status: 'production' }),
            'In production',
        );
        assert.equal(
            activityLabel({ track: 'sales', status: 'rejected' }),
            'Cancelled',
        );
        // An inquiry cancelled with its lost lead: the client hears only that.
        assert.equal(
            activityLabel({ track: 'inquiry', status: 'cancelled' }),
            'Cancelled',
        );
    });
});

describe('documentGroupLabel', () => {
    it('names a quotation by its revision and a receipt as a payment receipt', () => {
        assert.equal(documentGroupLabel('quoted', 2), 'Quotation · Rev 2');
        assert.equal(documentGroupLabel('awaiting', null), 'Billing statement');
        assert.equal(documentGroupLabel('partial', null), 'Partial payment');
        assert.equal(documentGroupLabel('fully_paid', null), 'Full payment');
        assert.equal(documentGroupLabel('for_refund', null), 'Refund request');
        assert.equal(
            documentGroupLabel('partially_refunded', null),
            'Refund settled',
        );
        assert.equal(documentGroupLabel('refunded', null), 'Refund settled');
        assert.equal(documentGroupLabel(null, null), 'Documents');
    });

    it('names the job order, with the win or on its own', () => {
        assert.equal(documentGroupLabel('won', null), 'Job order');
        assert.equal(documentGroupLabel('order_received', null), 'Job order');
    });
});

describe('lead statuses', () => {
    it('labels each lead status and lists the Leads tabs in order', () => {
        assert.deepEqual(LEAD_STATUSES, ['idle', 'won', 'lost']);
        assert.equal(leadStatusLabel('idle'), 'Idle');
        assert.equal(leadStatusLabel('won'), 'Won');
        assert.equal(leadStatusLabel('lost'), 'Lost');
    });

    it('draws a lead badge like the inquiry badges: won solid, idle outlined, lost stopped', () => {
        assert.equal(statusTreatment('won'), 'solid');
        assert.equal(statusTreatment('idle'), 'outline');
        assert.equal(statusTreatment('lost'), 'secondary');
    });

    it('shows a lead with one inquiry (or none) as that one status', () => {
        assert.equal(leadTallyLabel({ won: 0, lost: 1, idle: 0 }), 'Lost');
        assert.equal(leadTallyLabel({ won: 1, lost: 0, idle: 0 }), 'Won');
        assert.equal(leadTallyLabel({ won: 0, lost: 0, idle: 0 }), 'Idle');
    });

    it('tallies several inquiries, won first, leaving out the decisions at zero', () => {
        assert.equal(
            leadTallyLabel({ won: 2, lost: 1, idle: 1 }),
            'Won 2 · Lost 1 · Idle 1',
        );
        assert.deepEqual(leadTallyParts({ won: 0, lost: 1, idle: 1 }), [
            { status: 'lost', count: 1 },
            { status: 'idle', count: 1 },
        ]);
    });
});

describe('statusTone', () => {
    it('gives every inquiry and payment status a colour of its own kind', () => {
        assert.equal(statusTone('pending'), 'slate');
        assert.equal(statusTone('quoted'), 'violet');
        assert.equal(statusTone('order_received'), 'sky');
        assert.equal(statusTone('cancelled'), 'red');
        assert.equal(statusTone('closed'), 'green');
        assert.equal(statusTone('awaiting'), 'amber');
        assert.equal(statusTone('fully_paid'), 'green');
    });

    it('labels the payment badge "Awaiting", not "Awaiting payment"', () => {
        assert.equal(statusLabel('payment', 'awaiting'), 'Awaiting');
    });
});

describe('a quotation awaiting the owner', () => {
    it('offers no quote, revision or win until the owner decides, as the server does', () => {
        const free = allowedTargets('sales', 'quoted', true);
        const waiting = allowedTargets(
            'sales',
            'quoted',
            true,
            null,
            true,
            true,
        );

        assert.ok(free.includes('won') && free.includes('revision'));
        assert.ok(!waiting.includes('won'));
        assert.ok(!waiting.includes('revision'));
        assert.ok(!waiting.includes('quoted'));
        assert.ok(waiting.includes('rejected'));
    });

    it('names each step of the approval in the staff activity log', () => {
        assert.equal(
            activityLabel({ track: 'quotation', status: 'submitted' }),
            'Quotation submitted for approval',
        );
        assert.equal(
            activityLabel({ track: 'quotation', status: 'rejected' }),
            'Quotation rejected by the owner',
        );
    });
});

describe('the owner a quotation asks', () => {
    it('asks for one on a quote or revision only', () => {
        assert.ok(isQuoteMove('sales', 'quoted'));
        assert.ok(isQuoteMove('sales', 'revision'));
        assert.ok(!isQuoteMove('sales', 'won'));
        assert.ok(!isQuoteMove('payment', 'awaiting'));
    });

    it('offers the owners as the server sends them, and asks no one when it sends none', () => {
        assert.equal(approverChoice(null), null);
        const choice = approverChoice([{ id: 7, name: 'Olive Owner' }]);

        assert.equal(choice.field, 'approverId');
        assert.deepEqual(choice.options, [
            { value: '7', label: 'Olive Owner' },
        ]);
        assert.equal(choice.initial, null);
    });

    it('starts on the owner on the quotation letter', () => {
        const choice = approverChoice(
            [
                { id: 7, name: 'Olive Owner' },
                { id: 9, name: 'Bea Owner' },
            ],
            9,
        );

        assert.equal(choice.initial, '9');
        assert.equal(
            choice.hint,
            'The owner on its quotation letter, by default.',
        );
    });
});
