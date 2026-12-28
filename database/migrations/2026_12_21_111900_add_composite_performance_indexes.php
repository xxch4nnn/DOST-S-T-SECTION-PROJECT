<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Composite and sort indexes driven by the application's hot query paths.
     */
    public function up(): void
    {
        Schema::table('scholars', function (Blueprint $table) {
            // getYearFolders(): SUM(CASE WHEN clearance_status_id = ? ...) GROUP BY year_of_award
            $table->index(['clearance_status_id', 'year_of_award'], 'scholars_clearance_year_idx');
        });

        Schema::table('documents', function (Blueprint $table) {
            // AdminRecords listing: ORDER BY documents.created_at DESC
            $table->index('created_at', 'documents_created_at_idx');
        });

        Schema::table('document_versions', function (Blueprint $table) {
            // Duplicate filename check: whereHas('document', ...)->where('original_filename', ...)
            $table->index(['document_uuid', 'original_filename'], 'document_versions_document_filename_idx');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            // AuditLogs/Notifications feeds: ->latest()->paginate()/take(30) + whereDate range
            $table->index('created_at', 'audit_logs_created_at_idx');
            // Action filter + DISTINCT action dropdown
            $table->index('action', 'audit_logs_action_idx');
        });

        Schema::table('provinces', function (Blueprint $table) {
            // Cascading dropdowns: where('region_id', ...)->orderBy('name')
            $table->index(['region_id', 'name'], 'provinces_region_name_idx');
        });

        Schema::table('municipalities', function (Blueprint $table) {
            // Cascading dropdowns: where('province_id', ...)->orderBy('name')
            $table->index(['province_id', 'name'], 'municipalities_province_name_idx');
        });

        Schema::table('barangays', function (Blueprint $table) {
            // Cascading dropdowns: where('municipality_id', ...)->orderBy('name')
            $table->index(['municipality_id', 'name'], 'barangays_municipality_name_idx');
        });
    }

    public function down(): void
    {
        Schema::table('barangays', function (Blueprint $table) {
            $table->dropIndex('barangays_municipality_name_idx');
        });

        Schema::table('municipalities', function (Blueprint $table) {
            $table->dropIndex('municipalities_province_name_idx');
        });

        Schema::table('provinces', function (Blueprint $table) {
            $table->dropIndex('provinces_region_name_idx');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('audit_logs_action_idx');
            $table->dropIndex('audit_logs_created_at_idx');
        });

        Schema::table('document_versions', function (Blueprint $table) {
            $table->dropIndex('document_versions_document_filename_idx');
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->dropIndex('documents_created_at_idx');
        });

        Schema::table('scholars', function (Blueprint $table) {
            $table->dropIndex('scholars_clearance_year_idx');
        });
    }
};
