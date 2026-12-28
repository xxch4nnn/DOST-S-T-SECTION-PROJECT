<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the latest_version_id column that backs the documents -> document_versions pointer.
     */
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->unsignedBigInteger('latest_version_id')->nullable();
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->foreign('latest_version_id')
                ->references('id')
                ->on('document_versions')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropForeign(['latest_version_id']);
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('latest_version_id');
        });
    }
};
