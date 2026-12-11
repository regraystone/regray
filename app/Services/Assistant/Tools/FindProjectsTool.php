<?php

namespace App\Services\Assistant\Tools;

use App\Enums\InquiryStatus;
use App\Enums\Permission;
use App\Models\AssistantConversation;
use App\Models\Inquiry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Searching the projects (inquiries) the person may see, by reference,
 * project name or client, and by when they started (the inquiry came in) or
 * where they stand. Inquiry::visibleTo() decides what is searched: everything
 * for the admin and the owner; for sales the ones assigned to them, the ones
 * they opened and the walk-ins they own. One they may not see is simply not
 * found.
 */
class FindProjectsTool implements AssistantTool
{
    public function name(): string
    {
        return 'find_projects';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Search the projects (inquiries) the person asking may see. Match by reference (INQ-1048), project name or client name, and/or filter by when the project started (the date the inquiry came in) and by its current status. Returns up to `limit` projects, newest first, and how many match in all. Use it to find a project before asking for its details, to count or list projects, or when a name could match several. A project the person may not see is not found.',
            'inputSchema' => ToolInput::schema([
                'query' => ['type' => ['string', 'null'], 'description' => 'Part of a reference, project name or client name; null for any.'],
                'started_from' => ['type' => ['string', 'null'], 'description' => 'Started on or after, YYYY-MM-DD; null for any.'],
                'started_to' => ['type' => ['string', 'null'], 'description' => 'Started on or before, YYYY-MM-DD; null for any.'],
                // Strict tool schemas refuse an enum under a ['string', 'null']
                // type, so the nullable choice is spelled as anyOf.
                'status' => [
                    'anyOf' => [
                        ['type' => 'string', 'enum' => array_map(fn (InquiryStatus $status): string => $status->value, InquiryStatus::cases())],
                        ['type' => 'null'],
                    ],
                    'description' => 'Only projects at this status now; null for any.',
                ],
                'limit' => ['type' => 'integer', 'description' => 'How many to list, 1 to 25.'],
            ]),
            'strict' => true,
            'eagerInputStreaming' => true,
        ];
    }

    public function availableTo(User $user): bool
    {
        return $user->canAny([Permission::InquiriesView->value, Permission::QuotationsView->value]);
    }

    public function label(array $input): string
    {
        $query = is_string($input['query'] ?? null) ? trim($input['query']) : '';

        return $query === '' ? 'Searched your projects' : "Searched projects for “{$query}”";
    }

    public function run(User $user, array $input, ?AssistantConversation $conversation = null): ToolResult
    {
        $query = ToolInput::text($input, 'query');
        $from = ToolInput::optionalDate($input, 'started_from');
        $to = ToolInput::optionalDate($input, 'started_to', endOfDay: true);
        $status = ToolInput::choice($input, 'status', array_map(fn (InquiryStatus $status): string => $status->value, InquiryStatus::cases()));
        $limit = ToolInput::limit($input, 10, 25);

        $matches = Inquiry::query()
            ->visibleTo($user)
            ->when($query !== null, fn (Builder $inquiries) => $inquiries->where(function (Builder $match) use ($query): void {
                $like = ProjectSummary::like((string) $query);
                $match->where('inquiries.reference', 'ilike', $like)
                    // Any of its projects' names (an inquiry is titled by its first).
                    ->orWhereHas('projects', fn (Builder $project) => $project->where('name', 'ilike', $like))
                    ->orWhereHas('clientRecord', fn (Builder $client) => $client->where('full_name', 'ilike', $like))
                    ->orWhereHas('client', fn (Builder $client) => $client->where('name', 'ilike', $like));
            }))
            ->when($from !== null, fn (Builder $inquiries) => $inquiries->where('inquiries.created_at', '>=', $from))
            ->when($to !== null, fn (Builder $inquiries) => $inquiries->where('inquiries.created_at', '<=', $to))
            ->when($status !== null, fn (Builder $inquiries) => $inquiries->whereDisplayStatus(InquiryStatus::from((string) $status)));

        $total = (clone $matches)->count();
        $projects = $matches
            ->withDisplayStatus()
            ->with(['clientRecord:id,full_name', 'client:id,name', 'projects:id,inquiry_id,sort_order,name,service_id,application_id', 'projects.service:id,name', 'projects.application:id,name'])
            ->orderByDesc('inquiries.created_at')
            ->orderByDesc('inquiries.id')
            ->limit($limit)
            ->get();

        return new ToolResult(
            data: [
                'totalMatching' => $total,
                'shown' => $projects->count(),
                'projects' => $projects->map(fn (Inquiry $inquiry): array => ProjectSummary::row($inquiry))->values()->all(),
            ],
            sources: $projects->count() <= 3
                ? array_values($projects->map(fn (Inquiry $inquiry): array => ProjectSummary::source($inquiry, $user))->all())
                : [],
        );
    }
}
