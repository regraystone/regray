<?php

namespace App\Http\Controllers\Inbox;

use App\Http\Controllers\Controller;
use App\Http\Requests\Message\InfoAttachmentsRequest;
use App\Http\Requests\Message\MuteConversationRequest;
use App\Models\Conversation;
use App\Services\Message\ConversationInfoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A thread's info panel (ConversationInfoService): its details, the next page
 * of its media or files, and muting it. The route's
 * `can:` middleware (ConversationPolicy) settles access.
 */
class InfoController extends Controller
{
    public function __construct(
        public readonly ConversationInfoService $info,
    ) {}

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        return response()->json($this->info->for($request->user(), $conversation));
    }

    public function attachments(InfoAttachmentsRequest $request, Conversation $conversation): JsonResponse
    {
        return response()->json($this->info->attachments($conversation, $request->isMedia(), $request->beforeId()));
    }

    public function mute(MuteConversationRequest $request, Conversation $conversation): JsonResponse
    {
        $this->info->setMuted($request->user(), $conversation, $request->muted());

        return response()->json(['muted' => $request->muted()]);
    }
}
