/*
 * The convenience fee for paying an amount the client types, shown in the pay
 * dialog before they pay. The same formula as App\Services\Payments\
 * ConvenienceFee, which works out what is actually charged. Pure, with no
 * imports, for tests/js. Amounts are whole centavos.
 */

export type FeeRule = {
    method: 'card' | 'gcash' | 'paymaya' | 'qrph';
    label: string;
    /** PayMongo's rate, as a fraction. */
    rate: number;
    /** PayMongo's fixed amount, in centavos. */
    fixed: number;
    passOnFee: boolean;
};

export type FeeFigures = { fee: number; total: number };

/**
 * What is charged for `amount`: grossed up so what is left after PayMongo's
 * cut is the amount, rounded up to the centavo; the amount alone when the
 * fee is not passed on.
 */
export const convenienceFee = (rule: FeeRule, amount: number): FeeFigures => {
    if (!rule.passOnFee) {
        return { fee: 0, total: amount };
    }

    // Rounded to a millionth of a centavo first, as the server does, so float noise never adds one.
    const total = Math.ceil(
        Number(((amount + rule.fixed) / (1 - rule.rate)).toFixed(6)),
    );

    return { fee: total - amount, total };
};

/** Pesos typed as "1,234.5" into whole centavos, or null when it is not an amount. */
export const centavosFromPesos = (typed: string): number | null => {
    const cleaned = typed.replaceAll(',', '').trim();

    if (!/^\d+(\.\d{1,2})?$/.test(cleaned)) {
        return null;
    }

    return Math.round(Number(cleaned) * 100);
};

const PESO_FORMAT = new Intl.NumberFormat('en-PH', {
    style: 'currency',
    currency: 'PHP',
});

/** "₱1,250.00", from centavos. */
export const formatCentavos = (centavos: number): string =>
    PESO_FORMAT.format(centavos / 100);
