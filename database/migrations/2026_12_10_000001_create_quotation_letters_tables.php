<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Quotation letters: a letter drafted from an inquiry (by the AI Assistant or
 * by hand), written as a PDF on resources/templates/quotation-letter.pdf.
 * Its lines are rows of their own: who prepared it, the stone cards, and the
 * price areas with their items. Totals are never stored;
 * QuotationLetterTotals works them out from the items.
 *
 * Also AI Settings' switch for it (`allow_quotation_letters`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotation_letters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            // The chat it was drafted in, so later messages there can find it; kept when the chat is pruned.
            $table->foreignId('assistant_conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('to_name', 150);
            $table->string('title', 8)->nullable();
            $table->string('first_name', 80);
            $table->string('subject', 200);
            $table->date('letter_date');
            $table->string('location', 200);
            $table->text('opening_message');
            $table->decimal('delivery_fee', 12, 2)->nullable();
            $table->boolean('delivery_is_free')->default(false);
            $table->decimal('hauling_fee', 12, 2)->nullable();
            $table->unsignedInteger('version')->default(0);
            $table->string('pdf_path', 255)->nullable();
            $table->timestamp('rendered_at')->nullable();
            $table->timestamps();

            $table->index(['inquiry_id', 'updated_at']);
        });

        DB::statement("alter table quotation_letters add constraint quotation_letters_title_check check (title is null or title in ('Ms.', 'Mr.'))");
        DB::statement('alter table quotation_letters add constraint quotation_letters_fees_check check ((delivery_fee is null or delivery_fee >= 0) and (hauling_fee is null or hauling_fee >= 0))');

        // The names on its By: line, in order.
        Schema::create('quotation_letter_preparers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_letter_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('name', 120);
            $table->unique(['quotation_letter_id', 'position']);
        });

        // One card per stone: its photo comes from the stone (`stone_id`), turned to landscape.
        Schema::create('quotation_letter_stones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_letter_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->foreignId('stone_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('origin', 120)->nullable();
            $table->string('size', 120)->nullable();
            $table->unique(['quotation_letter_id', 'position']);
        });

        // STONE SUPPLY AND FABRICATION COST (KITCHEN): one section of the price table.
        Schema::create('quotation_letter_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_letter_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('name', 120);
            $table->unique(['quotation_letter_id', 'position']);
        });

        Schema::create('quotation_letter_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_letter_area_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('kind', 16);
            $table->string('description', 200);
            $table->string('remarks', 200)->nullable();
            $table->decimal('unit_price', 12, 2)->nullable();
            $table->decimal('discounted_price', 12, 2)->nullable();
            $table->decimal('quantity', 10, 2);
            $table->string('unit', 30);
            $table->unique(['quotation_letter_area_id', 'position']);
        });

        DB::statement("alter table quotation_letter_items add constraint quotation_letter_items_kind_check check (kind in ('stone', 'installation', 'other'))");
        DB::statement('alter table quotation_letter_items add constraint quotation_letter_items_amounts_check check ((unit_price is null or unit_price >= 0) and (discounted_price is null or discounted_price >= 0) and quantity > 0)');

        Schema::table('assistant_settings', function (Blueprint $table) {
            $table->boolean('allow_quotation_letters')->default(true)->after('read_backlog');
        });
    }

    public function down(): void
    {
        Schema::table('assistant_settings', function (Blueprint $table) {
            $table->dropColumn('allow_quotation_letters');
        });

        Schema::dropIfExists('quotation_letter_items');
        Schema::dropIfExists('quotation_letter_areas');
        Schema::dropIfExists('quotation_letter_stones');
        Schema::dropIfExists('quotation_letter_preparers');
        Schema::dropIfExists('quotation_letters');
    }
};
