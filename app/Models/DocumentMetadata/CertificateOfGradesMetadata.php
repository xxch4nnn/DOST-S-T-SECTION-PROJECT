<?php

namespace App\Models\DocumentMetadata;

class CertificateOfGradesMetadata extends DocumentMetadata
{
    protected $table = 'certificate_of_grades_metadata';

    protected $fillable = ['document_version_id', 'semester', 'year'];

    protected $casts = ['year' => 'integer'];
}
