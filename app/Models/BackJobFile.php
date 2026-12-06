<?php

namespace App\Models;

use App\Enums\BackJobDocumentType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * One file of a back job, as InquiryFile is for an inquiry, stored under
 * inquiries/{inquiry}/back-jobs/{back job}/.
 *
 * @property int $id
 * @property int $back_job_id
 * @property BackJobDocumentType $document_type
 * @property int|null $status_history_id The update it came with.
 * @property int|null $revision A quotation's revision.
 * @property string $disk
 * @property string $path
 * @property string $stored_name
 * @property string $original_name
 * @property string $mime_type
 * @property int $size_bytes
 * @property string|null $sha256
 * @property int|null $uploaded_by
 * @property Carbon $created_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['back_job_id', 'document_type', 'status_history_id', 'revision', 'disk', 'path', 'stored_name', 'original_name', 'mime_type', 'size_bytes', 'sha256', 'uploaded_by'])]
class BackJobFile extends Model
{
    use SoftDeletes;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'document_type' => BackJobDocumentType::class,
        ];
    }

    public function isPreviewable(): bool
    {
        return array_key_exists($this->mime_type, InquiryFile::PREVIEWABLE_TYPES);
    }

    /** "PDF", "JPG" and so on; for any other type, its stored extension. */
    public function formatLabel(): string
    {
        return InquiryFile::PREVIEWABLE_TYPES[$this->mime_type]
            ?? (strtoupper(pathinfo($this->stored_name, PATHINFO_EXTENSION)) ?: 'FILE');
    }

    /** @return BelongsTo<BackJob, $this> */
    public function backJob(): BelongsTo
    {
        return $this->belongsTo(BackJob::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
