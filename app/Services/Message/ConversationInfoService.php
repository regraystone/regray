<?php

namespace App\Services\Message;

use App\Enums\ConversationType;
use App\Http\Resources\Message\MessageResource;
use App\Models\Conversation;
use App\Models\ConversationMember;
use App\Models\MessageAttachment;
use App\Models\User;
use App\Repositories\Contracts\ConversationMemberRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * A thread's info panel (the ⓘ in its header), for someone who may read it:
 *
 * - a group's members, in the order they joined, each with their role and
 *   when they were last active. A direct or Regray Team thread lists none:
 *   its header already names the person.
 * - the photos and the other files sent in it, newest first, leaving out
 *   removed messages, as the thread does.
 * - whether the reader muted it; null for a reader who is not a member
 *   (the owner, a support-pool viewer), who has nothing to mute.
 * - for an inquiry's group chat, where its inquiry opens for this reader.
 */
class ConversationInfoService
{
    /** shortcut: the newest this many of each, no paging; page them once a thread outgrows it. */
    public const ATTACHMENT_LIMIT = 60;

    public function __construct(
        public readonly ConversationMemberRepositoryInterface $members,
    ) {}

    /**
     * @return array{members: list<array<string, mixed>>, images: list<array<string, mixed>>, files: list<array<string, mixed>>, muted: bool|null, inquiryUrl: string|null}
     */
    public function for(User $reader, Conversation $conversation): array
    {
        $isMember = $this->members->isActiveMember($conversation->id, $reader->id);

        return [
            'members' => $conversation->type === ConversationType::Group ? $this->groupMembers($conversation) : [],
            'images' => $this->attachments($conversation, images: true),
            'files' => $this->attachments($conversation, images: false),
            'muted' => $isMember ? $this->members->mutedAt($conversation->id, $reader->id) !== null : null,
            'inquiryUrl' => $this->inquiryUrl($reader, $conversation),
        ];
    }

    public function setMuted(User $reader, Conversation $conversation, bool $muted): void
    {
        $this->members->setMuted($conversation->id, $reader->id, $muted);
    }

    /** @return list<array{id: int, name: string, roleLabel: string|null, avatar: string|null, lastSeenAt: string|null}> */
    private function groupMembers(Conversation $conversation): array
    {
        $ids = $this->members->activeMembers($conversation->id)->sortBy('id')
            ->map(fn (ConversationMember $member): int => $member->user_id)
            ->values()
            ->all();
        $users = User::query()->whereKey($ids)->with(['roles', 'profile'])->get()->keyBy('id');

        return array_values(array_filter(array_map(function (int $id) use ($users): ?array {
            $user = $users->get($id);

            return $user === null ? null : [
                'id' => $user->id,
                'name' => $user->name,
                'roleLabel' => $user->isClient() ? 'Client' : $user->primaryRole()?->label(),
                'avatar' => $user->avatarUrl(),
                'lastSeenAt' => $user->last_seen_at?->toIso8601String(),
            ];
        }, $ids)));
    }

    /** @return list<array{id: int, name: string, mimeType: string, size: int, isImage: bool, url: string, sentAt: string}> */
    private function attachments(Conversation $conversation, bool $images): array
    {
        return array_values(MessageAttachment::query()
            // A removed message's files go with it: whereHas keeps the soft-delete scope.
            ->whereHas('message', fn (Builder $query) => $query->where('conversation_id', $conversation->id))
            ->where('mime_type', $images ? 'like' : 'not like', 'image/%')
            ->with('message:id,created_at')
            ->orderByDesc('id')
            ->limit(self::ATTACHMENT_LIMIT)
            ->get()
            ->map(fn (MessageAttachment $attachment): array => [
                ...MessageResource::attachment($attachment),
                'sentAt' => $attachment->message->created_at->toIso8601String(),
            ])
            ->all());
    }

    /** The inquiry of an inquiry's group chat, as the reader opens it; null when they cannot. */
    private function inquiryUrl(User $reader, Conversation $conversation): ?string
    {
        $inquiry = $conversation->isInquiryGroup() ? $conversation->inquiry : null;

        return match (true) {
            $inquiry === null => null,
            $reader->isClient() => $inquiry->client_id === $reader->id ? route('quote.show', $inquiry->reference) : null,
            default => $inquiry->isVisibleTo($reader) ? route('inquiry.show', $inquiry->reference) : null,
        };
    }
}
