<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('communications_metadata', function (Blueprint $table) {
            $table->foreignId('document_version_id')->primary()->constrained('document_versions')->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->enum('communication_type', ['Outgoing', 'Incoming', 'Inter-office'])->nullable();
            $table->string('recipient_agency')->nullable();
            $table->string('recipient_person')->nullable();
            $table->string('sender')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('communications_metadata');
    }
};
