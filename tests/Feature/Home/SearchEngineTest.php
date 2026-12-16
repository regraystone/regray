<?php

use App\Models\Brand;
use App\Models\Furniture;
use App\Models\Stone;
use Illuminate\Testing\TestResponse;

/** @return list<string> */
function sitemapUrls(TestResponse $response): array
{
    $xml = new SimpleXMLElement($response->getContent());
    $urls = [];

    foreach ($xml->url as $page) {
        $urls[] = (string) $page->loc;
    }

    return $urls;
}

/** @return array<string, mixed>|null */
function structuredData(TestResponse $response): ?array
{
    $found = preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $response->getContent(), $match);

    return $found === 1 ? json_decode($match[1], true, flags: JSON_THROW_ON_ERROR) : null;
}

it('points search engines to the sitemap and away from the dashboard', function (): void {
    $this->get('/robots.txt')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSeeText('Disallow: /dashboard')
        ->assertSeeText('Sitemap: '.route('sitemap'));

    // A file there would be sent in place of the route.
    expect(public_path('robots.txt'))->not->toBeFile()
        ->and(public_path('sitemap.xml'))->not->toBeFile();
});

it('lists every page a guest can open, and nothing hidden, archived or unpublished', function (): void {
    $brand = Brand::factory()->create(['slug' => 'regray-stone']);
    Stone::factory()->for($brand)->create(['slug' => 'calacatta']);
    Stone::factory()->for($brand)->create(['slug' => 'hidden-stone', 'is_active' => false]);
    Stone::factory()->for($brand)->create(['slug' => 'archived-stone'])->delete();
    Furniture::factory()->for($brand)->create(['slug' => 'alora']);
    Furniture::factory()->for($brand)->create(['slug' => 'hidden-piece', 'is_active' => false]);
    Stone::factory()->for(Brand::factory()->create(['slug' => 'hidden-brand', 'is_active' => false]))->create();
    $archived = Brand::factory()->create(['slug' => 'archived-brand']);
    Stone::factory()->for($archived)->create();
    $archived->forceFill(['archived_at' => now()])->save();
    makeShowcase(['slug' => 'ginza-one']);
    makeShowcase(['slug' => 'draft', 'is_published' => false, 'published_at' => null]);
    makeShowcase(['slug' => 'archived-project'])->delete();

    $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
    $urls = sitemapUrls($response);

    expect($urls)->toBe([
        route('home'),
        url('/our-brands'), url('/showroom'), url('/about'), url('/news'), url('/rewards'), url('/contact'),
        url('/terms'), url('/privacy'), url('/refund-policy'),
        url('/brands/regray-stone'),
        url('/brands/regray-stone/company-profile'),
        url('/brands/regray-stone/stones/calacatta'),
        url('/brands/regray-stone/furniture/alora'),
        url('/ginza-one'),
    ]);

    foreach ($urls as $url) {
        $this->get($url)->assertOk();
    }
});

it('says when a product last changed', function (): void {
    $this->travelTo('2026-12-16 09:00:00');
    Stone::factory()->create();

    expect($this->get('/sitemap.xml')->getContent())->toContain('<lastmod>'.now()->toAtomString().'</lastmod>');
});

it('gives a product\'s path from Our brands, each step a full address', function (): void {
    $brand = Brand::factory()->create(['slug' => 'regray-stone', 'name' => 'Regray Stone']);
    Stone::factory()->for($brand)->create(['slug' => 'calacatta', 'name' => 'Calacatta']);

    $url = url('/brands/regray-stone/stones/calacatta');
    $page = structuredData($this->get($url)->assertOk())['@graph'][0];

    expect($page)->toMatchArray(['@type' => 'WebPage', 'url' => $url, 'name' => 'Calacatta'])
        ->and($page['breadcrumb']['itemListElement'])->toBe([
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Our brands', 'item' => url('/our-brands')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Regray Stone', 'item' => url('/brands/regray-stone')],
            ['@type' => 'ListItem', 'position' => 3, 'name' => 'Calacatta', 'item' => $url],
        ]);
});

it('gives a brand, furniture and project page its path too', function (string $path, array $names): void {
    $brand = Brand::factory()->create(['slug' => 'regray-stone', 'name' => 'Regray Stone']);
    Furniture::factory()->for($brand)->create(['slug' => 'alora', 'name' => 'Alora']);
    makeShowcase(['slug' => 'ginza-one', 'name' => 'Ginza One']);

    $page = structuredData($this->get($path)->assertOk())['@graph'][0];

    expect(array_column($page['breadcrumb']['itemListElement'], 'name'))->toBe($names);
})->with([
    'brand' => ['/brands/regray-stone', ['Our brands', 'Regray Stone']],
    'company profile' => ['/brands/regray-stone/company-profile', ['Our brands', 'Regray Stone', 'Regray Stone company profile']],
    'furniture' => ['/brands/regray-stone/furniture/alora', ['Our brands', 'Regray Stone', 'Alora']],
    'project' => ['/ginza-one', ['News', 'Ginza One']],
]);

it('introduces the company on the landing, About and Contact pages only', function (): void {
    foreach (['/', '/about', '/contact'] as $path) {
        expect(structuredData($this->get($path)->assertOk())['@graph'][0])->toMatchArray([
            '@type' => 'HomeGoodsStore',
            'name' => 'Regray Design Group',
            'telephone' => '+639454361056',
            'url' => route('home'),
        ]);
    }

    expect(structuredData($this->get('/showroom')->assertOk()))->toBeNull()
        ->and(structuredData($this->get('/login')->assertOk()))->toBeNull();
});

it('keeps a name from closing the tag it is written in', function (): void {
    $name = 'Stone</script><script>alert(1)</script>';
    Brand::factory()->create(['slug' => 'odd', 'name' => $name]);

    $response = $this->get('/brands/odd')->assertOk()->assertDontSee('<script>alert(1)', false);

    expect(structuredData($response)['@graph'][0]['name'])->toBe($name);
});

it('tells search engines the same company details the pages show', function (): void {
    $shown = (string) file_get_contents(resource_path('js/components/public/public-links.ts'));
    $company = config('company');

    foreach ([
        $company['registered_name'], $company['email'], $company['phone'], $company['price_range'],
        "{$company['address']['street']}, {$company['address']['city']}", ...$company['socials'],
    ] as $detail) {
        expect($shown)->toContain($detail);
    }

    expect($shown)->toContain('10AM to 6PM')
        ->and($company['hours'])->toBe(['opens' => '10:00', 'closes' => '18:00'])
        ->and(substr_count($shown, "\n        href: 'https://"))->toBe(count($company['socials']));
});
