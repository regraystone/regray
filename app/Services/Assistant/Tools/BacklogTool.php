<?php

namespace App\Services\Assistant\Tools;

use App\Enums\BackJobStatus;
use App\Enums\BackJobStatusGroup;
use App\Enums\Permission;
use App\Models\AssistantConversation;
use App\Models\BackJob;
use App\Models\BackJobSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The back jobs the person may see (BackJob::visibleTo()), as the Backlog
 * page holds them: after-sales concerns on closed projects, with their scope,
 * where each one stands and what it waits on. For those who may open the
 * Backlog page.
 */
class BacklogTool implements AssistantTool
{
    public function name(): string
    {
        return 'backlog';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Back jobs the person asking may see, from Regray\'s Backlog: after-sales concerns on closed projects. Each with its reference, title, concern, project, scope (in scope is covered; out of scope is quoted and paid first), current status, money if out of scope, its visit, when it was opened and how many days it has been open. `which`: open (not yet completed, declined or cancelled), closed, or all.',
            'inputSchema' => ToolInput::schema([
                'which' => ['type' => 'string', 'enum' => ['open', 'closed', 'all']],
                'limit' => ['type' => 'integer', 'description' => 'How many to list, 1 to 50, oldest first.'],
            ]),
            'strict' => true,
            'eagerInputStreaming' => true,
        ];
    }

    public function availableTo(User $user): bool
    {
        return $user->can(Permission::BacklogView->value);
    }

    public function label(array $input): string
    {
        return match ($input['which'] ?? 'open') {
            'closed' => 'Read the closed back jobs',
            'all' => 'Read the backlog',
            default => 'Read the open back jobs',
        };
    }

    public function run(User $user, array $input, ?AssistantConversation $conversation = null): ToolResult
    {
        $which = (string) ToolInput::choice($input, 'which', ['open', 'closed', 'all'], 'open');
        $limit = ToolInput::limit($input, 20, 50);
        $closed = array_values(array_filter(
            BackJobStatus::cases(),
            fn (BackJobStatus $status): bool => in_array($status->group(), [BackJobStatusGroup::Completed, BackJobStatusGroup::Cancelled], true),
        ));
        $open = array_values(array_filter(BackJobStatus::cases(), fn (BackJobStatus $status): bool => ! in_array($status, $closed, true)));

        $query = BackJob::query()
            ->visibleTo($user)
            ->when($which === 'open', fn ($jobs) => $jobs->whereDisplayStatus(...$open))
            ->when($which === 'closed', fn ($jobs) => $jobs->whereDisplayStatus(...$closed));

        $total = (clone $query)->count();
        $jobs = $query
            ->withDisplayStatus()
            ->with(['inquiry:id,reference,name,client_id,client_record_id', 'inquiry.clientRecord:id,full_name', 'inquiry.client:id,name', 'coordinator:id,name', 'schedules'])
            ->orderBy('created_at')
            ->limit($limit)
            ->get();
        $now = CarbonImmutable::now();

        return new ToolResult(
            data: [
                'which' => $which,
                'totalMatching' => $total,
                'shown' => $jobs->count(),
                'backJobs' => $jobs->map(fn (BackJob $job): array => [
                    'reference' => $job->reference,
                    'title' => $job->title,
                    'concern' => $job->concern,
                    'project' => "{$job->inquiry->reference} · {$job->inquiry->name}",
                    'client' => $job->inquiry->clientRecord->full_name ?? $job->inquiry->client->name ?? null,
                    'scope' => $job->scope?->label() ?? 'Not decided yet',
                    'status' => $job->status->label(),
                    'quotedTotal' => $job->quoted_total,
                    'contractTotal' => $job->contract_total,
                    'paymentStatus' => $job->payment_status?->label(),
                    'coordinator' => $job->coordinator?->name,
                    'latestVisit' => ($visit = $job->schedules->last()) instanceof BackJobSchedule ? [
                        'when' => ToolInput::moment(CarbonImmutable::instance($visit->starts_at)),
                        'status' => str($visit->status->value)->replace('_', ' ')->ucfirst()->toString(),
                    ] : null,
                    'opened' => ToolInput::day(CarbonImmutable::instance($job->created_at)),
                    'daysOpen' => $job->completed_at === null && $job->cancelled_at === null
                        ? (int) CarbonImmutable::instance($job->created_at)->diffInDays($now)
                        : null,
                ])->values()->all(),
            ],
            sources: [[
                'kind' => 'backlog',
                'title' => match ($which) {
                    'closed' => 'Backlog · closed jobs',
                    'all' => 'Backlog · all jobs',
                    default => 'Backlog · open jobs',
                },
                'href' => route('backlog.index', absolute: false),
            ]],
        );
    }
}
