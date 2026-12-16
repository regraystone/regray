<?php

namespace App\Http\Resources\Message;

use App\Enums\MessageType;
use App\Enums\SystemEvent;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\User;
use App\Services\Message\AfterHoursReplyService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * One message as a thread draws it.
 *
 * Built for a viewer, because two rules depend on who is reading:
 * - On a Regray Team thread nobody is handling, no staff name reaches the
 *   client: a staff sender is shown as "Regray".
 * - A visit card is only filled in for staff and for the client whose visit it
 *   is; anyone else gets the card without its contents.
 *
 * Built without a viewer (for a broadcast), neither rule can be applied, so the
 * broadcast only ever carries text and system messages; cards are announced by
 * id and fetched by each viewer.
 *
 * An after-hours auto-reply carries its words in `body`, though its row stores
 * none: they are AfterHoursReplyService::BODY.
 *
 * @mixin Message
 */
class MessageResource extends JsonResource
{
    public const SNIPPET_LENGTH = 120;

    public const SUPPORT_TEAM_NAME = 'Regray Sales Team';

    /** What a reply quotes when the message it answers is files only. */
    public const ATTACHMENT_SNIPPET = 'Attachment';

    public function __construct(
        Message $message,
        public readonly Conversation $conversation,
        public readonly ?User $viewer = null,
    ) {
        parent::__construct($message);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $removed = $this->trashed();

        return [
            'id' => $this->id,
            'conversationId' => $this->conversation_id,
            'type' => $this->type->value,
            'body' => match (true) {
                $removed => null,
                $this->type === MessageType::Text => $this->body,
                $this->system_event === SystemEvent::AfterHours => AfterHoursReplyService::BODY,
                default => null,
            },
            'isRemoved' => $removed,
            'isEdited' => $this->edited_at !== null && ! $removed,
            'createdAt' => $this->created_at->toIso8601String(),
            'clientKey' => $this->viewer === null || $this->sender_id === $this->viewer->id ? $this->client_key : null,
            'sender' => $this->sender === null ? null : [
                'id' => $this->sender->id,
                'name' => $this->senderName($this->resource),
                // Beside the name, as on the inquiry page; none while the name is the team's.
                'roleLabel' => $this->hidesSender($this->resource) ? null : $this->sender->primaryRole()?->label(),
                // A client's profile photo, where the page loaded it (MessageRepository); staff have none yet.
                'avatar' => $this->sender->relationLoaded('profile') ? $this->sender->avatarUrl() : null,
            ],
            'replyTo' => $this->replyTo === null ? null : [
                'id' => $this->replyTo->id,
                'senderName' => $this->replyTo->sender === null ? null : $this->senderName($this->replyTo),
                'snippet' => match (true) {
                    $this->replyTo->trashed() || $this->replyTo->body === null => null,
                    $this->replyTo->body === '' => self::ATTACHMENT_SNIPPET,
                    default => Str::limit($this->replyTo->body, self::SNIPPET_LENGTH),
                },
                'isRemoved' => $this->replyTo->trashed(),
            ],
            'inquiryCard' => $this->type === MessageType::InquiryCard && $this->inquiry !== null
                ? (new InquiryCardResource($this->resource, $this->viewer))->resolve($request)
                : null,
            'quotationCard' => $this->type === MessageType::QuotationCard && $this->card_snapshot !== null
                ? (new QuotationCardResource($this->resource))->resolve($request)
                : null,
            'paymentRequestCard' => $this->type === MessageType::PaymentRequestCard && $this->paymentRequest !== null
                ? (new PaymentRequestCardResource($this->resource, $this->viewer))->resolve($request)
                : null,
            'paymentReceiptCard' => $this->type === MessageType::PaymentReceiptCard && $this->onlinePayment !== null && $this->onlinePayment->isPaid()
                ? (new PaymentReceiptCardResource($this->resource))->resolve($request)
                : null,
            'scheduleCard' => $this->type === MessageType::ScheduleCard && $this->mayReadSchedule()
                ? (new ScheduleCardResource($this->resource))->resolve($request)
                : null,
            'attachments' => $removed || ! $this->relationLoaded('attachments') ? [] : $this->attachments
                ->map(fn (MessageAttachment $attachment): array => self::attachment($attachment))
                ->values()
                ->all(),
            'systemEvent' => $this->type === MessageType::System ? [
                'event' => $this->system_event?->value,
                'userName' => $this->systemUser?->name,
            ] : null,
        ];
    }

    /**
     * The name a viewer is shown for a sender. Before a Regray Team thread is
     * claimed, the client sees the team rather than a person.
     */
    /**
     * A file sent with a message, as the thread and its info panel show it;
     * `url` is the authorised download route.
     *
     * @return array{id: int, name: string, mimeType: string, size: int, isImage: bool, isVideo: bool, url: string}
     */
    public static function attachment(MessageAttachment $attachment): array
    {
        return [
            'id' => $attachment->id,
            'name' => $attachment->original_name,
            'mimeType' => $attachment->mime_type,
            'size' => $attachment->size_bytes,
            'isImage' => str_starts_with($attachment->mime_type, 'image/'),
            'isVideo' => str_starts_with($attachment->mime_type, 'video/'),
            'url' => route('inbox.attachments.show', $attachment, absolute: false),
        ];
    }

    private function senderName(Message $message): string
    {
        $sender = $message->sender;

        return $sender === null || $this->hidesSender($message) ? self::SUPPORT_TEAM_NAME : $sender->name;
    }

    /** Whether the client is shown the team instead of this staff sender (unclaimed Regray Team thread). */
    private function hidesSender(Message $message): bool
    {
        return $this->viewer !== null
            && $this->conversation->isSupport()
            && $this->conversation->assigned_to === null
            && $this->viewer->id === $this->conversation->support_client_id
            && $message->sender_id !== $this->conversation->support_client_id;
    }

    private function mayReadSchedule(): bool
    {
        if ($this->schedule === null || $this->viewer === null) {
            return false;
        }

        return ! $this->viewer->isClient() || $this->schedule->client_id === $this->viewer->id;
    }
}
