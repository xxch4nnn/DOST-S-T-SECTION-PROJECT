<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Partial indexes are PostgreSQL-only (MySQL has no partial index syntax), so this
     * migration is a no-op on other drivers. CONCURRENTLY avoids blocking writes while
     * the index builds, which requires running outside a transaction.
     */
    public $withinTransaction = false;

    public function up(): void
    {
        if (! $this->isPostgres()) {
            return;
        }

        // getScholarsForYear()/scholarQuery(): filter + ORDER BY year_of_award DESC,
        // last_name, first_name, id on non-deleted scholars.
        DB::statement(
            'CREATE INDEX CONCURRENTLY IF NOT EXISTS scholars_active_year_name_idx
             ON scholars (year_of_award, last_name, first_name, id)
             WHERE deleted_at IS NULL'
        );

        // Duplicate document check: morph lookup on active, non-deleted documents.
        DB::statement(
            'CREATE INDEX CONCURRENTLY IF NOT EXISTS documents_active_morph_idx
             ON documents (documentable_type, documentable_id, deleted_at)
             WHERE deleted_at IS NULL AND status = \'active\''
        );

        // OfflineQueueItem::scopeDue(): pending rows due now, ordered by id.
        DB::statement(
            'CREATE INDEX CONCURRENTLY IF NOT EXISTS offline_queue_pending_due_idx
             ON offline_queue (available_at, id)
             WHERE status = \'pending\''
        );
    }

    public function down(): void
    {
        if (! $this->isPostgres()) {
            return;
        }

        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS offline_queue_pending_due_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS documents_active_morph_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS scholars_active_year_name_idx');
    }

    private function isPostgres(): bool
    {
        return DB::getDriverName() === 'pgsql';
    }
};
