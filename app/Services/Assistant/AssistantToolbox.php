<?php

namespace App\Services\Assistant;

use App\Models\AssistantSetting;
use App\Models\User;
use App\Services\Assistant\Tools\AssistantTool;
use App\Services\Assistant\Tools\BacklogTool;
use App\Services\Assistant\Tools\CollectionsTool;
use App\Services\Assistant\Tools\FindProjectsTool;
use App\Services\Assistant\Tools\ProjectDetailsTool;
use App\Services\Assistant\Tools\SalesSummaryTool;
use App\Services\Assistant\Tools\ScheduleTool;

/**
 * The lookups the AI Assistant may make for one person: those AI Settings
 * leaves on (What it can read), and of those, the ones the person may make
 * (a Schedule lookup for one who may open the Schedule page, and so on).
 */
class AssistantToolbox
{
    public function __construct(
        private readonly SalesSummaryTool $sales,
        private readonly CollectionsTool $collections,
        private readonly FindProjectsTool $findProjects,
        private readonly ProjectDetailsTool $projectDetails,
        private readonly ScheduleTool $schedule,
        private readonly BacklogTool $backlog,
    ) {}

    /** @return array<string, AssistantTool> keyed by name */
    public function for(User $user, AssistantSetting $settings): array
    {
        $tools = array_filter([
            $settings->read_sales ? $this->sales : null,
            $settings->read_payments ? $this->collections : null,
            $settings->read_projects ? $this->findProjects : null,
            $settings->read_projects ? $this->projectDetails : null,
            $settings->read_schedules ? $this->schedule : null,
            $settings->read_backlog ? $this->backlog : null,
        ], fn (?AssistantTool $tool): bool => $tool !== null && $tool->availableTo($user));

        $named = [];

        foreach ($tools as $tool) {
            $named[$tool->name()] = $tool;
        }

        return $named;
    }
}
