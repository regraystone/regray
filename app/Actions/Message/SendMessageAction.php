<?php

namespace App\Actions\Message;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Message\AfterHoursReplyService;
use App\Services\Message\MessageService;
use Illuminate\Http\UploadedFile;

/**
 * Send a message. A client who writes outside business hours gets the
 * automatic reply after it (AfterHoursReplyService); a retried send that only
 * found its first attempt does not ask again.
 */
class SendMessageAction
{
    public function __construct(
        public readonly MessageService $messageService,
        public readonly AfterHoursReplyService $afterHoursReply,
    ) {}

    /**
     * @param  list<UploadedFile>  $files
     * @return array{message: Message, created: bool}
     */
    public function execute(User $sender, Conversation $conversation, string $body, ?int $replyToId, string $clientKey, array $files = []): array
    {
        $result = $this->messageService->send($sender, $conversation, $body, $replyToId, $clientKey, $files);

        if ($result['created']) {
            $this->afterHoursReply->replyIfClosed($sender, $conversation, $result['message']);
        }

        return $result;
    }
}
