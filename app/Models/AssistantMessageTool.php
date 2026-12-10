<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One lookup an AI Assistant reply made, as the chip above the reply says it:
 * "Read the schedule for Dec 7 – Dec 13".
 *
 * @property int $id
 * @property int $assistant_message_id
 * @property int $position
 * @property string $label
 */
#[Fillable(['assistant_message_id', 'position', 'label'])]
class AssistantMessageTool extends Model
{
    public $timestamps = false;
}
