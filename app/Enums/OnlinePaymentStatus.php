<?php

namespace App\Enums;

enum OnlinePaymentStatus: string
{
    /** The checkout is made and waits for the client, or for PayMongo to confirm. */
    case Pending = 'pending';

    /** PayMongo confirmed it, and it is in the inquiry's ledger. */
    case Paid = 'paid';

    /** The checkout could not be made. */
    case Failed = 'failed';

    /** It ran out, or the client started another, unpaid. */
    case Expired = 'expired';
}
