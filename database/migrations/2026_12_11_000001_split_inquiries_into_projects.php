<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One inquiry holds one to five projects (a buffet cabinet, a kitchen, an
 * exterior wall), quoted together in one letter under one status.
 *
 * What belongs to the whole inquiry stays on `inquiries`: the client, the
 * site (address, delivery method, property type), the date wanted (its
 * schedule), the statuses, the quote and the payments. Each project has its
 * name, its service and application, its brands, whether Regray should pick
 * the stone, and its notes; its stones, answers, brands and the client's
 * attachments name it in `inquiry_project_id`.
 *
 * Those child rows keep `inquiry_id` too, so the inquiry's stones and files
 * read as before, and a composite foreign key keeps the two in step: a row
 * cannot name another inquiry's project.
 *
 * Every inquiry sent before becomes an inquiry with one project, holding its
 * name, service, application, brands, stones, answers and attachments.
 * `inquiries.name` stays as the inquiry's title: its first project's name.
 */
return new class extends Migration
{
    private const STONES_UNIQUE_WITH = 'inquiry_project_id, stone_id, edge_profile_id, finish_id, slab_width, slab_length, slab_unit, thickness, thickness_unit, is_backlit';

    private const STONES_UNIQUE_WITHOUT = 'inquiry_id, stone_id, edge_profile_id, finish_id, slab_width, slab_length, slab_unit, thickness, thickness_unit, is_backlit';

    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE inquiry_projects (
                id bigserial PRIMARY KEY,
                inquiry_id bigint NOT NULL REFERENCES inquiries (id) ON DELETE CASCADE,
                sort_order smallint NOT NULL,
                name varchar(100) NOT NULL,
                service_id bigint NULL REFERENCES services (id) ON DELETE RESTRICT,
                application_id bigint NULL REFERENCES services (id) ON DELETE RESTRICT,
                brand_no_preference boolean NOT NULL DEFAULT false,
                stone_advice_requested boolean NOT NULL DEFAULT false,
                notes varchar(1000) NULL,
                created_at timestamptz NOT NULL,
                updated_at timestamptz NOT NULL,
                CONSTRAINT uq_inquiry_projects_order UNIQUE (inquiry_id, sort_order) DEFERRABLE INITIALLY DEFERRED,
                CONSTRAINT uq_inquiry_projects_id_inquiry UNIQUE (id, inquiry_id),
                CONSTRAINT chk_inquiry_projects_sort_order CHECK (sort_order BETWEEN 0 AND 99)
            )
            SQL);
        DB::statement('CREATE INDEX inquiry_projects_service_id_index ON inquiry_projects (service_id)');
        DB::statement('CREATE INDEX inquiry_projects_application_id_index ON inquiry_projects (application_id)');

        DB::statement(<<<'SQL'
            INSERT INTO inquiry_projects (inquiry_id, sort_order, name, service_id, application_id, brand_no_preference, stone_advice_requested, notes, created_at, updated_at)
            SELECT id, 0, name, service_id, application_id, brand_no_preference, stone_advice_requested, notes, created_at, updated_at
            FROM inquiries
            SQL);

        foreach (['inquiry_stones', 'inquiry_detail_answers', 'inquiry_brands', 'inquiry_files'] as $table) {
            DB::statement("ALTER TABLE {$table} ADD COLUMN inquiry_project_id bigint NULL");
            $only = $table === 'inquiry_files' ? "AND child.document_type = 'client_attachment'" : '';
            DB::statement("UPDATE {$table} child SET inquiry_project_id = project.id FROM inquiry_projects project WHERE project.inquiry_id = child.inquiry_id {$only}");
            DB::statement("CREATE INDEX {$table}_inquiry_project_id_index ON {$table} (inquiry_project_id)");
        }

        // Stones, answers and brands go with their project.
        foreach (['inquiry_stones', 'inquiry_detail_answers', 'inquiry_brands'] as $table) {
            DB::statement("ALTER TABLE {$table} ALTER COLUMN inquiry_project_id SET NOT NULL");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT fk_{$table}_project FOREIGN KEY (inquiry_project_id, inquiry_id) REFERENCES inquiry_projects (id, inquiry_id) ON DELETE CASCADE");
        }

        /*
         * A file outlives its project's removal (it is soft-deleted first and
         * its file taken off the disk), so only the project id is cleared.
         * Only the client's attachments belong to a project.
         */
        DB::statement('ALTER TABLE inquiry_files ADD CONSTRAINT fk_inquiry_files_project FOREIGN KEY (inquiry_project_id, inquiry_id) REFERENCES inquiry_projects (id, inquiry_id) ON DELETE SET NULL (inquiry_project_id)');
        DB::statement("ALTER TABLE inquiry_files ADD CONSTRAINT chk_inquiry_files_project CHECK (inquiry_project_id IS NULL OR document_type = 'client_attachment')");

        // One answer per question per project, one row per brand per project.
        DB::statement('ALTER TABLE inquiry_detail_answers DROP CONSTRAINT inquiry_detail_answers_pkey');
        DB::statement('ALTER TABLE inquiry_detail_answers ADD PRIMARY KEY (inquiry_project_id, detail_field_id)');
        DB::statement('CREATE INDEX inquiry_detail_answers_inquiry_id_index ON inquiry_detail_answers (inquiry_id)');
        DB::statement('ALTER TABLE inquiry_brands DROP CONSTRAINT inquiry_brands_pkey');
        DB::statement('ALTER TABLE inquiry_brands ADD PRIMARY KEY (inquiry_project_id, brand_id)');
        DB::statement('CREATE INDEX inquiry_brands_inquiry_id_index ON inquiry_brands (inquiry_id)');

        // The same stone with the same answers is one row in a project; two projects may each have it.
        DB::statement('DROP INDEX idx_inquiry_stones_unique');
        DB::statement('CREATE UNIQUE INDEX idx_inquiry_stones_unique ON inquiry_stones ('.self::STONES_UNIQUE_WITH.') NULLS NOT DISTINCT');
        DB::statement('CREATE INDEX inquiry_stones_inquiry_id_index ON inquiry_stones (inquiry_id)');

        Schema::table('inquiries', function ($table): void {
            $table->dropColumn(['service_id', 'application_id', 'brand_no_preference', 'stone_advice_requested', 'notes']);
        });

        /*
         * A delivery, and an inquiry with only installed projects (no method),
         * has an address. A pickup has one when another of its projects is
         * installed there, which the app decides.
         */
        DB::statement('ALTER TABLE inquiries DROP CONSTRAINT chk_inquiries_delivery_address');
        DB::statement("ALTER TABLE inquiries ADD CONSTRAINT chk_inquiries_delivery_address CHECK (delivery_method IS NOT DISTINCT FROM 'pickup' OR address_city_code IS NOT NULL)");
    }

    /**
     * Back to one project an inquiry: refused once any inquiry holds more,
     * since their projects cannot be folded into one row.
     */
    public function down(): void
    {
        $several = DB::table('inquiry_projects')->select('inquiry_id')->groupBy('inquiry_id')->havingRaw('count(*) > 1')->count();

        if ($several > 0) {
            throw new RuntimeException("{$several} inquiries hold more than one project; they cannot go back to one project each.");
        }

        DB::statement('ALTER TABLE inquiries ADD COLUMN service_id bigint NULL REFERENCES services (id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE inquiries ADD COLUMN application_id bigint NULL REFERENCES services (id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE inquiries ADD COLUMN brand_no_preference boolean NOT NULL DEFAULT false');
        DB::statement('ALTER TABLE inquiries ADD COLUMN notes varchar(1000) NULL');
        DB::statement('ALTER TABLE inquiries ADD COLUMN stone_advice_requested boolean NOT NULL DEFAULT false');
        DB::statement('CREATE INDEX inquiries_service_id_index ON inquiries (service_id)');
        DB::statement('CREATE INDEX inquiries_application_id_index ON inquiries (application_id)');
        DB::statement(<<<'SQL'
            UPDATE inquiries SET service_id = project.service_id, application_id = project.application_id,
                brand_no_preference = project.brand_no_preference, notes = project.notes, stone_advice_requested = project.stone_advice_requested
            FROM inquiry_projects project WHERE project.inquiry_id = inquiries.id
            SQL);

        DB::statement('ALTER TABLE inquiries DROP CONSTRAINT chk_inquiries_delivery_address');
        DB::statement("ALTER TABLE inquiries ADD CONSTRAINT chk_inquiries_delivery_address CHECK ((delivery_method IS NOT DISTINCT FROM 'pickup') = (address_city_code IS NULL))");

        DB::statement('DROP INDEX idx_inquiry_stones_unique');
        DB::statement('DROP INDEX inquiry_stones_inquiry_id_index');
        DB::statement('CREATE UNIQUE INDEX idx_inquiry_stones_unique ON inquiry_stones ('.self::STONES_UNIQUE_WITHOUT.') NULLS NOT DISTINCT');

        DB::statement('ALTER TABLE inquiry_brands DROP CONSTRAINT inquiry_brands_pkey');
        DB::statement('DROP INDEX inquiry_brands_inquiry_id_index');
        DB::statement('ALTER TABLE inquiry_brands ADD PRIMARY KEY (inquiry_id, brand_id)');
        DB::statement('ALTER TABLE inquiry_detail_answers DROP CONSTRAINT inquiry_detail_answers_pkey');
        DB::statement('DROP INDEX inquiry_detail_answers_inquiry_id_index');
        DB::statement('ALTER TABLE inquiry_detail_answers ADD PRIMARY KEY (inquiry_id, detail_field_id)');

        DB::statement('ALTER TABLE inquiry_files DROP CONSTRAINT chk_inquiry_files_project');

        foreach (['inquiry_stones', 'inquiry_detail_answers', 'inquiry_brands', 'inquiry_files'] as $table) {
            DB::statement("ALTER TABLE {$table} DROP COLUMN inquiry_project_id");
        }

        DB::statement('DROP TABLE inquiry_projects');
    }
};
