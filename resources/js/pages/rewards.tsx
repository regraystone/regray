import { Head } from '@inertiajs/react';
import { Award, Gift, Hourglass, Minus, Plus } from 'lucide-react';
import RedeemDialog from '@/components/rewards/redeem-dialog';
import {
    BenefitCards,
    BenefitsTable,
    RedemptionValueTable,
    RewardKindCards,
    RewardTermsList,
    RewardsHero,
    RewardsSectionTitle,
    TierCards,
    stoneCard,
} from '@/components/rewards/rewards-sections';
import { formatDate } from '@/lib/format-date';
import {
    formatPesoCentavos,
    formatPoints,
    pointsValue,
    tierOf,
} from '@/lib/rewards';
import { cn } from '@/lib/utils';
import type {
    RewardKindOption,
    RewardsAccount,
    RewardsHistoryEntry,
} from '@/types/rewards';

type RewardsPageProps = {
    rewards: RewardsAccount;
    rewardKinds: RewardKindOption[];
    minimumRedemption: number;
};

const SECTIONS = [
    { id: 'overview', label: 'Overview' },
    { id: 'benefits', label: 'Benefits' },
    { id: 'rewards', label: 'Rewards' },
    { id: 'history', label: 'Points History' },
    { id: 'terms', label: 'Terms & Conditions' },
];

/**
 * Regray Rewards, the client's own, in Sir Mark's concept: their available
 * points and Redeem, their lifetime membership and how far to the next tier,
 * pending points, their benefits, the tiers, what points redeem for, their
 * points history and the terms.
 */
export default function Rewards({
    rewards,
    rewardKinds,
    minimumRedemption,
}: RewardsPageProps) {
    const tier = tierOf(rewards.tier);
    const next = rewards.nextTier;
    const progress =
        next === null
            ? 100
            : Math.min(
                  100,
                  Math.round(
                      (rewards.lifetimeCentavos / next.minimumCentavos) * 100,
                  ),
              );

    return (
        <div className="mx-auto flex w-full max-w-6xl min-w-0 flex-col gap-8 pb-12">
            <Head title="Regray Rewards" />

            <RewardsHero />

            <nav
                aria-label="Rewards sections"
                className="-mt-2 flex gap-2 overflow-x-auto pb-1"
            >
                {SECTIONS.map((section) => (
                    <a
                        key={section.id}
                        href={`#${section.id}`}
                        className="shrink-0 rounded-full border px-4 py-1.5 text-sm transition-colors hover:bg-muted"
                    >
                        {section.label}
                    </a>
                ))}
            </nav>

            <section
                id="overview"
                aria-label="Your points and membership"
                className="grid scroll-mt-24 grid-cols-1 gap-4 lg:grid-cols-2"
            >
                <div
                    className="relative flex flex-col gap-4 overflow-hidden rounded-xl bg-[#1d1b19] p-6 text-white"
                    data-testid="available-points"
                >
                    <Gift
                        className="absolute top-6 right-6 size-7 stroke-[1.3] text-white/80"
                        aria-hidden="true"
                    />
                    <div>
                        <p className="text-sm text-white/75">
                            Available Points
                        </p>
                        <p className="font-display text-[clamp(2.5rem,5vw,3.5rem)] leading-tight font-light">
                            {formatPoints(rewards.available)}
                        </p>
                        <p className="text-sm text-white/75">
                            {formatPesoCentavos(rewards.availableValueCentavos)}{' '}
                            redemption value · Never expires
                        </p>
                    </div>
                    <RedeemDialog
                        available={rewards.available}
                        minimum={minimumRedemption}
                        rewardKinds={rewardKinds}
                    />
                </div>

                <div
                    className={cn(stoneCard, 'flex flex-col gap-5 p-6')}
                    data-testid="membership"
                >
                    <div className="flex items-start gap-4">
                        <Award
                            className="size-10 shrink-0 stroke-[1.2] text-[#9a7640]"
                            aria-hidden="true"
                        />
                        <div className="min-w-0 flex-1">
                            <p className="font-display text-2xl">
                                {tier.label} Member
                            </p>
                            <p className="text-sm text-muted-foreground">
                                Lifetime Membership
                            </p>
                        </div>
                        <div className="border-l pl-4 text-right">
                            <p className="text-2xl font-semibold">
                                {tier.rate}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                rewards
                            </p>
                        </div>
                    </div>
                    <div
                        className="h-2.5 overflow-hidden rounded-full bg-[#e3ddd3] dark:bg-white/10"
                        role="progressbar"
                        aria-valuemin={0}
                        aria-valuemax={100}
                        aria-valuenow={progress}
                        aria-label={
                            next === null
                                ? 'Highest tier reached'
                                : `Progress towards ${tierOf(next.tier).label}`
                        }
                    >
                        <div
                            className="h-full rounded-full bg-[#1d1b19] dark:bg-white"
                            style={{ width: `${progress}%` }}
                        />
                    </div>
                    <p className="text-sm">
                        {next === null
                            ? `${formatPesoCentavos(rewards.lifetimeCentavos)} in lifetime purchases. You have reached our highest tier.`
                            : `${formatPesoCentavos(rewards.lifetimeCentavos)} of ${formatPesoCentavos(next.minimumCentavos)} towards ${tierOf(next.tier).label}`}
                    </p>
                </div>

                <div
                    className={cn(stoneCard, 'flex flex-col gap-3 p-6')}
                    data-testid="pending-points"
                >
                    <div className="flex items-center gap-3">
                        <Hourglass
                            className="size-5 stroke-[1.4]"
                            aria-hidden="true"
                        />
                        <p className="text-sm text-muted-foreground">
                            Pending Points
                        </p>
                    </div>
                    <p className="font-display text-3xl">
                        {formatPoints(rewards.pending)}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {rewards.upcoming.length > 0
                            ? `Credited once ${rewards.upcoming.length === 1 ? 'your project is' : 'these projects are'} fully paid: ${rewards.upcoming.map((item) => item.reference).join(', ')}.`
                            : 'Points from a project are credited once it is fully paid.'}
                    </p>
                </div>

                <div className={cn(stoneCard, 'grid grid-cols-3 gap-3 p-6')}>
                    {[
                        { label: 'Total earned', value: rewards.earned },
                        { label: 'Redeemed', value: rewards.redeemed },
                        { label: 'Awaiting approval', value: rewards.held },
                    ].map((item) => (
                        <div key={item.label} className="flex flex-col gap-1">
                            <p className="text-sm text-muted-foreground">
                                {item.label}
                            </p>
                            <p className="text-xl font-semibold">
                                {formatPoints(item.value)}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {pointsValue(item.value)}
                            </p>
                        </div>
                    ))}
                </div>
            </section>

            <section
                id="benefits"
                aria-labelledby="rewards-benefits"
                className="scroll-mt-24"
            >
                <RewardsSectionTitle
                    id="rewards-benefits"
                    title="Your Membership Benefits"
                />
                <BenefitCards tier={rewards.tier} />
                <details className="mt-4">
                    <summary className="cursor-pointer text-sm font-medium">
                        View all benefits
                    </summary>
                    <div className="mt-3">
                        <BenefitsTable />
                    </div>
                </details>
            </section>

            <section aria-labelledby="rewards-tiers">
                <RewardsSectionTitle
                    id="rewards-tiers"
                    title="Membership Tiers"
                />
                <TierCards current={rewards.tier} />
                <p className="mt-3 text-sm text-muted-foreground">
                    Your membership upgrades on its own as your lifetime
                    purchases grow, and never resets.
                </p>
            </section>

            <section
                id="rewards"
                aria-labelledby="rewards-redeemable"
                className="grid scroll-mt-24 grid-cols-1 gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]"
            >
                <div>
                    <RewardsSectionTitle
                        id="rewards-redeemable"
                        title="Redeemable Rewards"
                    />
                    <RewardKindCards />
                </div>
                <div>
                    <RewardsSectionTitle
                        id="rewards-values"
                        title="Points Value"
                    />
                    <RedemptionValueTable />
                </div>
            </section>

            <section
                id="history"
                aria-labelledby="rewards-history"
                className="scroll-mt-24"
            >
                <RewardsSectionTitle
                    id="rewards-history"
                    title="Points History"
                />
                <PointsHistory entries={rewards.history} />
            </section>

            <section
                id="terms"
                aria-labelledby="rewards-terms"
                className="scroll-mt-24"
            >
                <RewardsSectionTitle
                    id="rewards-terms"
                    title="Terms & Conditions"
                />
                <div className={cn(stoneCard, 'p-6')}>
                    <RewardTermsList />
                </div>
                <p className="mt-6 text-center font-display text-lg">
                    Lifetime membership. Non-expiring points. Rewards across
                    brands.
                </p>
            </section>
        </div>
    );
}

/** Points earned (plus) and requests to redeem (minus), newest first. */
const PointsHistory = ({ entries }: { entries: RewardsHistoryEntry[] }) => {
    if (entries.length === 0) {
        return (
            <div
                className={cn(
                    stoneCard,
                    'p-6 text-center text-muted-foreground',
                )}
            >
                No points yet. Points are credited once a project is fully paid.
            </div>
        );
    }

    return (
        <ul
            className={cn(stoneCard, 'divide-y divide-[#e7e1d8]')}
            data-testid="points-history"
        >
            {entries.map((entry) => {
                const earned = entry.kind === 'earned';
                const returned = entry.status === 'declined';

                return (
                    <li key={entry.id} className="flex items-center gap-4 p-4">
                        <span
                            className={cn(
                                'flex size-9 shrink-0 items-center justify-center rounded-full',
                                earned
                                    ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200'
                                    : 'bg-[#ece5d9] text-[#5e4a2c] dark:bg-white/10 dark:text-white',
                            )}
                            aria-hidden="true"
                        >
                            {earned ? (
                                <Plus className="size-4" />
                            ) : (
                                <Minus className="size-4" />
                            )}
                        </span>
                        <div className="min-w-0 flex-1">
                            <p className="truncate font-medium">
                                {entry.title}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {formatDate(entry.at)} · {entry.detail}
                            </p>
                        </div>
                        <p
                            className={cn(
                                'shrink-0 font-semibold tabular-nums',
                                earned &&
                                    'text-emerald-700 dark:text-emerald-300',
                                returned &&
                                    'text-muted-foreground line-through',
                            )}
                        >
                            {earned ? '+' : '−'}
                            {formatPoints(entry.points)}
                        </p>
                    </li>
                );
            })}
        </ul>
    );
};
