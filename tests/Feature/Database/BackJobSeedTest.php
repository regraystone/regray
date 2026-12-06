<?php

use App\Enums\BackJobScheduleStatus;
use App\Enums\ConversationType;
use App\Enums\Role;
use App\Models\BackJob;
use App\Models\BackJobSchedule;
use App\Models\Conversation;
use App\Models\Inquiry;
use App\Models\User;
use Database\Seeders\BackJobSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Storage;

/*
 * The demo Backlog (BackJobSeeder, database/seeders/data/back_jobs.php):
 * coordinators on the closed demo inquiries, and back jobs in every status,
 * made through BackJobService.
 */

describe('the demo Backlog', function (): void {
    beforeEach(function (): void {
        Storage::fake(config('inquiry.disk'));
        $this->seed(DatabaseSeeder::class);
        $this->data = require database_path('seeders/data/back_jobs.php');
    });

    it('gives each closed demo inquiry its coordinator, in its group chat', function (): void {
        foreach ($this->data['coordinators'] as $reference => $assignment) {
            $inquiry = Inquiry::query()->where('reference', $reference)->sole();
            $coordinator = User::query()->findOrFail($inquiry->coordinator_id);
            $group = Conversation::query()->where('type', ConversationType::Group)->where('inquiry_id', $inquiry->id)->first();

            expect($coordinator->hasRole(Role::ServiceCoordinator->value))->toBeTrue($reference);

            if ($group !== null) {
                expect($group->members()->where('user_id', $coordinator->id)->exists())->toBeTrue($reference);
            }
        }
    });

    it('seeds a back job at every status the data names, with its log, photos and documents', function (): void {
        $statuses = BackJob::query()->withDisplayStatus()->get()->map(fn (BackJob $backJob): string => $backJob->status->value)->countBy()->all();
        $expected = collect($this->data['back_jobs'])->countBy('shows')->all();

        ksort($statuses);
        ksort($expected);

        expect($statuses)->toBe($expected)
            ->and(BackJob::query()->whereDoesntHave('history')->exists())->toBeFalse()
            ->and(BackJob::query()->whereHas('files')->count())->toBeGreaterThan(0)
            ->and(BackJob::query()->whereHas('payments')->count())->toBe(2);
    });

    it('gives every sales account a Backlog of the inquiries it handles', function (): void {
        foreach (User::role(Role::Sales->value)->get() as $sales) {
            expect(BackJob::query()->visibleTo($sales)->count())->toBeGreaterThan(0, $sales->email);
        }

    });

    it('gives each demo role account back jobs of its own and some under Needs my action', function (string $role, int $waiting): void {
        $account = User::query()->where('email', "{$role}@example.com")->sole();

        expect(BackJob::query()->visibleTo($account)->count())->toBeGreaterThan(0, $role)
            ->and(BackJob::query()->whereHas('history', fn ($history) => $history->where('changed_by', $account->id))->count())->toBeGreaterThan(0, $role);

        $this->actingAs($account)->get(route('backlog.index', ['status' => 'mine']))
            ->assertInertia(fn ($page) => $page->where('filters.status', 'mine')->where('backJobs.meta.total', $waiting));
    })->with([
        // Two to give to logistics, and a visit to approve.
        'service coordinator' => ['service_coordinator', 3],
        // A step for the pool shed (for quotation) and the bench (quoted).
        'sales' => ['sales', 2],
        // The backsplash, billed.
        'accounting' => ['accounting', 1],
        // With logistics, visit rejected, scheduled, in progress, on hold.
        'logistics' => ['logistics', 5],
    ]);

    it('has an upcoming approved visit, and lists every back job on the Backlog', function (): void {
        $upcoming = BackJobSchedule::query()->where('status', BackJobScheduleStatus::Approved)->where('starts_at', '>', now())->get();

        expect($upcoming)->not->toBeEmpty();

        $this->actingAs(User::query()->where('email', 'service_coordinator@example.com')->sole())
            ->get(route('backlog.index'))
            ->assertInertia(fn ($page) => $page->where('backJobs.meta.total', count($this->data['back_jobs'])));
    });

    it('adds nothing when run again', function (): void {
        $count = BackJob::query()->count();

        $this->seed(BackJobSeeder::class);

        expect(BackJob::query()->count())->toBe($count);
    });
});

it('refuses to run in production', function (): void {
    $this->seed(RolePermissionSeeder::class);
    $this->app->detectEnvironment(fn () => 'production');

    expect(fn () => app()->call([app(BackJobSeeder::class), 'run']))
        ->toThrow(RuntimeException::class, 'BackJobSeeder cannot run in production.');
});
