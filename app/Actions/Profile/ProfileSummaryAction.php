<?php

namespace App\Actions\Profile;

use App\Enums\Permission;
use App\Models\User;
use App\Repositories\Contracts\InquiryRepositoryInterface;
use App\Services\Rewards\RewardsService;

/**
 * What the Profile hub says about the reader beyond the shared props: the
 * phone and company they gave, how many of their quotations are open, and
 * whether they have a default address, and their Regray Rewards points and
 * tier. A figure is null for a reader who may not open the page it stands for
 * (staff have no Quote list, and most have no Rewards).
 */
class ProfileSummaryAction
{
    public function __construct(
        public readonly InquiryRepositoryInterface $inquiryRepository,
        public readonly RewardsService $rewards,
    ) {}

    /**
     * @return array{phone: string|null, company: string|null, openQuotations: int|null, hasDefaultAddress: bool|null, rewards: array{points: int, tier: string}|null}
     */
    public function execute(User $user): array
    {
        $profile = $user->profile;

        return [
            'phone' => $profile?->phone,
            'company' => $profile?->company,
            'openQuotations' => $user->can(Permission::QuotationsView->value)
                ? $this->inquiryRepository->countOpenForClient($user)
                : null,
            'hasDefaultAddress' => $user->can(Permission::ProfileAddressesView->value)
                ? $user->addresses()->where('is_default', true)->exists()
                : null,
            'rewards' => $user->can(Permission::RewardsView->value) ? $this->rewards($user) : null,
        ];
    }

    /**
     * The points the reader can redeem now, and their membership tier.
     *
     * @return array{points: int, tier: string}
     */
    private function rewards(User $user): array
    {
        $account = $this->rewards->account($this->rewards->memberFor($user), $user);

        return ['points' => $account['available'], 'tier' => $account['tier']->label()];
    }
}
