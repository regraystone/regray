<?php

namespace App\Data;

use App\Enums\InquiryStatusGroup;
use App\Enums\QuoteTab;

final readonly class InquiryListFilters
{
    public const SORT_NEWEST = 'newest';

    public const SORT_OLDEST = 'oldest';

    /** The `brand` that names the inquiries with no brand yet: no stones, and no brand picked. */
    public const NO_BRAND = 'none';

    public function __construct(
        public ?string $search = null,
        /** The Quote list tab; null is all of them. */
        public ?InquiryStatusGroup $status = null,
        public string $sort = self::SORT_NEWEST,
        public int $page = 1,
        /** The Quotations page's tab (Pending, Quoted, Accepted); null is All. */
        public ?QuoteTab $tab = null,
        /**
         * The Quotations page's brand: a brand's slug, NO_BRAND, or null for
         * every brand. An inquiry is under the brand of each of its stones, or,
         * with no stones yet, each brand the client picked.
         */
        public ?string $brand = null,
    ) {}

    /** The same filters for every brand: the Quotations page's list of brands. */
    public function withoutBrand(): self
    {
        return new self($this->search, $this->status, $this->sort, $this->page, $this->tab);
    }
}
