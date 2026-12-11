<?php

namespace App\Http\Controllers\Quote;

use App\Actions\Quote\CancelInquiryAction;
use App\Actions\Quote\ListClientInquiriesAction;
use App\Data\InquiryListFilters;
use App\Enums\InquiryStatusGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quote\CancelInquiryRequest;
use App\Http\Requests\Quote\ListQuoteInquiriesRequest;
use App\Http\Resources\ClientInquiryResource;
use App\Services\ClientInquiryService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class QuoteController extends Controller
{
    public function __construct(
        public readonly ListClientInquiriesAction $listClientInquiries,
        public readonly CancelInquiryAction $cancelInquiry,
        public readonly ClientInquiryService $clientInquiries,
    ) {}

    public function index(ListQuoteInquiriesRequest $request): Response
    {
        $filters = $request->filters();
        $result = $this->listClientInquiries->execute($request->user(), $filters);

        return Inertia::render('quote', [
            'inquiries' => Inertia::scroll(ClientInquiryResource::collection($result['inquiries'])),
            'hasMore' => $result['hasMore'],
            'filters' => [
                'search' => $filters->search ?? '',
                'status' => $filters->status->value ?? 'all',
                'tab' => $filters->tab->value ?? 'all',
                'sort' => $filters->sort,
            ],
            // Sir Mark's quotations per brand: the brands under the tab and search, and the one open.
            'brands' => fn (): array => $this->clientInquiries->brandsSummaryFor($request->user(), $filters),
            'brand' => fn (): ?array => $this->clientInquiries->selectedBrand($filters->brand),
            // A brand's Back (the workspace's and its own) returns to the brands as they were left, which keep their own way back.
            'returnTo' => fn (): ?string => $filters->brand === null ? null : route('quote.index', array_filter([
                'search' => $filters->search,
                'tab' => $filters->tab?->value,
                'sort' => $filters->sort === InquiryListFilters::SORT_NEWEST ? null : $filters->sort,
                'back' => is_string($request->query('back')) ? $request->query('back') : null,
            ]), false),
            'statusOptions' => Inertia::once(fn (): array => ['all', ...InquiryStatusGroup::values()]),
        ]);
    }

    public function cancel(CancelInquiryRequest $request): RedirectResponse
    {
        $inquiry = $this->cancelInquiry->execute($request->user(), $request->validated('reference'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Inquiry :reference cancelled', ['reference' => $inquiry->reference])]);

        return back();
    }
}
