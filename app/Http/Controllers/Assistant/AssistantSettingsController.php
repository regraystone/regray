<?php

namespace App\Http\Controllers\Assistant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assistant\UpdateAssistantSettingsRequest;
use App\Services\Assistant\AssistantSettingsService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** Saving the admin's AI Settings; the next message anyone sends follows them. */
class AssistantSettingsController extends Controller
{
    public function update(UpdateAssistantSettingsRequest $request, AssistantSettingsService $settings): RedirectResponse
    {
        $settings->update($request->user(), $request->settings(), $request->refusedTopics(), $request->ip(), $request->userAgent());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'AI Settings saved.']);

        return back();
    }
}
