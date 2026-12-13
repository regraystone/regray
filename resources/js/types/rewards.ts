import type { RewardKindName, RewardTierName } from '@/lib/rewards';

/** One line of a member's points history (RewardsAccountResource). */
export type RewardsHistoryEntry = {
    id: string;
    kind: 'earned' | 'redeemed';
    title: string;
    detail: string;
    points: number;
    /** A request's status; null for points earned. */
    status: 'pending' | 'approved' | 'declined' | null;
    at: string;
};

/** A member's Regray Rewards, as the Rewards page reads them. Money is in centavos. */
export type RewardsAccount = {
    tier: RewardTierName;
    lifetimeCentavos: number;
    nextTier: { tier: RewardTierName; minimumCentavos: number } | null;
    available: number;
    availableValueCentavos: number;
    pending: number;
    held: number;
    redeemed: number;
    earned: number;
    upcoming: { reference: string; name: string; points: number }[];
    history: RewardsHistoryEntry[];
};

export type RewardKindOption = { value: RewardKindName; label: string };

/** One request to redeem points, as Redemptions lists it (RedemptionRowResource). */
export type RedemptionRow = {
    id: number;
    clientId: number;
    client: string;
    contact: string | null;
    reward: string;
    points: number;
    valueCentavos: number;
    note: string | null;
    status: 'pending' | 'approved' | 'declined';
    declineReason: string | null;
    decidedBy: string | null;
    requestedAt: string;
    decidedAt: string | null;
};
