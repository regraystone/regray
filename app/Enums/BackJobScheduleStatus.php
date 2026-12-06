<?php

namespace App\Enums;

/**
 * A visit logistics proposed for a back job: proposed until the coordinator
 * approves or rejects it; an approved one is superseded when a later one is
 * approved (a reschedule). Only approved visits are shown on the Schedule page.
 */
enum BackJobScheduleStatus: string
{
    case Proposed = 'proposed';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Superseded = 'superseded';
}
