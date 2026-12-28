<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memorandums_metadata', function (Blueprint $table) {
            $table->foreignId('document_version_id')->primary()->constrained('document_versions')->cascadeOnDelete();
            $table->string('series_number')->nullable();
            $table->string('subject')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memorandums_metadata');
    }
};
