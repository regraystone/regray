<?php

namespace App\Http\Controllers\BackJob;

use App\Http\Controllers\Controller;
use App\Http\Responses\FileDisposition;
use App\Models\User;
use App\Repositories\Contracts\BackJobRepositoryInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * One file of a back job, for whoever reads the back job: staff only, as a
 * back job is. By its generated `stored_name`, as an inquiry's files are
 * (Quote\InquiryFileController, whose answers this keeps): a back job the
 * reader cannot open and a missing file are the same 404.
 */
class BackJobFileController extends Controller
{
    public function __construct(
        public readonly BackJobRepositoryInterface $backJobs,
    ) {}

    public function show(Request $request, string $reference, string $storedName): Response|RedirectResponse|StreamedResponse
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $backJob = $this->backJobs->findVisibleByReference($viewer, $reference) ?? abort(404);
        $file = $backJob->files->firstWhere('stored_name', $storedName) ?? abort(404);
        $download = $request->boolean('download');

        if (! $download && ! $file->isPreviewable()) {
            abort(415);
        }

        $disk = Storage::disk($file->disk);

        if (! $disk->exists($file->path)) {
            Log::warning('A back job file is missing from its disk.', ['backJob' => $backJob->reference, 'file' => $file->id]);

            abort(404);
        }

        $headers = [
            'Content-Type' => $file->mime_type,
            'Content-Disposition' => FileDisposition::for($file->original_name, $download),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];

        if ($request->isMethod('HEAD')) {
            return response('', 200, [...$headers, 'Content-Length' => (string) $file->size_bytes]);
        }

        if (config("filesystems.disks.{$file->disk}.driver") === 's3') {
            $url = $disk->temporaryUrl($file->path, now()->addMinutes((int) config('inquiry.file_link_minutes')), [
                'ResponseContentType' => $file->mime_type,
                'ResponseContentDisposition' => $headers['Content-Disposition'],
            ]);

            return redirect()->away($url)->header('Cache-Control', 'private, no-store');
        }

        return $disk->response($file->path, $file->original_name, $headers);
    }
}
