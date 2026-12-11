<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * A quotation letter covers every project of its inquiry, as the studio's
 * letters do (one "scope of the project" block per project, then a cost
 * summary):
 *
 * - an area (one project's price table) knows its project and has an
 *   inspiration photo: one of the project's image attachments
 *   (`photo_file_id`) or a photo uploaded in the editor (`photo_path`, on
 *   config('quotation-letters.disk'));
 * - stone cards belong to an area, and say their thickness;
 * - the fees are rows of their own (`quotation_letter_fees`: a label, a note
 *   such as "Iloilo City – Dropoff Area only", and an amount or a word such
 *   as FREE or Client Expense) instead of the delivery and hauling columns.
 *
 * Letters already written keep their content: their stone cards go to their
 * first area (one is made when they had none), and their delivery and
 * hauling fees become the first two fee rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotation_letter_areas', function (Blueprint $table) {
            $table->foreignId('inquiry_project_id')->nullable()->after('quotation_letter_id')->constrained()->nullOnDelete();
            $table->foreignId('photo_file_id')->nullable()->after('name')->constrained('inquiry_files')->nullOnDelete();
            $table->string('photo_path', 255)->nullable()->after('photo_file_id');
        });

        DB::statement('alter table quotation_letter_areas add constraint quotation_letter_areas_one_photo_check check (photo_file_id is null or photo_path is null)');

        Schema::table('quotation_letter_stones', function (Blueprint $table) {
            $table->foreignId('quotation_letter_area_id')->nullable()->after('quotation_letter_id')->constrained()->cascadeOnDelete();
            $table->string('thickness', 120)->nullable()->after('size');
        });

        // A letter with stone cards and no price table gets one for them.
        DB::statement(<<<'SQL'
            insert into quotation_letter_areas (quotation_letter_id, position, name)
            select distinct s.quotation_letter_id, 0, 'Project'
            from quotation_letter_stones s
            where not exists (select 1 from quotation_letter_areas a where a.quotation_letter_id = s.quotation_letter_id)
            SQL);

        DB::statement(<<<'SQL'
            update quotation_letter_stones s
            set quotation_letter_area_id = (
                select a.id from quotation_letter_areas a
                where a.quotation_letter_id = s.quotation_letter_id
                order by a.position
                limit 1
            )
            SQL);

        Schema::table('quotation_letter_stones', function (Blueprint $table) {
            $table->dropUnique(['quotation_letter_id', 'position']);
            $table->dropConstrainedForeignId('quotation_letter_id');
        });

        Schema::table('quotation_letter_stones', function (Blueprint $table) {
            $table->foreignId('quotation_letter_area_id')->nullable(false)->change();
            $table->unique(['quotation_letter_area_id', 'position']);
        });

        Schema::create('quotation_letter_fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_letter_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('label', 80);
            // In red after the label, in brackets: "Iloilo City – Dropoff Area only".
            $table->string('note', 120)->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            // Printed instead of an amount, in brackets: FREE, Client Expense.
            $table->string('text', 40)->nullable();
            $table->unique(['quotation_letter_id', 'position']);
        });

        DB::statement('alter table quotation_letter_fees add constraint quotation_letter_fees_value_check check ((amount is null or amount >= 0) and (amount is null or text is null))');

        DB::statement(<<<'SQL'
            insert into quotation_letter_fees (quotation_letter_id, position, label, amount, text)
            select id, 0, 'Delivery Fee', case when delivery_is_free then null else delivery_fee end, case when delivery_is_free then 'FREE' end
            from quotation_letters
            SQL);

        DB::statement(<<<'SQL'
            insert into quotation_letter_fees (quotation_letter_id, position, label, amount)
            select id, 1, 'Hauling Fee', hauling_fee from quotation_letters
            SQL);

        DB::statement('alter table quotation_letters drop constraint quotation_letters_fees_check');

        Schema::table('quotation_letters', function (Blueprint $table) {
            $table->dropColumn(['delivery_fee', 'delivery_is_free', 'hauling_fee']);
        });
    }

    public function down(): void
    {
        Schema::table('quotation_letters', function (Blueprint $table) {
            $table->decimal('delivery_fee', 12, 2)->nullable()->after('opening_message');
            $table->boolean('delivery_is_free')->default(false)->after('delivery_fee');
            $table->decimal('hauling_fee', 12, 2)->nullable()->after('delivery_is_free');
        });

        DB::statement(<<<'SQL'
            update quotation_letters l set
                delivery_fee = (select f.amount from quotation_letter_fees f where f.quotation_letter_id = l.id and f.label = 'Delivery Fee' order by f.position limit 1),
                delivery_is_free = exists (select 1 from quotation_letter_fees f where f.quotation_letter_id = l.id and f.label = 'Delivery Fee' and f.text = 'FREE'),
                hauling_fee = (select f.amount from quotation_letter_fees f where f.quotation_letter_id = l.id and f.label = 'Hauling Fee' order by f.position limit 1)
            SQL);

        DB::statement('alter table quotation_letters add constraint quotation_letters_fees_check check ((delivery_fee is null or delivery_fee >= 0) and (hauling_fee is null or hauling_fee >= 0))');

        Schema::dropIfExists('quotation_letter_fees');

        Schema::table('quotation_letter_stones', function (Blueprint $table) {
            $table->dropUnique(['quotation_letter_area_id', 'position']);
            $table->foreignId('quotation_letter_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });

        // Every card back on the letter, numbered across its areas.
        DB::statement(<<<'SQL'
            update quotation_letter_stones s set
                quotation_letter_id = a.quotation_letter_id,
                position = n.position
            from quotation_letter_areas a,
                (select s2.id, (row_number() over (partition by a2.quotation_letter_id order by a2.position, s2.position) - 1) as position
                 from quotation_letter_stones s2 join quotation_letter_areas a2 on a2.id = s2.quotation_letter_area_id) n
            where a.id = s.quotation_letter_area_id and n.id = s.id
            SQL);

        Schema::table('quotation_letter_stones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('quotation_letter_area_id');
            $table->dropColumn('thickness');
        });

        Schema::table('quotation_letter_stones', function (Blueprint $table) {
            $table->foreignId('quotation_letter_id')->nullable(false)->change();
            $table->unique(['quotation_letter_id', 'position']);
        });

        DB::statement('alter table quotation_letter_areas drop constraint quotation_letter_areas_one_photo_check');

        Schema::table('quotation_letter_areas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('photo_file_id');
            $table->dropColumn('photo_path');
            $table->dropConstrainedForeignId('inquiry_project_id');
        });
    }
};
