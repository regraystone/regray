<?php

namespace App\Services\QuotationLetter;

use App\Models\QuotationLetter;
use Illuminate\Support\Facades\Storage;

/**
 * Writes a letter's PDF for its current version (QuotationLetterPdf) to the
 * private disk under the inquiry's reference, and deletes the previous
 * version's once the new one is there.
 */
class QuotationLetterRenderer
{
    public function __construct(private readonly QuotationLetterPdf $pdf) {}

    public function render(QuotationLetter $letter): QuotationLetter
    {
        $letter->loadMissing('inquiry:id,reference');

        $pdf = $this->pdf->build(QuotationLetterRules::fromLetter($letter))['pdf'];

        $disk = Storage::disk(config()->string('quotation-letters.disk'));
        $folder = preg_replace('/[^A-Za-z0-9-]/', '', $letter->inquiry->reference) ?: 'inquiry';
        $path = "quotation-letters/{$folder}/{$letter->id}-v{$letter->version}.pdf";
        $previous = $letter->pdf_path;

        $disk->put($path, $pdf);
        $letter->forceFill(['pdf_path' => $path, 'rendered_at' => now()])->save();

        if ($previous !== null && $previous !== $path) {
            $disk->delete($previous);
        }

        return $letter;
    }

    /** "Quotation Letter - Brie Reyes - INQ-1048 v3.pdf", for a download. */
    public static function fileName(QuotationLetter $letter): string
    {
        return "Quotation Letter - {$letter->to_name} - {$letter->inquiry->reference} v{$letter->version}.pdf";
    }
}
