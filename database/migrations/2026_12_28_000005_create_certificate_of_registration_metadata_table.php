<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificate_of_registration_metadata', function (Blueprint $table) {
            $table->foreignId('document_version_id')->primary()->constrained('document_versions')->cascadeOnDelete();
            $table->enum('semester', ['1st Semester', '2nd Semester', '3rd Semester', 'Off-Semester'])->nullable();
            $table->integer('year')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificate_of_registration_metadata');
    }
};
