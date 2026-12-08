/* oxlint-disable typescript/no-floating-promises -- node:test registers each test; there is nothing to await. */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { phoneInboxHeight } from '../../resources/js/lib/inbox-viewport.ts';

describe('phoneInboxHeight', () => {
    it('fills the visible screen under the top bar', () => {
        assert.equal(phoneInboxHeight(800), '744px');
    });

    it('shrinks with the keyboard open', () => {
        // 800px tall, with a 340px keyboard up.
        assert.equal(phoneInboxHeight(460), '404px');
        assert.equal(phoneInboxHeight(460.6), '405px');
    });

    it('leaves it to the CSS while the height is unknown or too small', () => {
        assert.equal(phoneInboxHeight(null), undefined);
        assert.equal(phoneInboxHeight(56), undefined);
        assert.equal(phoneInboxHeight(0), undefined);
    });
});
