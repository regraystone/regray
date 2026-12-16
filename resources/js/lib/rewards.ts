/*
 * Regray Rewards, in Sir Mark's words: the tiers, benefits, rewards and terms
 * both Rewards pages show (the public one and the client's own). The tiers
 * mirror App\Enums\RewardTier, the rewards App\Enums\RewardKind.
 */

export type RewardTierName = 'silver' | 'gold' | 'platinum' | 'black';

export type RewardTier = {
    tier: RewardTierName;
    label: string;
    /** The lifetime purchases that reach it, in plain words. */
    range: string;
    /** What it earns back, as "1.5%". */
    rate: string;
    /** The swatch's stone, drawn in CSS so it needs no picture. */
    swatch: string;
};

export const REWARD_TIERS: RewardTier[] = [
    {
        tier: 'silver',
        label: 'Silver',
        range: 'Below ₱1M lifetime purchases',
        rate: '1%',
        swatch: 'linear-gradient(135deg, #f1f0ee 0%, #d9d7d3 45%, #eceae6 60%, #c9c6c1 100%)',
    },
    {
        tier: 'gold',
        label: 'Gold',
        range: '₱1M to below ₱5M',
        rate: '1.5%',
        swatch: 'linear-gradient(135deg, #efe2c8 0%, #d6b98a 45%, #ead7b2 62%, #bf9a62 100%)',
    },
    {
        tier: 'platinum',
        label: 'Platinum',
        range: '₱5M to below ₱10M',
        rate: '2%',
        swatch: 'linear-gradient(135deg, #e3e4e6 0%, #a9abb0 42%, #d2d3d6 60%, #8d8f95 100%)',
    },
    {
        tier: 'black',
        label: 'Black',
        range: '₱10M and above',
        rate: '3%',
        swatch: 'linear-gradient(135deg, #3a3835 0%, #121110 45%, #2b2926 62%, #050505 100%)',
    },
];

export const tierOf = (tier: RewardTierName): RewardTier =>
    REWARD_TIERS.find((item) => item.tier === tier) ?? REWARD_TIERS[0];

export type RewardBenefitIcon =
    | 'rewards'
    | 'promotions'
    | 'storage'
    | 'cross-brand'
    | 'price-validity'
    | 'maintenance-discount'
    | 'maintenance'
    | 'warranty';

export type RewardBenefit = {
    key: RewardBenefitIcon;
    label: string;
    /** From which tier up it is given. */
    from: RewardTierName;
};

/** Sir Mark's proposed benefits, each from the tier that first has it. */
export const REWARD_BENEFITS: RewardBenefit[] = [
    { key: 'rewards', label: 'Loyalty rewards', from: 'silver' },
    { key: 'promotions', label: 'Member-exclusive promotions', from: 'silver' },
    { key: 'storage', label: 'Complimentary storage', from: 'silver' },
    { key: 'cross-brand', label: 'Cross-brand discounts', from: 'gold' },
    { key: 'price-validity', label: 'Extended price validity', from: 'gold' },
    {
        key: 'maintenance-discount',
        label: 'Lifetime maintenance discounts',
        from: 'platinum',
    },
    { key: 'maintenance', label: 'Complimentary maintenance', from: 'black' },
    {
        key: 'warranty',
        label: 'Free additional 2-year warranty',
        from: 'black',
    },
];

const TIER_ORDER: RewardTierName[] = ['silver', 'gold', 'platinum', 'black'];

/** Whether a member of `tier` has `benefit`. */
export const hasBenefit = (tier: RewardTierName, benefit: RewardBenefit) =>
    TIER_ORDER.indexOf(tier) >= TIER_ORDER.indexOf(benefit.from);

/** "For all members", "From Gold and above", "For Black members". */
export const benefitAudience = (benefit: RewardBenefit): string => {
    if (benefit.from === 'silver') {
        return 'For all members';
    }

    if (benefit.from === 'black') {
        return 'For Black members';
    }

    return `From ${tierOf(benefit.from).label} and above`;
};

export type RewardKindName =
    | 'product_credit'
    | 'product_discount'
    | 'delivery_credit'
    | 'installation_credit'
    | 'furniture_accessories';

export const REWARD_KINDS: { kind: RewardKindName; label: string }[] = [
    { kind: 'product_credit', label: 'Product credits' },
    { kind: 'product_discount', label: 'Product discounts' },
    { kind: 'delivery_credit', label: 'Delivery credits' },
    { kind: 'installation_credit', label: 'Installation credits' },
    { kind: 'furniture_accessories', label: 'Furniture and home accessories' },
];

/** The redemption table: what so many points are worth. */
export const REDEMPTION_VALUES = [
    1_000, 10_000, 50_000, 100_000, 500_000, 1_000_000,
];

/** What one point is worth, in centavos (₱0.25). */
export const POINT_CENTAVOS = 25;

export const REWARD_TERMS = [
    'Every ₱25 spent earns 1 base point, and your membership tier multiplies it: Silver earns 1%, Gold 1.5%, Platinum 2% and Black 3% back in points.',
    '1 point is worth ₱0.25 when you redeem it.',
    'Points are credited once a project is fully paid.',
    'Points never expire.',
    'Points cannot be transferred, and cannot be exchanged for cash.',
    'Your membership upgrades on its own as your lifetime purchases grow, and never resets. Redeeming points does not affect it.',
    'If a project is refunded, in full or in part, the points it earned are taken back and it no longer counts toward your lifetime purchases.',
    'Storage duration, maintenance coverage, cross-brand discounts and extended price validity are subject to final approval.',
];

const COUNT = new Intl.NumberFormat('en-PH');

const PESO = new Intl.NumberFormat('en-PH', {
    style: 'currency',
    currency: 'PHP',
    maximumFractionDigits: 0,
});

/** "100,000". */
export const formatPoints = (points: number): string => COUNT.format(points);

/** "₱25,000", from centavos; centavos are shown only when there are some. */
export const formatPesoCentavos = (centavos: number): string =>
    centavos % 100 === 0
        ? PESO.format(centavos / 100)
        : new Intl.NumberFormat('en-PH', {
              style: 'currency',
              currency: 'PHP',
          }).format(centavos / 100);

/** What `points` are worth, as "₱25,000". */
export const pointsValue = (points: number): string =>
    formatPesoCentavos(points * POINT_CENTAVOS);
