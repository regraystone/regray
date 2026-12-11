<?php

namespace App\Http\Controllers\Saved;

use App\Http\Controllers\Controller;
use App\Http\Requests\Saved\SavedFolderPieceRequest;
use App\Http\Requests\Saved\SavedFolderRequest;
use App\Http\Resources\FurnitureCardResource;
use App\Http\Resources\StoneCardResource;
use App\Models\User;
use App\Services\SavedFolderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A client's folders of saved pieces (SavedFolderService). The "Save to"
 * sheet the heart opens lists them, makes one and puts a piece in or out
 * through the JSON routes, each answering with the folders as they now are;
 * a folder's own page renames and deletes it. Only the client's own folders
 * are found: anyone else's is not found.
 */
class SavedFolderController extends Controller
{
    public function __construct(
        public readonly SavedFolderService $folders,
    ) {}

    /** The folders, and whether the named piece, if any, is in each. */
    public function index(SavedFolderPieceRequest $request): JsonResponse
    {
        return response()->json(['folders' => $this->folders->listFor($this->user($request), $request->kind(), $request->slug())]);
    }

    public function store(SavedFolderRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $folder = $this->folders->create($user, $request->name(), $request->kind(), $request->slug());

        return response()->json([
            'folder' => ['id' => $folder->id, 'name' => $folder->name],
            'folders' => $this->folders->listFor($user, $request->kind(), $request->slug()),
        ], 201);
    }

    public function show(Request $request, int $folder): Response
    {
        $found = $this->folders->findFor($this->user($request), $folder);
        $pieces = $this->folders->piecesOf($found);

        return Inertia::render('saved-folder', [
            'folder' => ['id' => $found->id, 'name' => $found->name],
            'folderStones' => StoneCardResource::collection($pieces['stones']),
            'folderFurniture' => FurnitureCardResource::collection($pieces['furniture']),
        ]);
    }

    public function update(SavedFolderRequest $request, int $folder): RedirectResponse
    {
        $this->folders->rename($this->folders->findFor($this->user($request), $folder), $request->name());

        return back();
    }

    public function destroy(Request $request, int $folder): RedirectResponse
    {
        $this->folders->delete($this->folders->findFor($this->user($request), $folder));

        return to_route('saved.index', ['view' => 'boards']);
    }

    public function addPiece(SavedFolderPieceRequest $request, int $folder): JsonResponse
    {
        $user = $this->user($request);
        $this->folders->addPiece($user, $this->folders->findFor($user, $folder), (string) $request->kind(), (string) $request->slug());

        return response()->json(['folders' => $this->folders->listFor($user, $request->kind(), $request->slug())]);
    }

    public function removePiece(SavedFolderPieceRequest $request, int $folder): JsonResponse
    {
        $user = $this->user($request);
        $this->folders->removePiece($this->folders->findFor($user, $folder), (string) $request->kind(), (string) $request->slug());

        return response()->json(['folders' => $this->folders->listFor($user, $request->kind(), $request->slug())]);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
