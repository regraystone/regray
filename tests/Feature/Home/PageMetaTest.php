<?php

use App\Models\Brand;
use App\Models\Furniture;
use App\Models\Showcase;
use App\Models\Stone;
use App\Support\PageMeta;
use Database\Seeders\BrandSeeder;
use Database\Seeders\DetailFieldSeeder;
use Database\Seeders\EdgeProfileSeeder;
use Database\Seeders\FurnitureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ServiceSeeder;
use Database\Seeders\ServiceStoneTypeSeeder;
use Database\Seeders\ServiceTypeSeeder;
use Database\Seeders\ShowcaseCategorySeeder;
use Database\Seeders\ShowcaseSeeder;
use Database\Seeders\StoneSeeder;
use Illuminate\Testing\TestResponse;

/*
 * The title, description and link preview a page sends in its HTML, read by
 * search engines and by Facebook and Viber, which never run the page.
 */
beforeEach(function (): void {
    $this->seed([
        RolePermissionSeeder::class,
        BrandSeeder::class,
        StoneSeeder::class,
        EdgeProfileSeeder::class,
        ServiceTypeSeeder::class,
        DetailFieldSeeder::class,
        ServiceSeeder::class,
        ServiceStoneTypeSeeder::class,
        FurnitureSeeder::class,
        ShowcaseCategorySeeder::class,
        ShowcaseSeeder::class,
    ]);
});

/** Asserts the page's HTML carries this title, description and preview image. */
function assertPageMeta(TestResponse $response, string $title, string $description, string $image): void
{
    $fullTitle = e($title.' - '.config('app.name'));

    $response->assertOk()
        ->assertSee("<title>{$fullTitle}</title>", false)
        ->assertSee('<meta property="og:title" content="'.$fullTitle.'">', false)
        ->assertSee('<meta name="description" content="'.e($description), false)
        ->assertSee('<meta property="og:description" content="'.e($description), false)
        ->assertSee('<meta property="og:image" content="'.$image, false);
}

test('the landing and company pages each send their own title, description and preview', function (string $route, string $title, string $description, string $image): void {
    assertPageMeta($this->get(route($route)), $title, $description, asset($image));
})->with([
    'home' => ['home', 'Architecture of living', 'Natural stone, kitchens and interiors for your home.', 'images/regray-wall-cladding.jpg'],
    'our brands' => ['company.brands', 'Our brands', 'Every brand. One platform.', 'images/regray-wall-cladding.jpg'],
    'showroom' => ['company.showroom', 'Showroom', 'Visit our showroom in Makati', 'images/regray-showroom.jpg'],
    'about' => ['company.about', 'About Regray', 'Regray brings natural stone, kitchens and interiors', 'images/regray-slabs.jpg'],
    'news' => ['company.news', 'News', 'Homes and spaces Regray has recently finished', 'images/regray-wall-cladding.jpg'],
    'contact' => ['company.contact', 'Contact', 'Call, email or visit Regray Design Group', 'images/regray-lounge.jpg'],
    'rewards' => ['company.rewards', 'Regray Rewards', 'A lifetime membership across Regray brands.', 'images/regray-slabs.jpg'],
    'terms' => ['company.terms', 'Terms & Conditions', 'The terms for using the Regray Design Group website', 'images/regray-wall-cladding.jpg'],
    'privacy' => ['company.privacy', 'Privacy Policy', 'How Regray Design Group collects, uses, shares and protects', 'images/regray-wall-cladding.jpg'],
    'refund policy' => ['company.refunds', 'Return & Refund Policy', 'How Regray Design Group handles cancellations, returns', 'images/regray-wall-cladding.jpg'],
]);

test('a stone page previews the stone, its type and its photo', function (): void {
    $stone = Stone::query()->where('is_active', true)->with('type')->orderBy('sort_order')->firstOrFail();

    $response = $this->get(route('brands.stones.show', ['brand' => 'regray-stone', 'stone' => $stone->slug]));

    assertPageMeta($response, $stone->name, "{$stone->name}, {$stone->type->name} from {$stone->origin}", asset('storage/'.$stone->thumbnail_path));
    $response->assertSee('<meta property="og:type" content="product">', false);
});

test('a brand page previews its tagline and photo, and its company profile too', function (): void {
    $brand = Brand::query()->where('slug', 'regray-stone')->firstOrFail();

    assertPageMeta($this->get(route('brands.show', ['brand' => $brand->slug])), $brand->name, (string) $brand->tagline, asset('storage/'.$brand->thumbnail_path));
    assertPageMeta($this->get(route('brands.company-profile', ['brand' => $brand->slug])), "{$brand->name} company profile", (string) $brand->tagline, asset('storage/'.$brand->thumbnail_path));
});

test('a furniture page previews the piece', function (): void {
    $furniture = Furniture::query()->where('slug', 'alora')->firstOrFail();
    $description = $furniture->description ?? "{$furniture->name} by {$furniture->brand->name}";

    assertPageMeta($this->get(route('brands.furniture.show', ['brand' => 'regray-stone', 'furniture' => 'alora'])), $furniture->name, mb_substr($description, 0, 60), asset('storage/'.$furniture->thumbnail_path));
});

test('a showcase page previews the project', function (): void {
    $showcase = Showcase::query()->where('is_published', true)->firstOrFail();

    assertPageMeta($this->get(route('stone.show', ['slug' => $showcase->slug])), $showcase->name, "{$showcase->name}, {$showcase->location}.", asset('storage/'.$showcase->thumbnail_path));
});

test('a page with nothing of its own sends the site name, the general description and the default preview', function (): void {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('<title>'.e(config('app.name')).'</title>', false)
        ->assertSee('<meta name="description" content="'.e(PageMeta::DEFAULT_DESCRIPTION).'">', false)
        ->assertSee('<meta property="og:image" content="'.asset(PageMeta::DEFAULT_IMAGE).'">', false);
});

test('a description is cut to fit a search result, and quotes in a name cannot break the tags', function (): void {
    $brand = Brand::query()->where('slug', 'regray-stone')->firstOrFail();
    $brand->update(['name' => 'The "Best" Stone']);

    $meta = new PageMeta(description: str_repeat('Polished marble slabs. ', 20));

    expect(mb_strlen($meta->description))->toBeLessThanOrEqual(PageMeta::DESCRIPTION_LIMIT)
        ->and($meta->description)->toEndWith('...');

    $this->get(route('brands.show', ['brand' => $brand->slug]))
        ->assertSee('<meta property="og:title" content="The &quot;Best&quot; Stone - '.e(config('app.name')).'">', false);
});
