/* oxlint-disable typescript/no-floating-promises -- node:test registers each test; there is nothing to await. */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    fromDecimal,
    getIn,
    moveAt,
    removeAt,
    setIn,
    toDecimal,
} from '../../resources/js/lib/quotation-letter-paths.ts';

const letter = () => ({
    to_name: 'Brie Reyes',
    prepared_by: [],
    areas: [
        {
            name: 'KITCHEN',
            items: [
                { description: 'White Panda', unit_price: null },
                { description: 'Installation', unit_price: '25000.00' },
            ],
        },
    ],
});

describe('quotation letter paths', () => {
    it('reads a value by its path', () => {
        assert.equal(getIn(letter(), 'areas.0.items.1.unit_price'), '25000.00');
        assert.equal(getIn(letter(), 'areas.3.name'), undefined);
    });

    it('sets a value by its path without changing the letter it was given', () => {
        const before = letter();
        const after = setIn(before, 'areas.0.items.0.unit_price', '200000');

        assert.equal(after.areas[0].items[0].unit_price, '200000');
        assert.equal(before.areas[0].items[0].unit_price, null);
        assert.equal(after.areas[0].items[1], before.areas[0].items[1]);
    });

    it('fills a list up to the index it is given', () => {
        assert.deepEqual(
            setIn(letter(), 'prepared_by.1', 'Rowell').prepared_by,
            ['', 'Rowell'],
        );
    });

    it('moves and removes entries', () => {
        assert.deepEqual(moveAt(['a', 'b', 'c'], 0, 1), ['b', 'a', 'c']);
        assert.deepEqual(moveAt(['a', 'b'], 0, -1), ['a', 'b']);
        assert.deepEqual(removeAt(['a', 'b', 'c'], 1), ['a', 'c']);
    });

    it('reads typed money as the server takes it', () => {
        assert.equal(toDecimal('₱200,000.50'), '200000.50');
        assert.equal(toDecimal('  '), null);
        assert.equal(fromDecimal('200000.00'), '200000');
        assert.equal(fromDecimal('2.50'), '2.5');
        assert.equal(fromDecimal(null), '');
    });
});
