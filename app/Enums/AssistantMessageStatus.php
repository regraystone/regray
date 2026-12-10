<?php

namespace App\Enums;

/** Where an AI Assistant reply has got to (AssistantMessage). */
enum AssistantMessageStatus: string
{
    /** Still arriving. */
    case Streaming = 'streaming';
    case Complete = 'complete';
    /** The person stopped it; what had arrived is kept. */
    case Stopped = 'stopped';
    case Failed = 'failed';
}
