/* oxlint-disable typescript/no-floating-promises -- node:test registers each test; there is nothing to await. */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { activityLabel } from '../../resources/js/lib/inquiry-statuses.ts';
import { requiresCoordinator } from '../../resources/js/lib/status-rules.ts';

describe('requiresCoordinator', () => {
    it('asks for the service coordinator only when logistics closes the inquiry', () => {
        assert.equal(requiresCoordinator('process', 'completed'), true);

        for (const [track, to] of [
            ['process', 'installation'],
            ['process', 'delayed'],
            ['sales', 'won'],
            ['payment', 'fully_paid'],
        ]) {
            assert.equal(
                requiresCoordinator(track, to),
                false,
                `${track} → ${to}`,
            );
        }
    });

    it('words the coordinator entries of the activity log', () => {
        assert.equal(
            activityLabel({ track: 'coordinator', status: 'assigned' }),
            'Service coordinator assigned',
        );
        assert.equal(
            activityLabel({ track: 'coordinator', status: 'changed' }),
            'Service coordinator changed',
        );
    });
});
