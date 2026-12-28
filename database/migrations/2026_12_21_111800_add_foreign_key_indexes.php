<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * PostgreSQL does not automatically index foreign key columns (unlike MySQL InnoDB),
     * so every FK that is not already the leading column of an existing index gets an
     * explicit B-tree index here.
     *
     * Guarded to pgsql: MySQL already creates an index for each FK, and SQLite is only
     * used for local/test databases.
     */
    public function up(): void
    {
        if (! $this->isPostgres()) {
            return;
        }

        Schema::table('scholars', function (Blueprint $table) {
            $table->index('scholarship_id', 'scholars_scholarship_id_idx');
            $table->index('scholarship_type_id', 'scholars_scholarship_type_id_idx');
            $table->index('clearance_status_id', 'scholars_clearance_status_id_idx');
            $table->index('region_id', 'scholars_region_id_idx');
            $table->index('province_id', 'scholars_province_id_idx');
            $table->index('school_id', 'scholars_school_id_idx');
            $table->index('course_id', 'scholars_course_id_idx');
            $table->index('municipality_id', 'scholars_municipality_id_idx');
            $table->index('barangay_id', 'scholars_barangay_id_idx');
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->index('latest_version_id', 'documents_latest_version_id_idx');
        });

        Schema::table('document_versions', function (Blueprint $table) {
            $table->index('file_type_id', 'document_versions_file_type_id_idx');
            $table->index('uploaded_by', 'document_versions_uploaded_by_idx');
        });

        Schema::table('folders', function (Blueprint $table) {
            $table->index('user_id', 'folders_user_id_idx');
        });

        Schema::table('file_types', function (Blueprint $table) {
            $table->index('file_group_id', 'file_types_file_group_id_idx');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index('user_id', 'audit_logs_user_id_idx');
        });

        Schema::table('offline_queue', function (Blueprint $table) {
            $table->index('user_id', 'offline_queue_user_id_idx');
        });
    }

    public function down(): void
    {
        if (! $this->isPostgres()) {
            return;
        }

        Schema::table('scholars', function (Blueprint $table) {
            $table->dropIndex('scholars_scholarship_id_idx');
            $table->dropIndex('scholars_scholarship_type_id_idx');
            $table->dropIndex('scholars_clearance_status_id_idx');
            $table->dropIndex('scholars_region_id_idx');
            $table->dropIndex('scholars_province_id_idx');
            $table->dropIndex('scholars_school_id_idx');
            $table->dropIndex('scholars_course_id_idx');
            $table->dropIndex('scholars_municipality_id_idx');
            $table->dropIndex('scholars_barangay_id_idx');
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->dropIndex('documents_latest_version_id_idx');
        });

        Schema::table('document_versions', function (Blueprint $table) {
            $table->dropIndex('document_versions_file_type_id_idx');
            $table->dropIndex('document_versions_uploaded_by_idx');
        });

        Schema::table('folders', function (Blueprint $table) {
            $table->dropIndex('folders_user_id_idx');
        });

        Schema::table('file_types', function (Blueprint $table) {
            $table->dropIndex('file_types_file_group_id_idx');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('audit_logs_user_id_idx');
        });

        Schema::table('offline_queue', function (Blueprint $table) {
            $table->dropIndex('offline_queue_user_id_idx');
        });
    }

    private function isPostgres(): bool
    {
        return DB::getDriverName() === 'pgsql';
    }
};
