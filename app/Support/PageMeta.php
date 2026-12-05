<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * What a page says about itself before any JavaScript runs: the title, the
 * description search engines show under it, and the image, title and
 * description a shared link previews with (Facebook, Viber, Messenger read
 * these from the HTML and never run the page). A controller hands one to the
 * page with `->withViewData('meta', ...)`; app.blade.php writes the tags, and
 * falls back to `PageMeta::default()` on a page that has none.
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
     */
    public function __construct(
        public ?string $title = null,
        ?string $description = null,
        public ?string $image = null,
        public string $type = 'website',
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

    /** The preview image as a full URL, which link previews need. */
    public function imageUrl(): string
    {
        $image = $this->image ?? self::DEFAULT_IMAGE;

        return Str::startsWith($image, ['http://', 'https://']) ? $image : asset($image);
    }
}
