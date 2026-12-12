<?php

namespace App\Enums;

/** What a `system` message records on a thread. */
enum SystemEvent: string
{
    case Assigned = 'assigned';
    case Released = 'released';
    case Reassigned = 'reassigned';

    /** The automatic reply to a client who wrote outside business hours (AfterHoursReplyService). */
    case AfterHours = 'after_hours';
}
