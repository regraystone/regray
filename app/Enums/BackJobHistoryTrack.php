<?php

namespace App\Enums;

/**
 * What one entry of a back job's activity log records: it being logged or
 * edited, the scope decided, a move on one of its three tracks, who it was
 * given to (assignment: the coordinator, logistics), a schedule proposed,
 * approved or rejected, or it being cancelled.
 */
enum BackJobHistoryTrack: string
{
    case Logged = 'logged';
    case Edited = 'edited';
    case Scope = 'scope';
    case Sales = 'sales';
    case Payment = 'payment';
    case Process = 'process';
    case Assignment = 'assignment';
    case Schedule = 'schedule';
    case Cancelled = 'cancelled';
}
