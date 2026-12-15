/* oxlint-disable typescript/no-floating-promises -- node:test registers each test; there is nothing to await. */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    centavosFromPesos,
    convenienceFee,
} from '../../resources/js/lib/convenience-fee.ts';

const rule = (rate, fixed = 0, passOnFee = true) => ({
    method: 'gcash',
    label: 'GCash',
    rate,
    fixed,
    passOnFee,
});

describe('convenienceFee', () => {
    // The same figures as OnlinePaymentTest's dataset, which the server charges.
    it('grosses the amount up to the centavo, as the server does', () => {
        assert.deepEqual(convenienceFee(rule(0.025), 1_000_000), {
            fee: 25_642,
            total: 1_025_642,
        });
        assert.deepEqual(convenienceFee(rule(0.02), 1_000_000), {
            fee: 20_409,
            total: 1_020_409,
        });
        assert.deepEqual(convenienceFee(rule(0.015), 1_000_000), {
            fee: 15_229,
            total: 1_015_229,
        });
        assert.deepEqual(convenienceFee(rule(0.035, 1500), 1_000_000), {
            fee: 37_824,
            total: 1_037_824,
        });
    });

    it('charges the amount alone when the fee is not passed on', () => {
        assert.deepEqual(convenienceFee(rule(0.035, 1500, false), 1_000_000), {
            fee: 0,
            total: 1_000_000,
        });
    });
});

describe('centavosFromPesos', () => {
    it('reads pesos with commas and up to two decimals', () => {
        assert.equal(centavosFromPesos('1,234.5'), 123_450);
        assert.equal(centavosFromPesos('20000'), 2_000_000);
        assert.equal(centavosFromPesos('0.07'), 7);
    });

    it('refuses anything else', () => {
        assert.equal(centavosFromPesos(''), null);
        assert.equal(centavosFromPesos('12.345'), null);
        assert.equal(centavosFromPesos('-5'), null);
        assert.equal(centavosFromPesos('abc'), null);
    });
});
