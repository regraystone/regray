<?php

namespace App\Http\Controllers\Inquiry;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inquiry\AssignCoordinatorRequest;
use App\Services\CoordinatorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * A closed inquiry's service coordinator, from the Inquiry list's row action:
 * given by logistics to one closed without one, or changed by the owner or
 * the admin (CoordinatorService::assignByReference()).
 *
 * The reference stays a plain string, looked up through
 * Inquiry::scopeVisibleTo(), so an inquiry the user does not read is a 404.
 */
class InquiryCoordinatorController extends Controller
{
    public function __construct(
        public readonly CoordinatorService $coordinators,
    ) {}

    public function store(AssignCoordinatorRequest $request, string $reference): RedirectResponse
    {
        $coordinator = DB::transaction(fn () => $this->coordinators->assignByReference($request->user(), $reference, $request->coordinatorId()));

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$coordinator->name} is now {$reference}'s service coordinator."]);

        return back();
    }
}
