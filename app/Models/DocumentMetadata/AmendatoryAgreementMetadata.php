<?php

namespace App\Models\DocumentMetadata;

class AmendatoryAgreementMetadata extends DocumentMetadata
{
    protected $table = 'amendatory_agreement_metadata';

    protected $fillable = ['document_version_id'];
}
