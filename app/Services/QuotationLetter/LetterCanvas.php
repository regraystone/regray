<?php

namespace App\Services\QuotationLetter;

use setasign\Fpdi\Fpdi;

/**
 * FPDI (the template's pages as backgrounds, FPDF to write on them) with the
 * two things the letter needs that FPDF has no call for: letter spacing, as
 * the template's header fields have, and cells without inner padding, so
 * text lands where the template's own text was.
 */
class LetterCanvas extends Fpdi
{
    public function __construct()
    {
        parent::__construct('P', 'pt', 'Letter');

        $this->SetAutoPageBreak(false);
        $this->SetMargins(0, 0, 0);
        $this->cMargin = 0;
    }

    /** Extra space after each letter, in points, until set back to 0. */
    public function letterSpacing(float $points): void
    {
        $this->_out(sprintf('%.3F Tc', $points));
    }
}
