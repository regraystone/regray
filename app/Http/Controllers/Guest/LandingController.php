<?php

namespace App\Http\Controllers\Guest;

use App\Actions\Home\ListBrandsAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\LandingBrandResource;
use App\Http\Resources\LandingShowcaseResource;
use App\Services\ShowcaseService;
use App\Support\PageMeta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The landing page: Regray, the platform, introduced with its brands and the
 * projects it has finished (Our projects: the latest published showcases);
 * signed-in users redirect to their role home. Its News section is one
 * general photo that leads to the News page.
 */
class LandingController extends Controller
{
    /** How many finished showcases Our projects shows. */
    public const PROJECTS = 6;

    public function __construct(
        public readonly ListBrandsAction $listBrands,
        public readonly ShowcaseService $showcases,
    ) {}

    public function index(Request $request): Response|RedirectResponse
    {
        if ($request->user()) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('landing', [
            'brands' => Inertia::once(fn () => LandingBrandResource::collection($this->listBrands->execute())->resolve($request)),
            'showcases' => LandingShowcaseResource::collection($this->showcases->latestPublished(self::PROJECTS))->resolve($request),
        ])->withViewData('meta', new PageMeta(
            title: 'Architecture of living',
            description: 'Natural stone, kitchens and interiors for your home. See Regray Stone and trusted European brands, visit our Makati showroom, or sign up to send a request.',
            aboutCompany: true,
        ));
    }
}
