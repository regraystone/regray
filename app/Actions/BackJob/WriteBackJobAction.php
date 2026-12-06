<?php

namespace App\Actions\BackJob;

use App\Data\WrittenFiles;
use App\Models\BackJob;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Runs one back-job step (BackJobService) in a transaction, which also holds
 * the back job's row lock. A failure rolls everything back and deletes the
 * photos already written, so no half of a step survives.
 */
class WriteBackJobAction
{
    /** @param  Closure(WrittenFiles): BackJob  $step */
    public function execute(Closure $step): BackJob
    {
        $written = new WrittenFiles;

        try {
            return DB::transaction(fn (): BackJob => $step($written));
        } catch (Throwable $exception) {
            if ($written->paths() !== []) {
                Storage::disk(config('inquiry.disk'))->delete($written->paths());
            }

            throw $exception;
        }
    }
}
