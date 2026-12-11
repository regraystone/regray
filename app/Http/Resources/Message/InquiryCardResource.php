<?php

namespace App\Http\Resources\Message;

use App\Http\Resources\ShowcaseCardResource;
use App\Models\Inquiry;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An inquiry as a card in a thread: which project it is, which stones and
 * which service it is about, and the snapshot the card announces. Built from the `inquiry_card`
 * message, so the statuses are the ones the card was posted for, not whatever
 * the inquiry is now. The headline is read from the announced display status.
 *
 * `status`, the inquiry's display status now, goes only to a viewer who may
 * view the inquiry: a card sits in a support thread the whole support pool
 * reads, and the pool may not read every inquiry its cards are about.
 *
 * @mixin Message
 */
class InquiryCardResource extends JsonResource
{
    /** How many stone pictures the card draws; the rest are counted ("+N"). */
    public const HERO_STONES = 3;

    public function __construct(Message $message, private readonly ?User $viewer = null)
    {
        parent::__construct($message);
    }

    /**
     * @return array{reference: string, name: string, location: string|null, stones: list<array{slug: string, name: string, thumbnail: string}>, stoneCount: int, projectCount: int, stoneAdviceRequested: bool, service: array{id: string, name: string}|null, announcedStatus: string, announcedSalesStatus: string|null, announcedPaymentStatus: string|null, announcedProcessStatus: string|null, status: string|null, occurredAt: string}
     */
    public function toArray(Request $request): array
    {
        /** @var Inquiry $inquiry */
        $inquiry = $this->inquiry;

        $stones = [];

        // Project by project, each in its own order.
        foreach ($inquiry->stones->sortBy([['inquiry_project_id', 'asc'], ['sort_order', 'asc']]) as $row) {
            if ($row->stone !== null && ! isset($stones[$row->stone->slug])) {
                $stones[$row->stone->slug] = [
                    'slug' => $row->stone->slug,
                    'name' => $row->stone->name,
                    'thumbnail' => ShowcaseCardResource::resolveThumbnailUrl($row->stone->thumbnail_path),
                ];
            }
        }

        return [
            'reference' => $inquiry->reference,
            'name' => $inquiry->name,
            'location' => $inquiry->placeLabel(),
            'stones' => array_slice(array_values($stones), 0, self::HERO_STONES),
            'stoneCount' => count($stones),
            'projectCount' => $inquiry->projects->count(),
            'stoneAdviceRequested' => $inquiry->projects->contains('stone_advice_requested', true),
            // Its first project's service, as on the Quote page's card (ClientInquiryService).
            'service' => $inquiry->projects->first()?->service === null ? null : [
                'id' => $inquiry->projects->first()->service->slug,
                // With its application, and how many more: "Slab Supply and Installation · Flooring +2 more".
                'name' => (string) $inquiry->serviceLabel(),
            ],
            'announcedStatus' => (string) $this->announced_status,
            // Null for a stage that had not started when the card was posted.
            'announcedSalesStatus' => $this->announced_sales_status,
            'announcedPaymentStatus' => $this->announced_payment_status,
            'announcedProcessStatus' => $this->announced_process_status,
            'status' => $this->viewer?->can('view', $inquiry) === true ? $inquiry->status->value : null,
            'occurredAt' => $this->created_at->toIso8601String(),
        ];
    }
}
