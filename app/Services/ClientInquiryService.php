<?php

namespace App\Services;

use App\Data\ClientInquiryCard;
use App\Data\InquiryListFilters;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\Stone;
use App\Models\User;
use App\Policies\InquiryActions;
use App\Repositories\Contracts\BrandRepositoryInterface;
use App\Repositories\Contracts\InquiryRepositoryInterface;
use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class ClientInquiryService
{
    public const PER_PAGE = 10;

    public function __construct(
        public readonly InquiryRepositoryInterface $inquiryRepository,
        public readonly InquiryActions $inquiryActions,
        public readonly BrandRepositoryInterface $brandRepository,
    ) {}

    /**
     * One page of the client's own inquiries, as cards.
     *
     * The stones of the whole page are read in one query, then dealt out to their
     * inquiry, so the cost of a page does not grow with the number of cards on it.
     *
     * @return array{inquiries: LengthAwarePaginator<int, ClientInquiryCard>, hasMore: bool}
     */
    public function listFor(User $client, InquiryListFilters $filters): array
    {
        $page = $this->inquiryRepository->paginateForClient(
            $client,
            $filters,
            $this->escapeSearch($filters->search),
            self::PER_PAGE,
        );

        $ids = array_values($page->getCollection()->map(fn (Inquiry $inquiry): int => $inquiry->id)->all());

        $stones = $this->inquiryRepository->distinctStonesFor($ids)->groupBy('inquiry_id');
        /** @var array<int, list<array{slug: string, name: string}>> $brands */
        $brands = [];

        foreach ($this->inquiryRepository->brandsFor($ids) as $brand) {
            $brands[$brand['inquiry_id']][] = ['slug' => $brand['slug'], 'name' => $brand['name']];
        }

        $cards = $page->through(fn (Inquiry $inquiry): ClientInquiryCard => new ClientInquiryCard(
            reference: $inquiry->reference,
            status: $inquiry->status,
            paymentStatus: $inquiry->payment_status,
            createdAt: $inquiry->created_at,
            title: $inquiry->name,
            stones: array_values(($stones->get($inquiry->id) ?? collect())
                ->map(fn (Stone $stone): array => [
                    'slug' => $stone->slug,
                    'name' => $stone->name,
                    'thumbnail_path' => $stone->thumbnail_path,
                ])->all()),
            // Each project's, once: "Slab Supply and Installation · Flooring".
            services: array_values($inquiry->projects
                ->filter(fn (InquiryProject $project): bool => $project->service !== null)
                ->unique(fn (InquiryProject $project): string => (string) $project->serviceLabel())
                ->map(fn (InquiryProject $project): array => [
                    'id' => $project->service->slug,
                    'name' => (string) $project->serviceLabel(),
                ])->all()),
            actions: $this->inquiryActions->for($inquiry),
            brands: $brands[$inquiry->id] ?? [],
        ));

        return ['inquiries' => $cards, 'hasMore' => $cards->hasMorePages()];
    }

    /**
     * The Quotations page's brands, as Sir Mark asked: each brand this
     * client's inquiries are under (by the tab and search, whatever brand is
     * open), with how many and when the latest was sent, the most recent
     * first, then "No brand yet" for those with no stones and no brand picked.
     * An inquiry with stones of two brands counts under both.
     *
     * @return list<array{slug: string, name: string, count: int, latestAt: string}>
     */
    public function brandsSummaryFor(User $client, InquiryListFilters $filters): array
    {
        $inquiries = $this->inquiryRepository->listedForClient(
            $client,
            $filters->withoutBrand(),
            $this->escapeSearch($filters->search),
        );
        /** @var array<int, CarbonInterface> $sentAt */
        $sentAt = [];

        foreach ($inquiries as $inquiry) {
            $sentAt[$inquiry->id] = $inquiry->created_at;
        }

        /** @var array<string, array{slug: string, name: string, count: int, latest: CarbonInterface}> $rows */
        $rows = [];
        $unbranded = $sentAt;

        foreach ($this->inquiryRepository->brandsFor(array_keys($sentAt)) as $brand) {
            $at = $sentAt[$brand['inquiry_id']];
            unset($unbranded[$brand['inquiry_id']]);

            $row = $rows[$brand['slug']] ?? ['slug' => $brand['slug'], 'name' => $brand['name'], 'count' => 0, 'latest' => $at];
            $row['count']++;
            $row['latest'] = $at->greaterThan($row['latest']) ? $at : $row['latest'];
            $rows[$brand['slug']] = $row;
        }

        usort($rows, fn (array $a, array $b): int => [$b['latest'], $a['name']] <=> [$a['latest'], $b['name']]);

        if ($unbranded !== []) {
            $rows[] = [
                'slug' => InquiryListFilters::NO_BRAND,
                'name' => $this->noBrandName(),
                'count' => count($unbranded),
                'latest' => max($unbranded),
            ];
        }

        return array_map(fn (array $row): array => [
            'slug' => $row['slug'],
            'name' => $row['name'],
            'count' => $row['count'],
            'latestAt' => $row['latest']->toIso8601String(),
        ], $rows);
    }

    /** What the Quotations page calls the inquiries with no stones and no brand picked. */
    private function noBrandName(): string
    {
        $name = __('No brand yet');

        return is_string($name) ? $name : 'No brand yet';
    }

    /**
     * The brand open on the Quotations page, by its `brand`: its slug and
     * name, "No brand yet" for NO_BRAND, or null for none or one unknown.
     *
     * @return array{slug: string, name: string}|null
     */
    public function selectedBrand(?string $slug): ?array
    {
        if ($slug === null) {
            return null;
        }

        $name = $slug === InquiryListFilters::NO_BRAND
            ? $this->noBrandName()
            : $this->brandRepository->nameBySlug($slug);

        return $name === null ? null : ['slug' => $slug, 'name' => $name];
    }

    /**
     * A search term made safe to put inside a LIKE pattern: `%` and `_` are the
     * reader's characters, not wildcards. The same escaping the stone search uses.
     */
    public function escapeSearch(?string $search): ?string
    {
        $search = $search === null ? '' : trim($search);

        return $search === '' ? null : str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $search);
    }
}
