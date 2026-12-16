<?php

namespace App\Http\Controllers\Guest;

use App\Actions\Home\CompanyFactsAction;
use App\Actions\Home\ListBrandsAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\LandingBrandResource;
use App\Http\Resources\LandingShowcaseResource;
use App\Services\ShowcaseService;
use App\Support\PageMeta;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The company pages the public header's menu opens, for everyone, signed in
 * or not: the brands by category, the showroom, Regray's story and how to
 * reach the team. The words on them are in the pages; the brands, showcases
 * and figures come from the catalog.
 */
class CompanyPageController extends Controller
{
    /** How many finished showcases the showroom's gallery shows: as many as News tells. */
    private const GALLERY_SHOWCASES = 12;

    /** How many finished showcases the News page tells. */
    private const NEWS_STORIES = 12;

    public function __construct(
        public readonly ListBrandsAction $listBrands,
        public readonly ShowcaseService $showcases,
        public readonly CompanyFactsAction $facts,
    ) {}

    public function brands(Request $request): Response
    {
        return Inertia::render('company/brands', [
            'brands' => $this->brandsFor($request),
        ])->withViewData('meta', new PageMeta(
            title: 'Our brands',
            description: 'Every brand. One platform. Regray Stone and leading European makers of surfaces, kitchens, wardrobes, doors and furniture, under one roof.',
        ));
    }

    public function showroom(Request $request): Response
    {
        return Inertia::render('company/showroom', [
            'showcases' => LandingShowcaseResource::collection($this->showcases->latestPublished(self::GALLERY_SHOWCASES))->resolve($request),
        ])->withViewData('meta', new PageMeta(
            title: 'Showroom',
            description: 'Visit our showroom in Makati to see and touch real stone slabs, from quartzite and marble to backlit onyx, and talk to our team about your home.',
            image: 'images/regray-showroom.jpg',
        ));
    }

    public function about(Request $request): Response
    {
        return Inertia::render('company/about', [
            'brands' => $this->brandsFor($request),
            'facts' => $this->facts->execute(),
        ])->withViewData('meta', new PageMeta(
            title: 'About Regray',
            description: 'Regray brings natural stone, kitchens and interiors together in one place, with one showroom and one team to help you from the first idea to the finished room.',
            image: 'images/regray-slabs.jpg',
            aboutCompany: true,
        ));
    }

    /**
     * News: the latest finished showcases told as stories, beside the Regray
     * Journal and the social accounts. The system holds no other news.
     */
    public function news(Request $request): Response
    {
        return Inertia::render('company/news', [
            'stories' => LandingShowcaseResource::collection($this->showcases->latestPublished(self::NEWS_STORIES))->resolve($request),
        ])->withViewData('meta', new PageMeta(
            title: 'News',
            description: 'Homes and spaces Regray has recently finished across the Philippines, in natural stone, kitchens and furniture.',
        ));
    }

    /**
     * Regray Rewards, for everyone: the tiers, benefits and rewards, and an
     * invitation to sign up. A signed-in client reads their own points on
     * the dashboard's Rewards page.
     */
    public function rewards(): Response
    {
        return Inertia::render('company/rewards')->withViewData('meta', new PageMeta(
            title: 'Regray Rewards',
            description: 'A lifetime membership across Regray brands. Earn points on every purchase, unlock exclusive benefits as your membership grows, and redeem them for product, delivery and installation credits.',
            image: 'images/regray-slabs.jpg',
        ));
    }

    public function contact(): Response
    {
        return Inertia::render('company/contact')->withViewData('meta', new PageMeta(
            title: 'Contact',
            description: 'Call, email or visit Regray Design Group at our showroom in Makati. Our team will help you with natural stone, kitchens and furniture for your home.',
            image: 'images/regray-lounge.jpg',
            aboutCompany: true,
        ));
    }

    /**
     * The Terms & Conditions, Privacy Policy and Return & Refund Policy, each
     * on its own page: PayMongo asks every merchant's website to show all
     * three. The wording is in the page (components/public/legal-documents).
     */
    public function terms(): Response
    {
        return $this->legal('terms', 'Terms & Conditions', 'The terms for using the Regray Design Group website, client accounts, quotations, payments, delivery and installation.');
    }

    public function privacy(): Response
    {
        return $this->legal('privacy', 'Privacy Policy', 'How Regray Design Group collects, uses, shares and protects your personal information, and your rights under the Data Privacy Act of 2012.');
    }

    public function refunds(): Response
    {
        return $this->legal('refunds', 'Return & Refund Policy', 'How Regray Design Group handles cancellations, returns, defects and refunds, including payments made online.');
    }

    private function legal(string $document, string $title, string $description): Response
    {
        return Inertia::render('company/legal', [
            'document' => $document,
        ])->withViewData('meta', new PageMeta(title: $title, description: $description));
    }

    /** @return array<int, array<string, mixed>> */
    private function brandsFor(Request $request): array
    {
        return LandingBrandResource::collection($this->listBrands->execute())->resolve($request);
    }
}
