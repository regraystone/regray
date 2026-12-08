<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The admin replacing a member of an inquiry's assigned staff (sales,
 * technical, accounting or logistics) with another of the same role.
 *
 * - `inquiry_handler_reassignments` is every replacement, never changed: the
 *   role, who left, who took their place, by whom and when. A handler row is
 *   deleted when its person is replaced (`inquiry_handlers` never moves a row
 *   to another person), so this is what keeps the history; the activity log
 *   reads it. Either person's account may be deleted later: the row stays,
 *   naming nobody.
 * - `inquiries_owner_guard()` lets a walk-in's sales owner be changed, so the
 *   admin can replace a walk-in's sales member too. The new owner still has
 *   to be a sales user, and the handler guard still holds the sales member to
 *   the owner.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inquiry_handler_reassignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            // sales, technical, accounting or logistics: the part that changed hands.
            $table->string('role', 20);
            $table->foreignId('previous_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('assigned_at');

            $table->index(['inquiry_id', 'assigned_at']);
            $table->index('previous_user_id');
            $table->index('user_id');
        });

        DB::statement("ALTER TABLE inquiry_handler_reassignments ADD CONSTRAINT chk_inquiry_handler_reassignments_role CHECK (role IN ('sales', 'technical', 'accounting', 'logistics'))");
        DB::statement('ALTER TABLE inquiry_handler_reassignments ADD CONSTRAINT chk_inquiry_handler_reassignments_changed CHECK (previous_user_id IS NULL OR user_id IS NULL OR previous_user_id <> user_id)');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION inquiry_handler_reassignments_immutable() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                -- A deleted account's id is cleared by its foreign keys; nothing else changes.
                IF NEW.id = OLD.id AND NEW.inquiry_id = OLD.inquiry_id AND NEW.role = OLD.role
                    AND NEW.assigned_at = OLD.assigned_at
                    AND (NEW.previous_user_id IS NULL OR NEW.previous_user_id IS NOT DISTINCT FROM OLD.previous_user_id)
                    AND (NEW.user_id IS NULL OR NEW.user_id IS NOT DISTINCT FROM OLD.user_id)
                    AND (NEW.assigned_by IS NULL OR NEW.assigned_by IS NOT DISTINCT FROM OLD.assigned_by) THEN
                    RETURN NEW;
                END IF;

                RAISE EXCEPTION 'A staff reassignment is never changed.' USING ERRCODE = 'check_violation';
            END
            $$
            SQL);

        DB::statement('CREATE TRIGGER trg_inquiry_handler_reassignments_immutable BEFORE UPDATE ON inquiry_handler_reassignments FOR EACH ROW EXECUTE FUNCTION inquiry_handler_reassignments_immutable()');

        DB::statement(self::ownerGuard(changeable: true));
    }

    public function down(): void
    {
        DB::statement(self::ownerGuard(changeable: false));
        Schema::dropIfExists('inquiry_handler_reassignments');
        DB::statement('DROP FUNCTION IF EXISTS inquiry_handler_reassignments_immutable()');
    }

    /**
     * The walk-in owner's guard: always a sales user; before this, fixed once set.
     */
    private static function ownerGuard(bool $changeable): string
    {
        $fixed = $changeable ? '' : <<<'SQL'
                IF TG_OP = 'UPDATE' AND OLD.owner_user_id IS NOT NULL AND NEW.owner_user_id IS DISTINCT FROM OLD.owner_user_id THEN
                    RAISE EXCEPTION 'The owner of inquiry % cannot change once set.', OLD.reference USING ERRCODE = 'check_violation';
                END IF;

            SQL;

        return <<<SQL
            CREATE OR REPLACE FUNCTION inquiries_owner_guard() RETURNS trigger LANGUAGE plpgsql AS \$\$
            BEGIN
            {$fixed}
                IF NEW.owner_user_id IS NOT NULL
                    AND (TG_OP = 'INSERT' OR NEW.owner_user_id IS DISTINCT FROM OLD.owner_user_id)
                    AND NOT EXISTS (
                        SELECT 1 FROM model_has_roles held JOIN roles role ON role.id = held.role_id
                        WHERE held.model_id = NEW.owner_user_id AND role.name = 'sales'
                    ) THEN
                    RAISE EXCEPTION 'The owner of an inquiry must be a sales user.' USING ERRCODE = 'check_violation';
                END IF;

                RETURN NEW;
            END
            \$\$
            SQL;
    }
};
