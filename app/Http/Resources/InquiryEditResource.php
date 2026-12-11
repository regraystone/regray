<?php

namespace App\Http\Resources;

use App\Data\PhAddress;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Services\ScheduleService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An inquiry as the Inquire page's edit mode is filled from: its site, once,
 * and its projects (InquiryProjectEditResource), in order.
 *
 * `deliveryMethod` is null when every project is installed. `address` is the
 * copy it was sent with (PhAddress), null for a pickup: a client's edit may
 * keep it even if it has since left their address book, and staff start from
 * it in the address picker. `neededBy` is its schedule's date, locked once the
 * visit is no longer pending (`deadlineLockedReason`).
 *
 * @mixin Inquiry
 *
 * @phpstan-import-type PhAddressPayload from PhAddress
 */
class InquiryEditResource extends JsonResource
{
    /**
     * @return array{site: array{propertyType: string|null, deliveryMethod: string|null, address: PhAddressPayload|null, neededBy: string|null, deadlineLocked: bool, deadlineLockedReason: string|null}, projects: list<array<string, mixed>>}
     */
    public function toArray(Request $request): array
    {
        $schedule = $this->schedule;
        $arrivalAt = $schedule?->arrival_at->setTimezone(ScheduleService::timezone());
        $lockedReason = $schedule === null ? null : app(ScheduleService::class)->deadlineLockedReason($schedule);

        return [
            'site' => [
                // Null on an inquiry sent before it was asked: the edit asks for it.
                'propertyType' => $this->property_type?->value,
                'deliveryMethod' => $this->delivery_method?->value,
                'address' => $this->address()?->toPayload(),
                'neededBy' => $arrivalAt?->toDateString(),
                'deadlineLocked' => $lockedReason !== null,
                'deadlineLockedReason' => $lockedReason,
            ],
            'projects' => array_values($this->projects
                ->map(fn (InquiryProject $project): array => InquiryProjectEditResource::make($project)->resolve($request))
                ->all()),
        ];
    }
}
