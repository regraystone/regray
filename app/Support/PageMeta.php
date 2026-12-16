<?php

namespace App\Support;

use App\Models\Brand;
use Illuminate\Support\Str;

/**
 * What a page says about itself before any JavaScript runs: the title, the
 * description search engines show under it, and the image, title and
 * description a shared link previews with (Facebook, Viber, Messenger read
 * these from the HTML and never run the page). A controller hands one to the
 * page with `->withViewData('meta', ...)`; app.blade.php writes the tags, and
 * falls back to `PageMeta::default()` on a page that has none.
 *
 * `structuredData()` is the same page described for search engines alone
 * (schema.org JSON-LD): the pages above it, which Google shows in place of
 * the address, and Regray itself on the pages about the company. A product is
 * described as a page, not as a schema.org Product: Google refuses one with no
 * price or review, and Regray shows neither.
 */
final readonly class PageMeta
{
    /** Search results cut a description off at about this many characters. */
    public const DESCRIPTION_LIMIT = 160;

    /** The preview image for a page without a photo of its own: the landing page's wall-cladding project. */
    public const DEFAULT_IMAGE = 'images/regray-wall-cladding.jpg';

    public const DEFAULT_DESCRIPTION = 'Natural stone, kitchens and furniture from Regray Stone and trusted European brands, with one team to help you choose, measure and install.';

    public string $description;

    /**
     * @param  string|null  $title  The page's own title, as its `<Head title>` gives it; the site name is added after it, as the browser shows it.
     * @param  string|null  $image  The preview image: a full URL, or a path under public/.
     * @param  list<array{name: string, url: string}>  $parents  The pages above this one, highest first.
     * @param  bool  $aboutCompany  Whether the page introduces Regray, so it also carries the company's details (config/company.php).
     */
    public function __construct(
        public ?string $title = null,
        ?string $description = null,
        public ?string $image = null,
        public string $type = 'website',
        public array $parents = [],
        public bool $aboutCompany = false,
    ) {
        $plain = Str::squish(strip_tags((string) $description));
        $plain = $plain !== '' ? $plain : self::DEFAULT_DESCRIPTION;

        $this->description = mb_strlen($plain) <= self::DESCRIPTION_LIMIT
            ? $plain
            : rtrim(Str::limit($plain, self::DESCRIPTION_LIMIT - 3, '', preserveWords: true), ' .,;:').'...';
    }

    public static function default(): self
    {
        return new self;
    }

    /** The title as the browser tab shows it: "Showroom - Regray", or the site name alone. */
    public function fullTitle(): string
    {
        $siteName = (string) config('app.name');

        return $this->title !== null && $this->title !== '' ? "{$this->title} - {$siteName}" : $siteName;
    }

    /**
     * The pages above one of a brand's: Our brands, then the brand itself for
     * its products and its Company profile.
     *
     * @return list<array{name: string, url: string}>
     */
    public static function brandTrail(?Brand $brand = null): array
    {
        return [
            ['name' => 'Our brands', 'url' => route('company.brands')],
            ...($brand === null ? [] : [['name' => $brand->name, 'url' => route('brands.show', ['brand' => $brand->slug])]]),
        ];
    }

    /** The preview image as a full URL, which link previews need. */
    public function imageUrl(): string
    {
        $image = $this->image ?? self::DEFAULT_IMAGE;

        return Str::startsWith($image, ['http://', 'https://']) ? $image : asset($image);
    }

    /**
     * The page for search engines, as a schema.org graph, or null for a page
     * with nothing to add to its tags.
     *
     * @param  string  $url  The page's own full URL.
     * @return array<string, mixed>|null
     */
    public function structuredData(string $url): ?array
    {
        $graph = [];

        if ($this->aboutCompany) {
            $graph[] = $this->company();
        }

        if ($this->parents !== [] && $this->title !== null) {
            $graph[] = [
                '@type' => 'WebPage',
                '@id' => $url,
                'url' => $url,
                'name' => $this->title,
                'description' => $this->description,
                'primaryImageOfPage' => ['@type' => 'ImageObject', 'url' => $this->imageUrl()],
                'breadcrumb' => $this->breadcrumb([...$this->parents, ['name' => $this->title, 'url' => $url]]),
            ];
        }

        return $graph === [] ? null : ['@context' => 'https://schema.org', '@graph' => $graph];
    }

    /**
     * @param  list<array{name: string, url: string}>  $trail
     * @return array<string, mixed>
     */
    private function breadcrumb(array $trail): array
    {
        return [
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(
                fn (int $index, array $page): array => ['@type' => 'ListItem', 'position' => $index + 1, 'name' => $page['name'], 'item' => $page['url']],
                array_keys($trail),
                $trail,
            ),
        ];
    }

    /**
     * Regray itself: a shop people can visit, which is how Google knows its
     * address, phone and hours.
     *
     * @return array<string, mixed>
     */
    private function company(): array
    {
        $company = config('company');

        return [
            '@type' => 'HomeGoodsStore',
            '@id' => route('home').'#company',
            'name' => $company['name'],
            'alternateName' => $company['also_known_as'],
            'legalName' => $company['registered_name'],
            'description' => self::DEFAULT_DESCRIPTION,
            'url' => route('home'),
            'logo' => asset('images/regray_icon.png'),
            'image' => asset('images/regray-showroom.jpg'),
            'email' => $company['email'],
            'telephone' => $company['phone'],
            'priceRange' => $company['price_range'],
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => $company['address']['street'],
                'addressLocality' => $company['address']['city'],
                'addressRegion' => $company['address']['region'],
                'addressCountry' => $company['address']['country'],
            ],
            'openingHoursSpecification' => [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
                'opens' => $company['hours']['opens'],
                'closes' => $company['hours']['closes'],
            ],
            'sameAs' => $company['socials'],
        ];
    }
}
