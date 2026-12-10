<?php

namespace App\Http\Controllers\Assistant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assistant\SaveQuotationLetterRequest;
use App\Http\Responses\FileDisposition;
use App\Models\QuotationLetter;
use App\Models\Stone;
use App\Models\User;
use App\Services\QuotationLetter\QuotationLetterPdf;
use App\Services\QuotationLetter\QuotationLetterRenderer;
use App\Services\QuotationLetter\QuotationLetterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * A quotation letter's editor, opened from its card in the AI Assistant's
 * chat (letters are drafted there). It shows the letter's PDF and lets each
 * value be changed where it is printed: every change is sent to preview() and the
 * PDF written again, unsaved, until Save. A letter the reader may not open
 * is a 404, the same as one that does not exist (QuotationLetterPolicy).
 */
class QuotationLetterController extends Controller
{
    public function __construct(
        private readonly QuotationLetterService $letters,
        private readonly QuotationLetterPdf $pdf,
    ) {}

    public function show(Request $request, QuotationLetter $letter): Response
    {
        $this->authorizeOr404($request, $letter);
        $letter->load(['inquiry:id,reference,name', 'preparers', 'stones', 'areas.items']);

        return Inertia::render('ai-assistant-quotation', [
            'letter' => [
                'id' => $letter->id,
                'reference' => $letter->inquiry->reference,
                'project' => $letter->inquiry->name,
                'version' => $letter->version,
                'conversationId' => $letter->assistant_conversation_id,
                'renderedAt' => $letter->rendered_at?->toIso8601String(),
                'data' => $this->letters->data($letter),
            ],
            'stoneOptions' => Stone::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'origin'])
                ->map(fn (Stone $stone): array => ['id' => $stone->id, 'name' => $stone->name, 'origin' => $stone->origin])
                ->values(),
        ]);
    }

    public function update(SaveQuotationLetterRequest $request, QuotationLetter $letter): RedirectResponse
    {
        $this->authorizeOr404($request, $letter);
        $letter = $this->letters->save($letter, $request->letter());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Quotation letter saved (version {$letter->version})."]);

        return back();
    }

    /**
     * The letter as the editor has it, unsaved: its PDF with the template's
     * grey placeholders where a value is blank, where each value was written
     * (for the editor to put its fields over), its sums and what is missing.
     */
    public function preview(SaveQuotationLetterRequest $request, QuotationLetter $letter): JsonResponse
    {
        $this->authorizeOr404($request, $letter);
        $data = $request->letter();
        $built = $this->pdf->build($data, markers: true);

        return response()->json([
            'pdf' => base64_encode($built['pdf']),
            'pages' => $built['pages'],
            'fields' => $built['fields'],
            'totals' => $this->letters->totals($data),
            'missing' => $this->letters->missing($data),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** The saved letter's PDF: shown, or saved with `?download=1`. */
    public function pdf(Request $request, QuotationLetter $letter): HttpResponse
    {
        $this->authorizeOr404($request, $letter);
        $path = $letter->pdf_path;
        $disk = Storage::disk(config()->string('quotation-letters.disk'));

        if ($path === null || ! $disk->exists($path)) {
            if ($path !== null) {
                Log::warning('A quotation letter PDF is missing from its disk.', ['letter' => $letter->id]);
            }

            abort(404);
        }

        $mime = 'application/pdf';
        $disposition = FileDisposition::for(QuotationLetterRenderer::fileName($letter), $request->boolean('download'));
        $headers = [
            'Content-Type' => $mime,
            'Content-Disposition' => $disposition,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];

        if (config('filesystems.disks.'.config()->string('quotation-letters.disk').'.driver') === 's3') {
            $url = $disk->temporaryUrl($path, now()->addMinutes(config()->integer('quotation-letters.link_minutes')), [
                'ResponseContentType' => $mime,
                'ResponseContentDisposition' => $disposition,
            ]);

            return redirect()->away($url)->header('Cache-Control', 'private, no-store');
        }

        return $disk->response($path, QuotationLetterRenderer::fileName($letter), $headers);
    }

    private function authorizeOr404(Request $request, QuotationLetter $letter): void
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->can('view', $letter), 404);
    }
}
