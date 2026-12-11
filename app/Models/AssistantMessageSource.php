<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Where an AI Assistant reply's figures came from, listed under it: a report,
 * the payments, the schedule, the backlog, or a project (`reference`, its
 * inquiry). Its link is decided each time it is shown (SourceLinks).
 *
 * @property int $id
 * @property int $assistant_message_id
 * @property int $position
 * @property string $kind report, payments, project, schedule, backlog or quotation (whose `reference` is the letter's id)
 * @property string $title
 * @property string|null $reference
 */
#[Fillable(['assistant_message_id', 'position', 'kind', 'title', 'reference'])]
class AssistantMessageSource extends Model
{
    public $timestamps = false;

    /** @return array{kind: string, title: string, reference: string|null} */
    public function toSource(): array
    {
        return ['kind' => $this->kind, 'title' => $this->title, 'reference' => $this->reference];
    }
}
