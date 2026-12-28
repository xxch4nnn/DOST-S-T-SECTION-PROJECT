<?php

namespace App\Models\DocumentMetadata;

class ScholarshipAgreementMetadata extends DocumentMetadata
{
    protected $table = 'scholarship_agreement_metadata';

    protected $fillable = ['document_version_id'];
}
