<?php

namespace App\Models\DocumentMetadata;

class ClearanceMetadata extends DocumentMetadata
{
    protected $table = 'clearance_metadata';

    protected $fillable = ['document_version_id'];
}
