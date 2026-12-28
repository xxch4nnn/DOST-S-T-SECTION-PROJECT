<?php

namespace App\Models\DocumentMetadata;

class CertificateOfRegistrationMetadata extends DocumentMetadata
{
    protected $table = 'certificate_of_registration_metadata';

    protected $fillable = ['document_version_id', 'semester', 'year'];

    protected $casts = ['year' => 'integer'];
}
