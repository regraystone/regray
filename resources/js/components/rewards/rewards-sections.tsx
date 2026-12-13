import {
    ArrowLeftRight,
    BadgePercent,
    CalendarClock,
    Check,
    Gift,
    Hammer,
    Lock,
    Package,
    ShieldCheck,
    ShieldPlus,
    Sofa,
    Sparkles,
    Tag,
    Truck,
    Warehouse,
    Wrench,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import {
    REDEMPTION_VALUES,
    REWARD_BENEFITS,
    REWARD_KINDS,
    REWARD_TERMS,
    REWARD_TIERS,
    benefitAudience,
    formatPoints,
    hasBenefit,
    pointsValue,
} from '@/lib/rewards';
import type {
    RewardBenefitIcon,
    RewardKindName,
    RewardTierName,
} from '@/lib/rewards';

/*
 * The pieces both Rewards pages share (the public page and the client's own),
 * in Sir Mark's concept: warm stone cards, a dark points card, thin icons.
 */

const BENEFIT_ICONS: Record<RewardBenefitIcon, LucideIcon> = {
    rewards: BadgePercent,
    promotions: Sparkles,
    storage: Warehouse,
    'cross-brand': ArrowLeftRight,
    'price-validity': CalendarClock,
    'maintenance-discount': Wrench,
    maintenance: ShieldCheck,
    warranty: ShieldPlus,
};

export const REWARD_ICONS: Record<RewardKindName, LucideIcon> = {
    product_credit: Package,
    product_discount: Tag,
    delivery_credit: Truck,
    installation_credit: Hammer,
    furniture_accessories: Sofa,
};

/** A warm, stone-coloured card. */
export const stoneCard =
    'rounded-xl border border-[#e7e1d8] bg-gradient-to-br from-[#fbf9f6] to-[#f1ece4] dark:border-white/10 dark:from-white/5 dark:to-white/[0.02]';

/** A section's title, with an optional link on the right. */
export const RewardsSectionTitle = ({
    id,
    title,
    action,
}: {
    id: string;
    title: string;
    action?: ReactNode;
}) => (
    <div className="mb-4 flex items-end justify-between gap-4">
        <h2
            id={id}
            className="font-display text-[1.375rem] leading-tight tracking-[-0.01em]"
        >
            {title}
        </h2>
        {action}
    </div>
);

/**
 * The benefits, each a card with its icon and who has it. Given a member's
 * tier, the ones they do not have yet are shown locked.
 */
export const BenefitCards = ({ tier }: { tier?: RewardTierName }) => (
    <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
        {REWARD_BENEFITS.map((benefit) => {
            const Icon = BENEFIT_ICONS[benefit.key];
            const locked = tier !== undefined && !hasBenefit(tier, benefit);

            return (
                <li
                    key={benefit.key}
                    className={cn(
                        stoneCard,
                        'flex min-h-32 flex-col gap-3 p-4',
                        locked && 'opacity-55',
                    )}
                    data-testid="reward-benefit"
                    data-locked={locked ? 'true' : 'false'}
                >
                    <span className="flex items-center justify-between">
                        <Icon
                            className="size-6 stroke-[1.4]"
                            aria-hidden="true"
                        />
                        {locked ? (
                            <Lock
                                className="size-4 text-muted-foreground"
                                aria-label="Not yet unlocked"
                            />
                        ) : null}
                    </span>
                    <span className="mt-auto flex flex-col gap-1">
                        <span className="leading-snug font-semibold">
                            {benefit.label}
                        </span>
                        <span className="text-sm text-muted-foreground">
                            {benefitAudience(benefit)}
                        </span>
                    </span>
                </li>
            );
        })}
    </ul>
);

/** Every benefit against every tier, a tick or a dash. */
export const BenefitsTable = () => (
    <div className={cn(stoneCard, 'overflow-x-auto')}>
        <table className="w-full min-w-120 text-left text-[0.9375rem]">
            <caption className="sr-only">Membership benefits by tier</caption>
            <thead>
                <tr className="border-b border-[#e7e1d8] dark:border-white/10">
                    <th scope="col" className="px-4 py-3 font-semibold">
                        Benefits
                    </th>
                    {REWARD_TIERS.map((tier) => (
                        <th
                            key={tier.tier}
                            scope="col"
                            className="px-3 py-3 text-center font-semibold"
                        >
                            {tier.label}
                        </th>
                    ))}
                </tr>
            </thead>
            <tbody>
                {REWARD_BENEFITS.map((benefit) => (
                    <tr
                        key={benefit.key}
                        className="border-b border-[#e7e1d8] last:border-0 dark:border-white/10"
                    >
                        <th scope="row" className="px-4 py-3 font-normal">
                            {benefit.label}
                        </th>
                        {REWARD_TIERS.map((tier) => (
                            <td
                                key={tier.tier}
                                className="px-3 py-3 text-center"
                            >
                                {benefit.key === 'rewards' ? (
                                    tier.rate
                                ) : hasBenefit(tier.tier, benefit) ? (
                                    <Check
                                        className="mx-auto size-4"
                                        aria-label="Included"
                                    />
                                ) : (
                                    <span
                                        className="text-muted-foreground"
                                        aria-label="Not included"
                                    >
                                        —
                                    </span>
                                )}
                            </td>
                        ))}
                    </tr>
                ))}
            </tbody>
        </table>
    </div>
);

/** The four tiers, each with its stone swatch, range and rate. */
export const TierCards = ({ current }: { current?: RewardTierName }) => (
    <ul className="grid grid-cols-2 gap-3 md:grid-cols-4">
        {REWARD_TIERS.map((tier) => {
            const isCurrent = tier.tier === current;

            return (
                <li
                    key={tier.tier}
                    className={cn(
                        stoneCard,
                        'flex flex-col gap-2 p-4',
                        isCurrent &&
                            'border-[#c9a46a] ring-1 ring-[#c9a46a] dark:border-[#c9a46a]',
                    )}
                    aria-current={isCurrent ? 'true' : undefined}
                    data-testid="reward-tier"
                >
                    <span
                        className="mb-1 h-11 w-16 rounded-md shadow-inner"
                        style={{ background: tier.swatch }}
                        aria-hidden="true"
                    />
                    <span className="font-semibold">
                        {tier.label}
                        {isCurrent ? (
                            <span className="ml-2 text-xs font-medium text-[#9a7640]">
                                Your tier
                            </span>
                        ) : null}
                    </span>
                    <span className="text-sm text-muted-foreground">
                        {tier.range}
                    </span>
                    <span className="mt-auto pt-1">
                        <span className="text-xl font-semibold">
                            {tier.rate}
                        </span>{' '}
                        <span className="text-sm">rewards</span>
                    </span>
                </li>
            );
        })}
    </ul>
);

/** What points may be redeemed for. */
export const RewardKindCards = () => (
    <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
        {REWARD_KINDS.map((reward) => {
            const Icon = REWARD_ICONS[reward.kind];

            return (
                <li
                    key={reward.kind}
                    className={cn(stoneCard, 'flex flex-col gap-6 p-4')}
                >
                    <span className="flex size-11 items-center justify-center rounded-full bg-background shadow-xs">
                        <Icon
                            className="size-5 stroke-[1.4]"
                            aria-hidden="true"
                        />
                    </span>
                    <span className="leading-snug font-semibold">
                        {reward.label}
                    </span>
                </li>
            );
        })}
    </ul>
);

/** What so many points are worth. */
export const RedemptionValueTable = () => (
    <div className={cn(stoneCard, 'overflow-hidden')}>
        <table className="w-full text-left text-[0.9375rem]">
            <caption className="sr-only">Points redemption value</caption>
            <thead>
                <tr className="border-b border-[#e7e1d8] dark:border-white/10">
                    <th scope="col" className="px-4 py-3 font-semibold">
                        Points
                    </th>
                    <th
                        scope="col"
                        className="px-4 py-3 text-right font-semibold"
                    >
                        Redemption value
                    </th>
                </tr>
            </thead>
            <tbody>
                {REDEMPTION_VALUES.map((points) => (
                    <tr
                        key={points}
                        className="border-b border-[#e7e1d8] last:border-0 dark:border-white/10"
                    >
                        <td className="px-4 py-2.5">{formatPoints(points)}</td>
                        <td className="px-4 py-2.5 text-right">
                            {pointsValue(points)}
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    </div>
);

/** The program's terms. */
export const RewardTermsList = () => (
    <ul className="flex flex-col gap-2.5 text-[0.9375rem] leading-relaxed">
        {REWARD_TERMS.map((term) => (
            <li key={term} className="flex gap-3">
                <Gift
                    className="mt-1 size-4 shrink-0 text-[#9a7640]"
                    aria-hidden="true"
                />
                <span>{term}</span>
            </li>
        ))}
    </ul>
);

/** The dark band that opens both pages, over a photo of stone. */
export const RewardsHero = ({ children }: { children?: ReactNode }) => (
    <section className="relative isolate overflow-hidden rounded-2xl bg-[#1d1b19] text-white">
        <img
            src="/images/regray-slabs.jpg"
            alt=""
            className="absolute inset-0 -z-10 size-full object-cover opacity-45"
        />
        <div className="absolute inset-0 -z-10 bg-gradient-to-r from-[#1d1b19] via-[#1d1b19]/80 to-transparent" />
        <div className="flex max-w-xl flex-col gap-4 px-6 py-10 sm:px-10 sm:py-14">
            <p className="text-xs font-medium tracking-[0.35em] text-white/75 uppercase">
                Regray Rewards
            </p>
            <h1 className="font-display text-[clamp(1.875rem,3.2vw,2.75rem)] leading-[1.1] font-light">
                A Lifetime Membership for Your Design Journey
            </h1>
            <p className="text-[1.0625rem] leading-relaxed text-white/85">
                Earn rewards, unlock exclusive benefits, and get more value
                across Regray brands.
            </p>
            {children}
        </div>
    </section>
);
