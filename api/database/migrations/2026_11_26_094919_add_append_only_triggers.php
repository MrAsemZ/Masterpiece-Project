<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (['audit_log', 'journal_entries', 'journal_lines'] as $table) {
            $triggerBase = 'rasin_'.$table;

            DB::unprepared("CREATE TRIGGER {$triggerBase}_before_update BEFORE UPDATE ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$table} is append-only'");
            DB::unprepared("CREATE TRIGGER {$triggerBase}_before_delete BEFORE DELETE ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$table} is append-only'");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (['audit_log', 'journal_entries', 'journal_lines'] as $table) {
            $triggerBase = 'rasin_'.$table;
            DB::unprepared("DROP TRIGGER IF EXISTS {$triggerBase}_before_update");
            DB::unprepared("DROP TRIGGER IF EXISTS {$triggerBase}_before_delete");
        }
    }
};
