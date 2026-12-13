<?php

namespace App\Enums;

/**
 * A quotation sales submitted: pending until the owner approves it (it then
 * reaches the client) or rejects it (with the reason), or sales withdraws it.
 */
enum QuotationApprovalStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';
}
