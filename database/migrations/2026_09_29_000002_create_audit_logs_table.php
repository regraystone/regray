<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The audit trail: who did what to which record, from where.
 *
 * An entry's values are rows of their own, `audit_log_values`: one a value,
 * by the entry, its side (old or new) and its path. A nested value is one row
 * a leaf: a gallery's second photo is `gallery.1`, an answer's value
 * `answers.0.value`. Each row keeps the value's type, so it reads back as it
 * was written (AuditLogValue explains how).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 50);
            $table->string('auditable_type', 100);
            $table->bigInteger('auditable_id');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestampTz('created_at');

            $table->index(['auditable_type', 'auditable_id']);
            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });

        Schema::create('audit_log_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audit_log_id')->constrained()->cascadeOnDelete();
            $table->string('side', 3);
            $table->string('path', 255);
            $table->string('value_type', 10);
            $table->text('value')->nullable();

            $table->unique(['audit_log_id', 'side', 'path'], 'idx_audit_log_values_path');
        });

        DB::statement("ALTER TABLE audit_log_values ADD CONSTRAINT chk_audit_log_values_side CHECK (side IN ('old','new'))");
        DB::statement("ALTER TABLE audit_log_values ADD CONSTRAINT chk_audit_log_values_type CHECK (value_type IN ('string','integer','float','boolean','null','array'))");
        // Only a string, a number or a boolean has a value to keep.
        DB::statement("ALTER TABLE audit_log_values ADD CONSTRAINT chk_audit_log_values_value CHECK ((value IS NULL) = (value_type IN ('null','array')))");
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_log_values');
        Schema::dropIfExists('audit_logs');
    }
};
