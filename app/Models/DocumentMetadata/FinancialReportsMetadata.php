<?php

namespace App\Models\DocumentMetadata;

class FinancialReportsMetadata extends DocumentMetadata
{
    protected $table = 'financial_reports_metadata';

    protected $fillable = ['document_version_id', 'financial_report_type', 'report_number', 'implementing_agency', 'project', 'start_date', 'end_date'];
}
