<?php

namespace App\Http\Controllers\Rewards;

use App\Enums\Permission;
use App\Enums\RedemptionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rewards\DeclineRedemptionRequest;
use App\Http\Resources\Rewards\RedemptionRowResource;
use App\Models\RewardRedemption;
use App\Services\Rewards\RedemptionService;
use App\Services\Rewards\RewardsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Redemptions: every client's requests to redeem Regray Rewards points. The
 * waiting ones first, each with what the client has left to redeem, then the
 * latest decided. Admin and accounting approve or decline them.
 */
class RedemptionController extends Controller
{
    /** How many decided requests the page lists under the waiting ones. */
    private const RECENT = 50;

    public function __construct(
        public readonly RewardsService $rewards,
        public readonly RedemptionService $redemptions,
    ) {}

    public function index(Request $request): Response
    {
        $with = ['client.user.profile', 'client.contacts', 'decidedBy'];
        $pending = RewardRedemption::query()->with($with)
            ->where('status', RedemptionStatus::Pending->value)
            ->oldest('id')
            ->get();
        $decided = RewardRedemption::query()->with($with)
            ->where('status', '!=', RedemptionStatus::Pending->value)
            ->latest('decided_at')
            ->latest('id')
            ->limit(self::RECENT)
            ->get();

        // What each waiting client has left once their own requests are counted.
        $available = $pending->pluck('client')->unique('id')
            ->mapWithKeys(fn ($client) => [$client->id => $this->rewards->account($client)['available']]);

        return Inertia::render('redemptions', [
            'pending' => RedemptionRowResource::collection($pending)->resolve($request),
            'decided' => RedemptionRowResource::collection($decided)->resolve($request),
            'available' => $available,
            'canDecide' => $request->user()->can(Permission::RedemptionsUpdate->value),
        ]);
    }

    public function approve(Request $request, RewardRedemption $redemption): RedirectResponse
    {
        $this->redemptions->approve($redemption, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name\'s request is approved.', ['name' => $redemption->client->full_name])]);

        return back();
    }

    public function decline(DeclineRedemptionRequest $request, RewardRedemption $redemption): RedirectResponse
    {
        $this->redemptions->decline($redemption, $request->user(), $request->validated('reason'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name\'s request is declined, and the points are back on their account.', ['name' => $redemption->client->full_name])]);

        return back();
    }
}
