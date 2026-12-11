<?php

namespace App\Http\Controllers\Home;

use App\Actions\Home\ListBrandsAction;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\BrandCardResource;
use App\Http\Resources\LandingShowcaseResource;
use App\Services\ShowcaseService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The home page: the hero, the brands (each brand's page has its collection)
 * and Our Projects, the finished projects newest first, for those who may
 * open a project's page.
 */
class StoneController extends Controller
{
    /** The most projects Home lists. */
    public const PROJECTS = 24;

    public function __construct(
        public readonly ListBrandsAction $listBrands,
        public readonly ShowcaseService $showcases,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('home', [
            'brands' => Inertia::once(fn () => BrandCardResource::collection($this->listBrands->execute())->resolve($request)),
            'showcases' => Inertia::once(fn () => $request->user()?->can(Permission::HomeShowcasesView->value)
                ? LandingShowcaseResource::collection($this->showcases->latestPublished(self::PROJECTS))->resolve($request)
                : []),
        ]);
    }
}
