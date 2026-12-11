<?php

namespace App\Http\Controllers\Quote;

use App\Actions\Inquiry\ListInquiryOptionsAction;
use App\Actions\Inquiry\ListInquiryStonesAction;
use App\Actions\Quote\ShowInquiryEditAction;
use App\Actions\Quote\UpdateInquiryAction;
use App\Data\WrittenFiles;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quote\EditInquiryRequest;
use App\Http\Requests\Quote\UpdateInquiryRequest;
use App\Http\Requests\Quote\UpdateStaffInquiryRequest;
use App\Http\Resources\ClientAddressResource;
use App\Http\Resources\InquiryCatalogResource;
use App\Http\Resources\InquiryEditResource;
use App\Models\User;
use App\Repositories\Contracts\ClientAddressRepositoryInterface;
use App\Services\InquiryDetailsService;
use App\Services\InquiryService;
use App\Services\InquiryStatusRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Editing an inquiry: the Inquire page with the inquiry's one project open at
 * the first step, and the save that writes it back. From the Quote page by its
 * client, or from the Inquiry list by staff (staffEdit, staffUpdate).
 *
 * Client-only, like the Quote list. Both are scoped to the signed-in client's
 * own inquiries, so another client's reference is a 404, and both ask
 * InquiryActions whether this status may still be updated.
 */
class InquiryEditController extends Controller
{
    public function __construct(
        public readonly ShowInquiryEditAction $showInquiryEdit,
        public readonly UpdateInquiryAction $updateInquiry,
        public readonly ListInquiryOptionsAction $listInquiryOptions,
        public readonly ListInquiryStonesAction $listInquiryStones,
        public readonly InquiryDetailsService $inquiryDetailsService,
        public readonly InquiryService $inquiryService,
        public readonly ClientAddressRepositoryInterface $addresses,
    ) {}

    public function edit(EditInquiryRequest $request): Response|RedirectResponse
    {
        $reference = $request->validated('reference');
        $result = $this->showInquiryEdit->execute($request->user(), $reference);

        if ($result['refusal'] !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $result['refusal']]);

            return to_route('quote.show', $reference);
        }

        return Inertia::render('inquire', [
            ...InquiryCatalogResource::make($this->listInquiryOptions->execute())->resolve($request),
            // The stones open on the first project's service.
            ...$this->listInquiryStones->execute($request, $result['inquiry']->projects->first()?->service?->slug),
            'mode' => 'edit',
            'reference' => $result['inquiry']->reference,
            /*
             * The client's address book to pick from; the project also keeps
             * the address it was sent with (InquiryEditResource), which may
             * since have left the book.
             */
            'addresses' => ClientAddressResource::collection($this->addresses->forUser($request->user()))->resolve($request),
            ...InquiryEditResource::make($result['inquiry'])->resolve($request),
        ]);
    }

    /**
     * Staff edit an inquiry's project from the Inquiry list: the same page in
     * edit mode, for an inquiry that is still open and not yet approved by the
     * client, with no files. One the staff member does not read is a 404.
     */
    public function staffEdit(Request $request, string $reference): Response|RedirectResponse
    {
        /** @var User $staff */
        $staff = $request->user();
        $inquiry = $this->inquiryDetailsService->forStaff($staff, $reference);

        if (! InquiryStatusRules::isOpen($inquiry)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'This inquiry is closed or cancelled, so it can no longer be changed.']);

            return to_route('inquiry.index');
        }

        if (! InquiryStatusRules::isEditable($inquiry)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => InquiryStatusRules::LOCKED_AFTER_APPROVAL]);

            return to_route('inquiry.index');
        }

        return Inertia::render('inquire', [
            ...InquiryCatalogResource::make($this->listInquiryOptions->execute())->resolve($request),
            ...$this->listInquiryStones->execute($request, $inquiry->projects->first()?->service?->slug),
            'mode' => 'edit',
            'editor' => 'staff',
            'reference' => $inquiry->reference,
            ...InquiryEditResource::make($inquiry)->resolve($request),
        ]);
    }

    public function staffUpdate(UpdateStaffInquiryRequest $request, string $reference): RedirectResponse
    {
        $written = new WrittenFiles;

        try {
            $result = DB::transaction(fn (): array => $this->inquiryService->updateByStaff(
                $request->user(),
                $reference,
                $request->updateInput(),
                $written,
                $request->ip(),
                $request->userAgent(),
            ));
        } catch (Throwable $exception) {
            // Nothing of a failed edit stays: the new uploads leave the disk with its rows.
            if ($written->paths() !== []) {
                Storage::disk(config('inquiry.disk'))->delete($written->paths());
            }

            throw $exception;
        }

        $inquiry = $result['inquiry'];

        // Removed attachments leave the disk once the change has committed.
        foreach ($result['removedFiles'] as $file) {
            Storage::disk($file['disk'])->delete($file['path']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Inquiry :reference updated', ['reference' => $inquiry->reference])]);

        return to_route('inquiry.index');
    }

    public function update(UpdateInquiryRequest $request): RedirectResponse
    {
        $inquiry = $this->updateInquiry->execute(
            $request->user(),
            (string) $request->route('reference'),
            $request->updateInput(),
            $request->ip(),
            $request->userAgent(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __("We'll review your changes and get back to you within 1-3 days.")]);

        return to_route('quote.show', $inquiry->reference);
    }
}
