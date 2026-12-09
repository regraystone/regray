<?php

namespace App\Services;

use App\Http\Resources\ShowcaseCardResource;
use App\Models\Furniture;
use App\Models\SavedFolder;
use App\Models\Service;
use App\Models\Stone;
use App\Models\User;
use App\Repositories\Contracts\FurnitureRepositoryInterface;
use App\Repositories\Contracts\SavedFurnitureRepositoryInterface;
use App\Repositories\Contracts\SavedStoneRepositoryInterface;
use App\Repositories\Contracts\StoneRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A client's folders of saved pieces, as Pinterest has boards: made from the
 * "Save to" sheet the heart opens, or on the Saved page. A folder holds only
 * pieces its owner has saved: putting one in saves it, unsaving one takes it
 * out of every folder, and deleting a folder leaves its pieces saved. Like the
 * saved list, a folder shows only active pieces (one of an archived brand
 * stays, as history).
 *
 * A piece is named by its kind (`stone`, `furniture`) and slug, as the hearts
 * name it.
 */
class SavedFolderService
{
    /** How many of a folder's pictures make its cover. */
    private const COVER_PICTURES = 3;

    public function __construct(
        public readonly StoneRepositoryInterface $stoneRepository,
        public readonly FurnitureRepositoryInterface $furnitureRepository,
        public readonly SavedStoneRepositoryInterface $savedStoneRepository,
        public readonly SavedFurnitureRepositoryInterface $savedFurnitureRepository,
    ) {}

    /**
     * The client's folders, newest first, each with how many pieces it holds,
     * its cover (the pictures of its latest pieces) and, when a piece is
     * named, whether it is in it.
     *
     * @return list<array{id: int, name: string, count: int, covers: list<string>, hasPiece: bool}>
     */
    public function listFor(User $user, ?string $kind = null, ?string $slug = null): array
    {
        $folders = $user->savedFolders()
            ->with([
                // The stone's own flag only: one of an archived brand stays saved, as history.
                'stones' => fn (Relation $stones) => $stones->getQuery()->where('stones.is_active', true)->select(['stones.id', 'stones.slug', 'stones.thumbnail_path']),
                'furniture' => fn (Relation $furniture) => $furniture->getQuery()->where('furniture.is_active', true)->select(['furniture.id', 'furniture.slug', 'furniture.thumbnail_path']),
            ])
            ->latest('id')
            ->get();

        return array_values($folders->map(function (SavedFolder $folder) use ($kind, $slug): array {
            $pieces = $this->piecesNewestFirst($folder);

            return [
                'id' => $folder->id,
                'name' => $folder->name,
                'count' => count($pieces),
                'covers' => $this->covers($pieces),
                'hasPiece' => $kind !== null && $slug !== null && collect($pieces)->contains(
                    fn (Stone|Furniture $piece): bool => $piece->slug === $slug && ($kind === 'stone') === ($piece instanceof Stone),
                ),
            ];
        })->all());
    }

    /** The client's own folder, or not found: someone else's is never theirs to see. */
    public function findFor(User $user, int $id): SavedFolder
    {
        return $user->savedFolders()->findOrFail($id);
    }

    /**
     * A folder's active pieces, newest first, for its page.
     *
     * @return array{stones: Collection<int, Stone>, furniture: Collection<int, Furniture>}
     */
    public function piecesOf(SavedFolder $folder): array
    {
        return [
            'stones' => $folder->stones()
                ->where('stones.is_active', true)
                ->with(['type:id,slug,name,is_backlit', 'brand:id,slug,name,archived_at'])
                ->select(['stones.id', 'stones.brand_id', 'stones.stone_type_id', 'stones.slug', 'stones.name', 'stones.thumbnail_path'])
                ->orderByPivot('created_at', 'desc')
                ->get(),
            'furniture' => $folder->furniture()
                ->where('furniture.is_active', true)
                ->with(['brand:id,slug,name,archived_at', 'furnitureType:id,slug,name'])
                ->orderByPivot('created_at', 'desc')
                ->get(),
        ];
    }

    /**
     * What a folder's Request a quote fills in on Inquire (`?folder=`). Each
     * of its pieces of furniture is a product of its own, with the brand,
     * service and table answers its own Inquire picks, and with the folder's
     * stones that service offers already picked (`stones`): a stone that fits
     * two pieces is picked in both. The stones no piece takes (`looseStones`)
     * are picked together in one more product, whose service the client
     * chooses; a folder of stones alone is just that. `stones` are every one
     * of the folder's stones still offered, as the stone rows' cards need
     * them. Null for a folder that is not the client's, or holds nothing that
     * can be asked for.
     *
     * @return array{id: int, name: string, furniture: list<array{name: string, prefill: array{brand: string, serviceType: string, service: string, answers: array<string, string>}, stones: list<string>}>, stones: Collection<int, Stone>, looseStones: list<string>}|null
     */
    public function inquiryFill(User $user, mixed $id, FurnitureCustomizationService $customization): ?array
    {
        $folder = is_string($id) && ctype_digit($id) ? $user->savedFolders()->find((int) $id) : null;

        if ($folder === null) {
            return null;
        }

        $stones = Stone::query()
            ->active()
            ->whereIn('stones.id', $folder->stones()->select('stones.id'))
            ->with(['type:id,slug,name,is_backlit', 'brand:id,slug,name', 'variants.size', 'variants.thickness'])
            ->orderBy('stones.name')
            ->get();

        $furniture = [];
        $taken = [];

        foreach ($folder->furniture()->where('furniture.is_active', true)->orderByPivot('created_at')->get(['furniture.id', 'furniture.slug', 'furniture.name']) as $piece) {
            $prefill = $customization->inquiryPrefill($piece->slug);

            if ($prefill === null) {
                continue;
            }

            $fits = $this->stonesOfferedFor($prefill['service'], $stones);
            $taken = [...$taken, ...$fits];
            $furniture[] = ['name' => $piece->name, 'prefill' => $prefill, 'stones' => $fits];
        }

        if ($furniture === [] && $stones->isEmpty()) {
            return null;
        }

        return [
            'id' => $folder->id,
            'name' => $folder->name,
            'furniture' => $furniture,
            'stones' => $stones,
            'looseStones' => array_values(array_diff($stones->pluck('slug')->all(), $taken)),
        ];
    }

    /**
     * Which of these stones a service offers (the stone types it is made
     * from), by slug, in the stones' order.
     *
     * @param  Collection<int, Stone>  $stones
     * @return list<string>
     */
    private function stonesOfferedFor(string $serviceSlug, Collection $stones): array
    {
        $service = Service::query()->where('slug', $serviceSlug)->first();

        if ($service === null || $stones->isEmpty()) {
            return [];
        }

        $offered = Stone::query()->offeredFor($service)->whereIn('stones.id', $stones->modelKeys())->pluck('stones.slug')->all();

        return array_values(array_filter($stones->pluck('slug')->all(), fn (string $slug): bool => in_array($slug, $offered, true)));
    }

    /** A new folder, with the piece it was made for, if any, already in it. */
    public function create(User $user, string $name, ?string $kind = null, ?string $slug = null): SavedFolder
    {
        return DB::transaction(function () use ($user, $name, $kind, $slug): SavedFolder {
            if ($user->savedFolders()->count() >= SavedFolder::MAX_PER_USER) {
                throw ValidationException::withMessages(['name' => 'You can have up to '.SavedFolder::MAX_PER_USER.' folders. Delete one to make another.']);
            }

            $this->assertNameFree($user, $name);

            $folder = $user->savedFolders()->create(['name' => $name]);

            if ($kind !== null && $slug !== null) {
                $this->addPiece($user, $folder, $kind, $slug);
            }

            return $folder;
        });
    }

    public function rename(SavedFolder $folder, string $name): void
    {
        $this->assertNameFree($folder->user, $name, $folder->id);

        $folder->update(['name' => $name]);
    }

    /** The folder goes; its pieces stay saved. */
    public function delete(SavedFolder $folder): void
    {
        $folder->delete();
    }

    /** Puts a piece in the folder, saving it if it is not saved yet. */
    public function addPiece(User $user, SavedFolder $folder, string $kind, string $slug): void
    {
        $now = Carbon::now();

        if ($kind === 'stone') {
            $stone = $this->stoneRepository->findActiveSummaryBySlug($slug) ?? throw (new ModelNotFoundException)->setModel(Stone::class, [$slug]);
            $this->savedStoneRepository->attach($user, $stone);
            $folder->stones()->syncWithoutDetaching([$stone->id => ['created_at' => $now]]);

            return;
        }

        $piece = $this->furnitureRepository->findActiveBySlug($slug) ?? throw (new ModelNotFoundException)->setModel(Furniture::class, [$slug]);
        $this->savedFurnitureRepository->attach($user, $piece);
        $folder->furniture()->syncWithoutDetaching([$piece->id => ['created_at' => $now]]);
    }

    /** Takes a piece out of the folder; it stays saved. Taking out one not in it is not an error. */
    public function removePiece(SavedFolder $folder, string $kind, string $slug): void
    {
        if ($kind === 'stone') {
            $folder->stones()->detach(Stone::query()->where('slug', $slug)->pluck('id')->all());

            return;
        }

        $folder->furniture()->detach(Furniture::query()->where('slug', $slug)->pluck('id')->all());
    }

    /** An unsaved stone leaves every one of the client's folders. */
    public function forgetStone(User $user, Stone $stone): void
    {
        DB::table('saved_folder_stones')
            ->whereIn('saved_folder_id', $user->savedFolders()->select('id'))
            ->where('stone_id', $stone->id)
            ->delete();
    }

    /** An unsaved piece of furniture leaves every one of the client's folders. */
    public function forgetFurniture(User $user, Furniture $piece): void
    {
        DB::table('saved_folder_furniture')
            ->whereIn('saved_folder_id', $user->savedFolders()->select('id'))
            ->where('furniture_id', $piece->id)
            ->delete();
    }

    /**
     * A folder's pieces, stones and furniture together, the latest put in first.
     *
     * @return list<Stone|Furniture>
     */
    private function piecesNewestFirst(SavedFolder $folder): array
    {
        /** @var list<Stone|Furniture> $pieces */
        $pieces = [...$folder->stones->all(), ...$folder->furniture->all()];

        usort($pieces, fn (Stone|Furniture $left, Stone|Furniture $right): int => $this->addedAt($right) <=> $this->addedAt($left));

        return $pieces;
    }

    /**
     * The pictures of a folder's latest pieces, for its cover.
     *
     * @param  list<Stone|Furniture>  $pieces
     * @return list<string>
     */
    private function covers(array $pieces): array
    {
        $covers = [];

        foreach ($pieces as $piece) {
            if ($piece->thumbnail_path !== null && count($covers) < self::COVER_PICTURES) {
                $covers[] = ShowcaseCardResource::resolveThumbnailUrl($piece->thumbnail_path);
            }
        }

        return $covers;
    }

    private function addedAt(Stone|Furniture $piece): string
    {
        /** @var object{created_at: string} $pivot */
        $pivot = $piece->getRelation('pivot');

        return (string) $pivot->created_at;
    }

    /** Two of one client's folders never share a name, whatever its capitals. */
    private function assertNameFree(User $user, string $name, ?int $except = null): void
    {
        $taken = $user->savedFolders()
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($except !== null, fn (Builder $query) => $query->whereKeyNot($except))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => "You already have a folder called \"{$name}\"."]);
        }
    }
}
