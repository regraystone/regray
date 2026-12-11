/**
 * Reading and changing one value of a quotation letter by its path, as the
 * PDF's fields name them ("areas.0.items.1.unit_price"), without changing
 * the letter it is given. No imports, so node:test can load it.
 */

type Tree = Record<string, unknown> | unknown[];

const isTree = (value: unknown): value is Tree =>
    typeof value === 'object' && value !== null;

/** The value at `path`, or undefined. */
export const getIn = (target: unknown, path: string): unknown =>
    path
        .split('.')
        .reduce<unknown>(
            (value, key) =>
                isTree(value)
                    ? (value as Record<string, unknown>)[key]
                    : undefined,
            target,
        );

/**
 * A copy of `target` with `value` at `path`. A list given an index past its
 * end is filled up to it with '' (the By: lines: the technical person's line
 * can be filled before the sales person's).
 */
export const setIn = <T>(target: T, path: string, value: unknown): T => {
    const [head, ...rest] = path.split('.');
    const inner = (current: unknown) =>
        rest.length === 0 ? value : setIn(current, rest.join('.'), value);

    if (Array.isArray(target)) {
        const index = Number(head);
        const copy: unknown[] = [...target];

        while (copy.length < index) {
            copy.push('');
        }

        copy[index] = inner(copy[index]);

        return copy as T;
    }

    const record = (isTree(target) ? target : {}) as Record<string, unknown>;

    return { ...record, [head]: inner(record[head]) } as T;
};

/** `list` with entry `index` moved by `step` (−1 up, 1 down); unchanged at either end. */
export const moveAt = <T>(list: T[], index: number, step: number): T[] => {
    const target = index + step;

    if (
        target < 0 ||
        target >= list.length ||
        index < 0 ||
        index >= list.length
    ) {
        return list;
    }

    const copy = [...list];
    [copy[index], copy[target]] = [copy[target], copy[index]];

    return copy;
};

/** `list` without entry `index`. */
export const removeAt = <T>(list: T[], index: number): T[] =>
    list.filter((_, i) => i !== index);

/**
 * What is typed into a money or quantity field, as the server takes it:
 * "₱200,000" → "200000", blank → null, anything else as typed (for the
 * server to say what is wrong with it).
 */
export const toDecimal = (typed: string): string | null => {
    const cleaned = typed.replace(/[₱,\s]/g, '');

    return cleaned === '' ? null : cleaned;
};

/** A decimal for editing: "200000.00" → "200000", "2.50" → "2.5". */
export const fromDecimal = (value: string | null): string =>
    value === null
        ? ''
        : value.includes('.')
          ? value.replace(/\.?0+$/, '')
          : value;
