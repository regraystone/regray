<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One topic the AI Assistant must decline, as AI Settings lists it: "Legal
 * or tax advice".
 *
 * @property int $id
 * @property int $assistant_setting_id
 * @property int $position
 * @property string $topic
 */
#[Fillable(['assistant_setting_id', 'position', 'topic'])]
class AssistantRefusedTopic extends Model
{
    public $timestamps = false;
}
