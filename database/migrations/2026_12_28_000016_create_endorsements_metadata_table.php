<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('endorsements_metadata', function (Blueprint $table) {
            $table->foreignId('document_version_id')->primary()->constrained('document_versions')->cascadeOnDelete();
            $table->text('academic_year')->nullable();
            $table->enum('semester', ['1st Semester', '2nd Semester', '3rd Semester', 'Off-Semester'])->nullable();
            $table->foreignId('school_id')->nullable()->constrained('schools')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('endorsements_metadata');
    }
};
