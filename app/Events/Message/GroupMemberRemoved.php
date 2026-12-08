<?php

namespace App\Events\Message;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Someone was taken out of a group chat (an inquiry's staff reassigned by the
 * admin): their list drops it. Only the id goes out; the thread itself is
 * already refused to them over HTTP. Queued, and rescued like GroupCreated.
 */
class GroupMemberRemoved implements ShouldBroadcast, ShouldRescue
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public int $conversationId,
        public int $userId,
    ) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('user.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'conversation.removed';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['conversationId' => $this->conversationId];
    }
}
