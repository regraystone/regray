/* oxlint-disable typescript/no-floating-promises -- node:test registers each test; there is nothing to await. */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    passwordHint,
    passwordHintState,
} from '../../resources/js/lib/password-rules.ts';

const STRONG = 'Granite-Slab-2026';

describe('passwordHintState', () => {
    it('stays grey until a password is typed', () => {
        assert.deepEqual(passwordHintState('', ''), {
            rules: 'idle',
            match: 'idle',
        });
    });

    it('turns the rules red while one is missed and green once all are met', () => {
        assert.equal(passwordHintState('short', '').rules, 'unmet');
        assert.equal(passwordHintState('granite-slab-2026', '').rules, 'unmet');
        assert.equal(passwordHintState('Granite-Slab-Two', '').rules, 'unmet');
        assert.equal(passwordHintState(STRONG, '').rules, 'met');
    });

    it('says the passwords differ only once the confirmation is typed', () => {
        assert.equal(passwordHintState(STRONG, '').match, 'idle');
        assert.equal(passwordHintState(STRONG, 'Granite').match, 'mismatch');
        assert.equal(passwordHintState(STRONG, STRONG).match, 'match');
    });
});

describe('passwordHint', () => {
    const RULES = 'Use 12+ characters, mixed case, a number and a symbol.';
    const MISMATCH = "Passwords don't match";

    it('is one line: the rules until they are met', () => {
        assert.deepEqual(passwordHint('', ''), {
            message: RULES,
            tone: 'idle',
        });
        assert.deepEqual(passwordHint('short', 'other'), {
            message: RULES,
            tone: 'unmet',
        });
        assert.deepEqual(passwordHint(STRONG, STRONG), {
            message: RULES,
            tone: 'met',
        });
    });

    it('says the passwords differ in red once the rules are met', () => {
        assert.deepEqual(passwordHint(STRONG, 'Granite'), {
            message: MISMATCH,
            tone: 'unmet',
        });
    });

    it('leaves the mismatch to the confirmation field when it already says so', () => {
        assert.deepEqual(passwordHint(STRONG, 'Granite', true), {
            message: RULES,
            tone: 'met',
        });
    });
});
