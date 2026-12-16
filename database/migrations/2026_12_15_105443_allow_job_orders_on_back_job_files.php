<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * An out-of-scope back job keeps its job order, as an inquiry does: sales
 * attaches it when the client approves the quotation (won).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE back_job_files DROP CONSTRAINT chk_back_job_files_document_type');
        DB::statement("ALTER TABLE back_job_files ADD CONSTRAINT chk_back_job_files_document_type CHECK (document_type IN ('concern_photo','quotation','job_order','billing_statement','receipt','invoice'))");
    }

    public function down(): void
    {
        // The job orders' rows go; their files stay on the disk.
        DB::table('back_job_files')->where('document_type', 'job_order')->delete();
        DB::statement('ALTER TABLE back_job_files DROP CONSTRAINT chk_back_job_files_document_type');
        DB::statement("ALTER TABLE back_job_files ADD CONSTRAINT chk_back_job_files_document_type CHECK (document_type IN ('concern_photo','quotation','billing_statement','receipt','invoice'))");
    }
};
