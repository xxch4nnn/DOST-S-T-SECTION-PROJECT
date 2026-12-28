<?php

namespace App\Models\DocumentMetadata;

class ProspectusMetadata extends DocumentMetadata
{
    protected $table = 'prospectus_metadata';

    protected $fillable = ['document_version_id'];
}
