<?php

namespace App\Models\DocumentMetadata;

class EndorsementsMetadata extends DocumentMetadata
{
    protected $table = 'endorsements_metadata';

    protected $fillable = ['document_version_id', 'academic_year', 'semester', 'school_id'];

    protected $casts = ['school_id' => 'integer'];
}
