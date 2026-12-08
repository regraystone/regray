<?php

namespace App\Http\Controllers\Inquiry;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inquiry\ReassignInquiryStaffRequest;
use App\Services\InquiryStaffReassignService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * The admin replacing one of an inquiry's assigned staff, from its details
 * page (InquiryStaffReassignService::reassign()). Anyone else is refused
 * there (InquiryPolicy::reassignStaff()), however the request is sent.
 *
 * The reference stays a plain string, looked up through
 * Inquiry::scopeVisibleTo(), so an inquiry the user does not read is a 404.
 */
class InquiryStaffReassignController extends Controller
{
    public function __construct(
        public readonly InquiryStaffReassignService $reassignments,
    ) {}

    public function store(ReassignInquiryStaffRequest $request, string $reference): RedirectResponse
    {
        $result = DB::transaction(fn () => $this->reassignments->reassign($request->user(), $reference, $request->fromUserId(), $request->toUserId()));

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$result['to']->name} is now {$reference}'s {$result['role']->label()}, in place of {$result['from']->name}."]);

        return back();
    }
}
