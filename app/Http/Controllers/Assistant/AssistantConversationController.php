<?php

namespace App\Http\Controllers\Assistant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assistant\UpdateAssistantConversationRequest;
use App\Models\AssistantConversation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Renaming, pinning and deleting one of the reader's own chats. Someone
 * else's chat is not found.
 */
class AssistantConversationController extends Controller
{
    public function update(UpdateAssistantConversationRequest $request, AssistantConversation $conversation): RedirectResponse
    {
        abort_unless($conversation->user_id === $request->user()->id, 404);

        if ($request->has('title')) {
            $conversation->title = trim((string) $request->validated('title'));
        }

        if ($request->has('pinned')) {
            $conversation->pinned_at = $request->boolean('pinned') ? now() : null;
        }

        $conversation->save();

        return back();
    }

    public function destroy(Request $request, AssistantConversation $conversation): RedirectResponse
    {
        abort_unless($conversation->user_id === $request->user()->id, 404);

        $conversation->delete();

        return back();
    }
}
