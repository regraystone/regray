<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The AI Assistant: each person's saved chats and their messages, and the
 * one row of settings the admin keeps (AI Settings).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->timestamp('pinned_at')->nullable();
            $table->timestamp('last_message_at')->index();
            $table->timestamps();

            $table->index(['user_id', 'last_message_at']);
        });

        Schema::create('assistant_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_conversation_id')->constrained()->cascadeOnDelete();
            $table->string('role', 16);
            $table->longText('text');
            $table->string('status', 16)->default('complete');
            $table->string('stop_reason', 32)->nullable();
            $table->string('model', 64)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('cache_read_tokens')->default(0);
            $table->unsignedInteger('cache_write_tokens')->default(0);
            $table->timestamps();

            $table->index(['role', 'created_at']);
        });

        // The lookups a reply made, as the chips above it say them.
        Schema::create('assistant_message_tools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_message_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('label', 200);
        });

        // Where a reply's figures came from. `reference` names a project's
        // inquiry, so its link is decided again each time it is shown.
        Schema::create('assistant_message_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_message_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('kind', 16);
            $table->string('title', 200);
            $table->string('reference', 40)->nullable();
        });

        Schema::create('assistant_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('enabled')->default(true);
            $table->string('name', 60);
            $table->text('instructions');
            $table->string('tone', 16);
            $table->string('length', 16);
            $table->string('effort', 16);
            $table->boolean('read_sales')->default(true);
            $table->boolean('read_projects')->default(true);
            $table->boolean('read_payments')->default(true);
            $table->boolean('read_schedules')->default(true);
            $table->boolean('read_backlog')->default(true);
            $table->string('disclaimer', 200);
            $table->unsignedSmallInteger('daily_limit');
            $table->unsignedSmallInteger('keep_history_days');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // The topics the assistant must decline, one a row, in the order AI Settings lists them.
        Schema::create('assistant_refused_topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_setting_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('topic', 200);
            $table->unique(['assistant_setting_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_refused_topics');
        Schema::dropIfExists('assistant_settings');
        Schema::dropIfExists('assistant_message_sources');
        Schema::dropIfExists('assistant_message_tools');
        Schema::dropIfExists('assistant_messages');
        Schema::dropIfExists('assistant_conversations');
    }
};
