<?php

namespace App\Console\Commands;

use App\Enums\ConversationType;
use App\Enums\NotificationType;
use App\Models\Inquiry;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Removes the test inquiries `inquiries:seed-test` made for a client: the
 * client's inquiries whose name starts with SeedTestInquiriesCommand::NAME_PREFIX,
 * and everything that hangs off them, whoever added it while testing.
 *
 * In one transaction: the cards about them (inquiry, quotation and visit cards
 * in any thread), group chats made for them, their visits (and any delivery or
 * installation booked against them), the bells about those, their audit rows,
 * their files' rows, then the inquiries, whose stones, answers, brands,
 * handlers, history, payments and lead decisions go with them. Once it has
 * committed, the files themselves come off the disk.
 *
 * Left as they are: the client's lead and Regray Team thread, which are the
 * client's own and stay.
 */
class ClearTestInquiriesCommand extends Command
{
    protected $signature = 'inquiries:clear-test
                            {--client= : The email of the client account the test inquiries are for}
                            {--force : Delete without asking}';

    protected $description = 'Delete the test inquiries inquiries:seed-test made for a client, and everything attached to them.';

    public function handle(): int
    {
        $email = $this->option('client');
        $client = is_string($email) && $email !== '' ? User::query()->where('email', $email)->first() : null;

        if ($client === null) {
            $this->error('Name the client account with --client=email.');

            return self::FAILURE;
        }

        $inquiries = Inquiry::query()
            ->where('client_id', $client->id)
            ->where('name', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], SeedTestInquiriesCommand::NAME_PREFIX).'%')
            ->orderBy('id')
            ->get(['id', 'reference', 'name']);

        if ($inquiries->isEmpty()) {
            $this->info("{$client->email} has no test inquiries.");

            return self::SUCCESS;
        }

        $this->table(['Reference', 'Name'], $inquiries->map(fn (Inquiry $inquiry): array => [$inquiry->reference, $inquiry->name])->all());

        if (! $this->option('force') && ! $this->confirm("Delete these {$inquiries->count()} test inquiries and everything attached to them?")) {
            $this->line('Nothing deleted.');

            return self::SUCCESS;
        }

        $ids = $inquiries->modelKeys();
        $files = [];

        DB::transaction(function () use ($ids, &$files): void {
            $scheduleIds = DB::table('schedules')->whereIn('inquiry_id', $ids)->orWhereIn('order_id', $ids)->pluck('id')->all();
            $fileIds = DB::table('inquiry_files')->whereIn('inquiry_id', $ids)->pluck('id')->all();
            $backJobIds = DB::table('back_jobs')->whereIn('inquiry_id', $ids)->pluck('id')->all();
            $groupIds = DB::table('conversations')->where('type', ConversationType::Group->value)->whereIn('inquiry_id', $ids)->pluck('id')->all();

            $files = DB::table('inquiry_files')->whereIn('id', $fileIds)->get(['disk', 'path'])
                ->merge(DB::table('back_job_files')->whereIn('back_job_id', $backJobIds)->get(['disk', 'path']))
                ->merge(DB::table('message_attachments')->whereIn('message_id', DB::table('messages')->whereIn('conversation_id', $groupIds)->select('id'))->get(['disk', 'path']))
                ->all();

            DB::table('messages')
                ->where(fn ($query) => $query->whereIn('inquiry_id', $ids)->orWhereIn('inquiry_file_id', $fileIds)->orWhereIn('schedule_id', $scheduleIds))
                ->delete();
            DB::table('conversations')->whereIn('id', $groupIds)->delete();

            DB::table('notifications')->where('type', NotificationType::Inquiry->value)->whereIn('target_id', $ids)->delete();
            DB::table('notifications')->where('type', NotificationType::Schedule->value)->whereIn('target_id', $scheduleIds)->delete();
            DB::table('notifications')->where('type', NotificationType::Message->value)->whereIn('target_id', $groupIds)->delete();

            DB::table('audit_logs')->where('auditable_type', (new Inquiry)->getMorphClass())->whereIn('auditable_id', $ids)->delete();

            DB::table('schedules')->whereIn('id', $scheduleIds)->delete();
            // Before the inquiries: a file points at its history row, which the inquiry's delete would take first.
            DB::table('inquiry_files')->whereIn('id', $fileIds)->delete();
            DB::table('back_job_files')->whereIn('back_job_id', $backJobIds)->delete();
            DB::table('inquiries')->whereIn('id', $ids)->delete();
        });

        foreach ($files as $file) {
            Storage::disk($file->disk)->delete($file->path);
        }

        $this->info("Deleted {$inquiries->count()} test inquiries and ".count($files).' files.');

        return self::SUCCESS;
    }
}
