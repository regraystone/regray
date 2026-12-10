<?php

namespace App\Services\Assistant\Tools;

use App\Enums\Permission;
use App\Enums\ScheduleStatus;
use App\Models\AssistantConversation;
use App\Models\Schedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The appointments in a span the person may see (Schedule::visibleTo()), as
 * the Schedule page holds them: showroom visits, installations, deliveries
 * and projects' own dates, with their project, client, status and sales
 * member. For those who may open the Schedule page.
 */
class ScheduleTool implements AssistantTool
{
    private const MAX_DAYS = 92;

    private const MAX_ROWS = 60;

    public function name(): string
    {
        return 'schedule';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Appointments between two dates that the person asking may see, from Regray\'s Schedule: showroom and site visits, installations, deliveries and project dates, each with its time (Manila), project, client, status and the sales member confirming it. Cancelled and expired ones are left out unless asked for. Spans of up to 92 days.',
            'inputSchema' => ToolInput::schema([
                'from' => ['type' => 'string', 'description' => 'First day, YYYY-MM-DD.'],
                'to' => ['type' => 'string', 'description' => 'Last day, YYYY-MM-DD, included.'],
                'include_cancelled' => ['type' => 'boolean', 'description' => 'Also list cancelled and expired appointments.'],
            ]),
            'strict' => true,
            'eagerInputStreaming' => true,
        ];
    }

    public function availableTo(User $user): bool
    {
        return $user->can(Permission::ScheduleView->value);
    }

    public function label(array $input): string
    {
        try {
            [$from, $to] = ToolInput::span($input, self::MAX_DAYS);
        } catch (ToolInputException) {
            return 'Read the schedule';
        }

        return 'Read the schedule for '.$from->format('M j').' – '.$to->format('M j, Y');
    }

    public function run(User $user, array $input, ?AssistantConversation $conversation = null): ToolResult
    {
        [$from, $to] = ToolInput::span($input, self::MAX_DAYS);
        $withCancelled = ($input['include_cancelled'] ?? false) === true;

        $appointments = Schedule::query()
            ->visibleTo($user)
            ->whereBetween('arrival_at', [$from, $to])
            ->when(! $withCancelled, fn (Builder $schedules) => $schedules->whereNotIn('status', [ScheduleStatus::Cancelled->value, ScheduleStatus::Expired->value]))
            ->with(['inquiry:id,reference,name,client_id,client_record_id', 'inquiry.clientRecord:id,full_name', 'inquiry.client:id,name', 'clientRecord:id,full_name', 'client:id,name', 'assignee:id,name'])
            ->orderBy('arrival_at')
            ->limit(self::MAX_ROWS + 1)
            ->get();

        return new ToolResult(
            data: [
                'span' => ['from' => ToolInput::day($from), 'to' => ToolInput::day($to)],
                'timezone' => 'Asia/Manila',
                'count' => min($appointments->count(), self::MAX_ROWS),
                'moreNotShown' => $appointments->count() > self::MAX_ROWS,
                'appointments' => $appointments->take(self::MAX_ROWS)->map(fn (Schedule $schedule): array => [
                    'when' => ToolInput::moment(CarbonImmutable::instance($schedule->arrival_at)),
                    'title' => $schedule->title,
                    'kind' => $schedule->kind?->label() ?? 'Project date',
                    'status' => str($schedule->status->value)->replace('_', ' ')->ucfirst()->toString(),
                    'project' => $schedule->inquiry === null ? null : "{$schedule->inquiry->reference} · {$schedule->inquiry->name}",
                    'client' => $schedule->inquiry->clientRecord->full_name
                        ?? $schedule->inquiry->client->name
                        ?? $schedule->clientRecord->full_name
                        ?? $schedule->client?->name,
                    'sales' => $schedule->assignee?->name,
                ])->values()->all(),
            ],
            sources: [[
                'kind' => 'schedule',
                'title' => 'Schedule · '.$from->format('M j').' – '.$to->format('M j'),
                'href' => route('schedule.index', absolute: false),
            ]],
        );
    }
}
