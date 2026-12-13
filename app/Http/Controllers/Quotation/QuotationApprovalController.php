<?php

namespace App\Http\Controllers\Quotation;

use App\Http\Controllers\Controller;
use App\Http\Requests\Quotation\DecideQuotationRequest;
use App\Http\Responses\FileDisposition;
use App\Models\BackJob;
use App\Models\Inquiry;
use App\Models\QuotationApproval;
use App\Models\User;
use App\Services\QuotationApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The owner approving or rejecting a quotation sales submitted, sales
 * withdrawing it, and its PDF while it waits: for an inquiry, or for an
 * out-of-scope back job (the route's `subject` default). The route middleware
 * asks for the permission; InquiryPolicy and BackJobPolicy decide on this
 * inquiry or back job, which is a 404 to whoever does not read it.
 */
class QuotationApprovalController extends Controller
{
    public function __construct(
        public readonly QuotationApprovalService $approvals,
    ) {}

    public function approve(DecideQuotationRequest $request, string $reference, int $approval): RedirectResponse
    {
        $user = $this->user($request);

        DB::transaction(fn () => $this->forBackJob($request)
            ? $this->approvals->approveForBackJob($user, $reference, $approval)
            : $this->approvals->approveForInquiry($user, $reference, $approval));

        return $this->done($this->forBackJob($request)
            ? "Quotation approved: {$reference} is quoted."
            : "Quotation approved and sent to the client for {$reference}.");
    }

    public function reject(DecideQuotationRequest $request, string $reference, int $approval): RedirectResponse
    {
        $user = $this->user($request);

        DB::transaction(fn () => $this->forBackJob($request)
            ? $this->approvals->rejectForBackJob($user, $reference, $approval, $request->reason())
            : $this->approvals->rejectForInquiry($user, $reference, $approval, $request->reason()));

        return $this->done("Quotation for {$reference} rejected. Sales has been told why.");
    }

    public function withdraw(DecideQuotationRequest $request, string $reference, int $approval): RedirectResponse
    {
        $user = $this->user($request);

        DB::transaction(fn () => $this->forBackJob($request)
            ? $this->approvals->withdrawForBackJob($user, $reference, $approval)
            : $this->approvals->withdrawForInquiry($user, $reference, $approval));

        return $this->done("Quotation for {$reference} withdrawn.");
    }

    /** The submitted PDF, to whoever may see a quotation waiting for the owner (viewPendingQuotation). */
    public function file(Request $request, string $reference, int $approval): Response|RedirectResponse|StreamedResponse
    {
        $user = $this->user($request);
        $subject = $this->forBackJob($request)
            ? BackJob::query()->visibleTo($user)->where('reference', $reference)->first()
            : Inquiry::query()->visibleTo($user)->where('reference', $reference)->first();

        if ($subject === null || Gate::forUser($user)->denies('viewPendingQuotation', $subject)) {
            abort(404);
        }

        $file = QuotationApproval::query()
            ->where($subject instanceof BackJob ? 'back_job_id' : 'inquiry_id', $subject->id)
            ->whereKey($approval)
            ->first() ?? abort(404);
        $download = $request->boolean('download');
        $disk = Storage::disk($file->disk);

        if (! $disk->exists($file->path)) {
            Log::warning('A submitted quotation is missing from its disk.', ['reference' => $reference, 'approval' => $file->id]);

            abort(404);
        }

        $headers = [
            'Content-Type' => $file->mime_type,
            'Content-Disposition' => FileDisposition::for($file->original_name, $download),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];

        if (config("filesystems.disks.{$file->disk}.driver") === 's3') {
            $url = $disk->temporaryUrl(
                $file->path,
                now()->addMinutes((int) config('inquiry.file_link_minutes')),
                [
                    'ResponseContentType' => $file->mime_type,
                    'ResponseContentDisposition' => $headers['Content-Disposition'],
                ],
            );

            return redirect()->away($url)->header('Cache-Control', 'private, no-store');
        }

        return $disk->response($file->path, $file->original_name, $headers);
    }

    private function forBackJob(Request $request): bool
    {
        return ($request->route()?->defaults['subject'] ?? null) === 'back_job';
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
