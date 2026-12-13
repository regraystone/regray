<?php

namespace App\Services\Message;

use App\Enums\MessageType;
use App\Enums\SystemEvent;
use App\Events\Message\MessageCreated;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Repositories\Contracts\ConversationRepositoryInterface;
use App\Repositories\Contracts\MessageRepositoryInterface;
use App\Support\BusinessHours;
use Illuminate\Support\Facades\DB;

/**
 * The automatic reply a client gets when they write outside business hours
 * (BusinessHours), in whichever thread they wrote: their Regray Team thread or
 * an inquiry's group chat.
 *
 * Sent once per closed stretch per thread: a client who sends five messages
 * one evening gets one reply. It is a `system` message with no sender, so it
 * notifies nobody; the thread shows it as a message from the team, with the
 * words below (MessageResource). `messaging.after_hours_reply` turns it off.
 */
class AfterHoursReplyService
{
    public const BODY = "Thank you for reaching out to Regray Design Group. Our team has been notified and will get back to you during our business hours, Monday to Sunday, from 10:00 AM to 6:00 PM.\n\nThis is an automated message.";

    public function __construct(
        public readonly ConversationRepositoryInterface $conversations,
        public readonly MessageRepositoryInterface $messages,
        public readonly MessageService $messageService,
    ) {}

    /**
     * Reply to the client's message if it came in while closed and this
     * closed stretch has had no reply in the thread yet. Returns the reply, or
     * null when none was due.
     *
     * The thread's row is locked while checking, so two messages sent at once
     * still get one reply.
     */
    public function replyIfClosed(User $sender, Conversation $conversation, Message $message): ?Message
    {
        if (! config('messaging.after_hours_reply') || ! $sender->isClient() || BusinessHours::isOpen($message->created_at)) {
            return null;
        }

        $closedSince = BusinessHours::closedSince($message->created_at);

        $reply = DB::transaction(function () use ($conversation, $closedSince): ?Message {
            $this->conversations->lockForUpdate($conversation->id);

            $alreadyReplied = Message::query()
                ->where('conversation_id', $conversation->id)
                ->where('type', MessageType::System)
                ->where('system_event', SystemEvent::AfterHours)
                ->where('created_at', '>=', $closedSince)
                ->exists();

            if ($alreadyReplied) {
                return null;
            }

            $reply = $this->messages->create([
                'conversation_id' => $conversation->id,
                'type' => MessageType::System,
                'system_event' => SystemEvent::AfterHours,
            ]);
            $this->conversations->touch($conversation->id);

            return $reply;
        });

        if ($reply === null) {
            return null;
        }

        $reply = $this->messages->loadForDisplay($reply);

        broadcast(new MessageCreated($reply, $conversation));
        $this->messageService->announceActivity($conversation, 'message', $reply->id);

        return $reply;
    }
}
