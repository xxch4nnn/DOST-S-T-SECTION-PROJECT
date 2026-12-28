<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {

        Schema::create('folders', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->foreignUuid('parent_uuid')->nullable()->constrained('folders', 'uuid')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users', 'id')->nullOnDelete();
            $table->string('name', 100)->nullable(false);
            $table->string('path', 500)->unique()->nullable(false);
            $table->text('description')->nullable(false);
            $table->string('record_type', 100)->nullable();
            $table->string('series_number', 100)->nullable();
            $table->string('title', 255)->nullable();
            $table->string('recipient', 150)->nullable();
            $table->integer('year')->nullable();
            $table->string('quarter', 10)->nullable();
            $table->boolean('for_disposal')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users', 'id')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['parent_uuid', 'name'], 'unique_folder_name_per_parent');
            $table->index('parent_uuid', 'folder_parent_uuid_idx');
            $table->index('created_by', 'folder_created_by_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('folders');
    }
};
