<?php

namespace App\Models\DocumentMetadata;

class PayrollsMetadata extends DocumentMetadata
{
    protected $table = 'payrolls_metadata';

    protected $fillable = ['document_version_id', 'payroll_number', 'cheque_number'];
}
