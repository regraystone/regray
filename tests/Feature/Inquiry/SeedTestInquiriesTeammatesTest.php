<?php

use App\Enums\InquiryStatusTrack;
use App\Enums\Role;
use App\Models\Conversation;
use App\Models\ConversationMember;
use App\Models\Inquiry;
use App\Models\InquiryHandler;
use App\Models\InquiryStatusHistory;
use App\Models\User;

/*
 * `inquiries:seed-test --stages` with an accounting and a logistics teammate:
 * each takes turns with the assigned member on their track, is never assigned
 * nor in the group chat, and still reads the inquiries their team moves.
 */

beforeEach(function (): void {
    seedInquiryCatalog();
});

it('lets the unassigned teammates take turns moving payment and logistics, outside the group chat', function (): void {
    $client = inquiryClient();
    saveTestAddress($client);

    $staff = [];
    foreach (['marketing' => Role::Marketing, 'sales' => Role::Sales, 'technical' => Role::Technical, 'accounting' => Role::Accounting, 'logistics' => Role::Logistics] as $key => $role) {
        $staff[$key] = User::factory()->role($role)->create();
    }
    $accountingTeammate = User::factory()->role(Role::Accounting)->create();
    $logisticsTeammate = User::factory()->role(Role::Logistics)->create();

    // 22 reaches `production` in the plan: two payment moves and two logistics moves.
    $this->artisan('inquiries:seed-test', [
        '--client' => $client->email,
        '--count' => 22,
        '--stages' => true,
        ...collect($staff)->mapWithKeys(fn (User $user, string $key): array => ["--{$key}" => $user->email])->all(),
        '--accounting-teammate' => $accountingTeammate->email,
        '--logistics-teammate' => $logisticsTeammate->email,
    ])->assertSuccessful();

    $moversOn = fn (InquiryStatusTrack $track): array => InquiryStatusHistory::query()->where('track', $track)->distinct()->pluck('changed_by')->all();

    expect($moversOn(InquiryStatusTrack::Payment))->toContain($staff['accounting']->id, $accountingTeammate->id)
        ->and($moversOn(InquiryStatusTrack::Process))->toContain($staff['logistics']->id, $logisticsTeammate->id);

    foreach ([$accountingTeammate, $logisticsTeammate] as $teammate) {
        $moved = Inquiry::query()->whereIn('id', InquiryStatusHistory::query()->where('changed_by', $teammate->id)->select('inquiry_id'))->get();
        $group = Conversation::query()->whereIn('inquiry_id', $moved->pluck('id'))->firstOrFail();

        expect(InquiryHandler::query()->where('user_id', $teammate->id)->exists())->toBeFalse('never assigned')
            ->and(ConversationMember::query()->where('user_id', $teammate->id)->exists())->toBeFalse('never in a group')
            ->and($moved->every(fn (Inquiry $inquiry): bool => $inquiry->isVisibleTo($teammate)))->toBeTrue('reads what the team moves')
            ->and($teammate->can('view', $group))->toBeFalse('but not its group chat');
    }
});

it('refuses a teammate who is the assigned member, or not on the team', function (string $option, string $as): void {
    $client = inquiryClient();
    saveTestAddress($client);

    $staff = [];
    foreach (['marketing' => Role::Marketing, 'sales' => Role::Sales, 'technical' => Role::Technical, 'accounting' => Role::Accounting, 'logistics' => Role::Logistics] as $key => $role) {
        $staff[$key] = User::factory()->role($role)->create();
    }

    $this->artisan('inquiries:seed-test', [
        '--client' => $client->email,
        '--count' => 1,
        '--stages' => true,
        ...collect($staff)->mapWithKeys(fn (User $user, string $key): array => ["--{$key}" => $user->email])->all(),
        "--{$option}" => $staff[$as]->email,
    ])->assertFailed();

    expect(Inquiry::query()->exists())->toBeFalse();
})->with([
    'the assigned accounting member' => ['accounting-teammate', 'accounting'],
    'a sales member as the logistics teammate' => ['logistics-teammate', 'sales'],
]);
