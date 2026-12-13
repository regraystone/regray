<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A system message can record an after-hours auto-reply: the note a client
 * gets when they write outside business hours. Rolling back removes those
 * notes, since the old check does not allow them.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->allowEvents(['assigned', 'released', 'reassigned', 'after_hours']);
    }

    public function down(): void
    {
        DB::table('messages')->where('system_event', 'after_hours')->delete();

        $this->allowEvents(['assigned', 'released', 'reassigned']);
    }

    /** @param  list<string>  $events */
    private function allowEvents(array $events): void
    {
        $list = implode(',', array_map(fn (string $event): string => "'{$event}'", $events));

        DB::transaction(function () use ($list): void {
            DB::statement('ALTER TABLE messages DROP CONSTRAINT chk_messages_system_event');
            DB::statement("ALTER TABLE messages ADD CONSTRAINT chk_messages_system_event CHECK (system_event IS NULL OR system_event IN ({$list}))");
        });
    }
};
