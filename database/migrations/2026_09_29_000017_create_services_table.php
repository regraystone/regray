<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What a client can ask for, in two levels: the service types of the first
     * dropdown of "What do you need?" on the Inquire page, and the services of the
     * second, each with the description and features shown under it, both in
     * `sort_order`. One no longer offered is made inactive, or archived on the
     * Services page (`archived_at`, which also switches it off), because sent
     * inquiries reference it. ServiceTypeSeeder and ServiceSeeder fill them.
     *
     * A service:
     * - `requires_stones` is false for a service that asks for no stones
     *   (Installation Only): the Inquire page skips the stones question for it.
     * - `fulfillment` is how the work reaches the client, and so what the Inquire
     *   page asks about it: `delivery_or_pickup` asks how they would like to get
     *   it, and for a delivery address when it is delivered; `installed` is done
     *   on site, so it asks only for the installation address.
     * - `delivery_note` and `schedule_note`: the lines under "How would you like
     *   to get it?" and "When do you need it?"; `lead_days`: the fewest days from
     *   today the client may ask for it (null or 0: today).
     * - `is_application`: an application (Countertop and Backsplash, Wall
     *   Cladding, ...), offered under the services that ask one rather than in the
     *   dropdown, with its own questions and stone types; `has_applications`: the
     *   service asks which application, from those of its own service type.
     * - `offers_backlit`: it asks whether a stone that can be backlit should be.
     * - `asks_property_type`: it asks "Residential or commercial?".
     *
     * What else a service asks is data, not code: `detail_fields` is the
     * catalog of questions (scope `stone`, answered on each stone row, or
     * `project`, answered once under "Other details"), `detail_field_options`
     * the listed answers of the ones that have their own (a closed option the
     * client must pick, or a suggestion shown beside a free entry), and
     * `service_detail_fields` which questions each service asks, in order.
     * Edge profile and finish keep their own tables (`edge_profiles`,
     * `finishes`); DetailFieldSeeder fills the catalog. A question's
     * `custom_label` and `custom_hint` are what a free entry's Other reads and
     * the line under the box it opens.
     *
     * `choices` is the library a list question picks its choices from (the
     * Choices page), so a choice is written once, with its picture and
     * description, and listed by as many questions as need it. Its name is
     * unique, ignoring case. `choice_service`: the services it is offered for;
     * none is every service that asks a question listing it.
     *
     * A question's option (`detail_field_options`) lists a library choice
     * (`choice_id`), keeping its own slug, order, per-question state
     * (`archived_at`: taken off the question) and the answers that chose it,
     * and mirrors the choice's name, description, picture, kind and services
     * (Choice::mirror()), so the Inquire page and sent answers read options
     * alone. A suggestion is no choice and has none. `is_custom` ("Custom
     * shape") asks the client to describe it; `is_advisory` ("Not sure yet,
     * advise me") is never listed on a furniture page; each at most one per
     * question. `size_kind`, for a table shape, is how its size is asked.
     * `detail_field_option_service`: the services an option is offered for.
     */
    public function up(): void
    {
        Schema::create('service_types', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name', 150)->unique();
            $table->smallInteger('sort_order');
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->timestampTz('archived_at')->nullable();
            $table->string('thumbnail_path', 255)->nullable();

            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_type_id')->constrained()->restrictOnDelete();
            $table->string('slug', 100)->unique();
            $table->string('name', 150);
            $table->text('description');
            $table->boolean('requires_stones')->default(true);
            $table->string('fulfillment', 20)->default('delivery_or_pickup');
            $table->smallInteger('sort_order');
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->timestampTz('archived_at')->nullable();
            $table->string('delivery_note', 500)->nullable();
            $table->string('schedule_note', 500)->nullable();
            $table->unsignedSmallInteger('lead_days')->nullable();
            $table->boolean('is_application')->default(false);
            $table->boolean('has_applications')->default(false);
            $table->boolean('offers_backlit')->default(false);
            $table->string('thumbnail_path', 255)->nullable();
            $table->boolean('asks_property_type')->default(true);

            $table->index(['service_type_id', 'is_active', 'sort_order']);
        });

        DB::statement("ALTER TABLE services ADD CONSTRAINT chk_services_fulfillment CHECK (fulfillment IN ('delivery_or_pickup','installed'))");

        Schema::create('service_features', function (Blueprint $table) {
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->smallInteger('sort_order');
            $table->string('text', 255);

            $table->primary(['service_id', 'sort_order']);
        });

        Schema::create('detail_fields', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 50)->unique();
            $table->string('name', 100);
            $table->string('scope', 10);
            $table->string('answer_type', 10);
            $table->boolean('allows_custom')->default(false);
            $table->smallInteger('sort_order');
            $table->timestampTz('archived_at')->nullable();
            $table->string('custom_label', 50)->nullable();
            $table->string('custom_hint', 150)->nullable();
        });

        DB::statement("ALTER TABLE detail_fields ADD CONSTRAINT chk_detail_fields_scope CHECK (scope IN ('stone','project'))");
        DB::statement("ALTER TABLE detail_fields ADD CONSTRAINT chk_detail_fields_answer_type CHECK (answer_type IN ('text','number','choice','boolean'))");

        Schema::create('choices', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name', 150);
            $table->string('description', 255)->nullable();
            $table->string('thumbnail_path', 255)->nullable();
            $table->boolean('is_custom')->default(false);
            $table->boolean('is_advisory')->default(false);
            $table->boolean('links_to_stone')->default(false);
            $table->string('size_kind', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->smallInteger('sort_order')->default(0);
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement('CREATE UNIQUE INDEX idx_choices_name ON choices (lower(name))');
        DB::statement("ALTER TABLE choices ADD CONSTRAINT chk_choices_size_kind CHECK (size_kind IN ('diameter','width_length'))");
        DB::statement('ALTER TABLE choices ADD CONSTRAINT chk_choices_kind CHECK (NOT (is_custom AND is_advisory) AND NOT (links_to_stone AND (is_custom OR is_advisory)))');

        Schema::create('choice_service', function (Blueprint $table) {
            $table->foreignId('choice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();

            $table->primary(['choice_id', 'service_id']);
            $table->index('service_id');
        });

        Schema::create('detail_field_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('detail_field_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 100);
            $table->string('name', 150);
            $table->smallInteger('sort_order');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_suggestion')->default(false);
            $table->boolean('links_to_stone')->default(false);
            $table->string('description', 255)->nullable();
            $table->string('thumbnail_path', 255)->nullable();
            $table->boolean('is_custom')->default(false);
            $table->boolean('is_advisory')->default(false);
            $table->string('size_kind', 20)->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->foreignId('choice_id')->nullable()->constrained()->restrictOnDelete();

            $table->unique(['detail_field_id', 'slug']);
            $table->index('choice_id');
        });

        // "Same as stone" at most once per question, and so are a custom and an advise-me choice.
        DB::statement('CREATE UNIQUE INDEX idx_detail_field_options_links_to_stone ON detail_field_options (detail_field_id) WHERE links_to_stone');
        DB::statement('CREATE UNIQUE INDEX idx_detail_field_options_custom ON detail_field_options (detail_field_id) WHERE is_custom AND archived_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX idx_detail_field_options_advisory ON detail_field_options (detail_field_id) WHERE is_advisory AND archived_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX idx_detail_field_options_choice ON detail_field_options (detail_field_id, choice_id) WHERE choice_id IS NOT NULL');
        DB::statement("ALTER TABLE detail_field_options ADD CONSTRAINT chk_detail_field_options_size_kind CHECK (size_kind IN ('diameter','width_length'))");
        // A suggestion is a sample value, never a custom or advisory choice; and a choice is one kind at a time.
        DB::statement('ALTER TABLE detail_field_options ADD CONSTRAINT chk_detail_field_options_kind CHECK (
            NOT (is_suggestion AND (is_custom OR is_advisory)) AND NOT (is_custom AND is_advisory) AND NOT (links_to_stone AND (is_custom OR is_advisory))
        )');

        Schema::create('detail_field_option_service', function (Blueprint $table) {
            $table->foreignId('detail_field_option_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();

            $table->primary(['detail_field_option_id', 'service_id']);
            $table->index('service_id');
        });

        Schema::create('service_detail_fields', function (Blueprint $table) {
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('detail_field_id')->constrained()->restrictOnDelete();
            $table->smallInteger('sort_order');
            $table->boolean('is_required')->default(true);

            $table->primary(['service_id', 'detail_field_id']);
            $table->index('detail_field_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_detail_fields');
        Schema::dropIfExists('detail_field_option_service');
        Schema::dropIfExists('detail_field_options');
        Schema::dropIfExists('choice_service');
        Schema::dropIfExists('choices');
        Schema::dropIfExists('detail_fields');
        Schema::dropIfExists('service_features');
        Schema::dropIfExists('services');
        Schema::dropIfExists('service_types');
    }
};
