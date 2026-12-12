<?php

namespace App\Http\Controllers\Rewards;

use App\Enums\RewardKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rewards\RedeemPointsRequest;
use App\Http\Resources\Rewards\RewardsAccountResource;
use App\Services\Rewards\RedemptionService;
use App\Services\Rewards\RewardsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The client's Regray Rewards page: their points, membership tier, benefits
 * and history, and the Redeem dialog.
 */
class RewardsController extends Controller
{
    public function __construct(
        public readonly RewardsService $rewards,
        public readonly RedemptionService $redemptions,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('rewards', [
            'rewards' => RewardsAccountResource::make($this->rewards->account($this->rewards->memberFor($user), $user))->resolve($request),
            'rewardKinds' => array_map(fn (RewardKind $kind): array => ['value' => $kind->value, 'label' => $kind->label()], RewardKind::cases()),
            'minimumRedemption' => RewardsService::MINIMUM_REDEMPTION,
        ]);
    }

    public function redeem(RedeemPointsRequest $request): RedirectResponse
    {
        $redemption = $this->redemptions->request(
            $request->user(),
            RewardKind::from($request->validated('reward')),
            (int) $request->validated('points'),
            $request->validated('note'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Your request to redeem :points points was sent. We will let you know once it is approved.', ['points' => number_format($redemption->points)])]);

        return back();
    }
}
