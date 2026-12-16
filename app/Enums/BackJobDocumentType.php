<?php

namespace App\Enums;

/**
 * The files a back job keeps: the photos the coordinator logs the concern
 * with, and, out of scope, the quotation, the job order (once won), the
 * billing statement and each payment's receipts and invoice. Kept apart from DocumentType, whose every
 * case an inquiry's uploads handle.
 */
enum BackJobDocumentType: string
{
    case ConcernPhoto = 'concern_photo';
    case Quotation = 'quotation';
    case JobOrder = 'job_order';
    case BillingStatement = 'billing_statement';
    case Receipt = 'receipt';
    case Invoice = 'invoice';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
