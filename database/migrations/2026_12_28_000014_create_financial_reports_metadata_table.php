<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_reports_metadata', function (Blueprint $table) {
            $table->foreignId('document_version_id')->primary()->constrained('document_versions')->cascadeOnDelete();
            $table->enum('financial_report_type', ['Annual', 'Semi-Annual', 'Quarterly', 'Monthly'])->nullable();
            $table->string('report_number')->nullable();
            $table->string('implementing_agency')->nullable();
            $table->string('project')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_reports_metadata');
    }
};
