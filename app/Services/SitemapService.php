<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Furniture;
use App\Models\Showcase;
use App\Models\Stone;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Every page a guest may open, for search engines: the landing and company
 * pages, each active brand with its products, and the published showcases.
 * Read from the catalog each time, so a product added, hidden or archived is
 * in or out of it at once.
 */
class SitemapService
{
    /** The pages that are always there, by route name. */
    private const PAGES = [
        'home', 'company.brands', 'company.showroom', 'company.about', 'company.news', 'company.rewards',
        'company.contact', 'company.terms', 'company.privacy', 'company.refunds',
    ];

    /**
     * Each page's full address, and when it last changed where the catalog knows.
     *
     * @return Collection<int, array{url: string, updatedAt: string|null}>
     */
    public function pages(): Collection
    {
        return collect(self::PAGES)
            ->map(fn (string $route): array => $this->page(route($route)))
            ->concat($this->brandPages())
            ->concat($this->showcasePages());
    }

    /**
     * Each active brand's page, its Company profile if it has one, and its
     * active products. A hidden brand's pages are a 404, its products' too.
     *
     * @return Collection<int, array{url: string, updatedAt: string|null}>
     */
    private function brandPages(): Collection
    {
        $products = ['id', 'brand_id', 'slug', 'updated_at'];

        return Brand::query()
            ->active()
            ->with([
                'stones' => fn ($stones) => $stones->select($products)->where('is_active', true)->orderBy('sort_order')->orderBy('id'),
                'furniture' => fn ($furniture) => $furniture->select($products)->where('is_active', true)->orderBy('sort_order')->orderBy('id'),
            ])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'slug', 'updated_at'])
            ->toBase()
            ->flatMap(fn (Brand $brand): array => [
                $this->page(route('brands.show', ['brand' => $brand->slug]), $brand->updated_at),
                ...($brand->hasCompanyProfile()
                    ? [$this->page(route('brands.company-profile', ['brand' => $brand->slug]), $brand->updated_at)]
                    : []),
                ...$brand->stones->map(fn (Stone $stone): array => $this->page(
                    route('brands.stones.show', ['brand' => $brand->slug, 'stone' => $stone->slug]),
                    $stone->updated_at,
                ))->all(),
                ...$brand->furniture->map(fn (Furniture $piece): array => $this->page(
                    route('brands.furniture.show', ['brand' => $brand->slug, 'furniture' => $piece->slug]),
                    $piece->updated_at,
                ))->all(),
            ]);
    }

    /** @return Collection<int, array{url: string, updatedAt: string|null}> */
    private function showcasePages(): Collection
    {
        return Showcase::query()
            ->published()
            ->orderByDesc('completed_year')
            ->orderByDesc('id')
            ->get(['id', 'slug', 'updated_at'])
            ->toBase()
            ->map(fn (Showcase $showcase): array => $this->page(route('stone.show', ['slug' => $showcase->slug]), $showcase->updated_at));
    }

    /** @return array{url: string, updatedAt: string|null} */
    private function page(string $url, ?CarbonInterface $updatedAt = null): array
    {
        return ['url' => $url, 'updatedAt' => $updatedAt?->toAtomString()];
    }
}
