<?php

namespace App\Models\DocumentMetadata;

class InformationSheetMetadata extends DocumentMetadata
{
    protected $table = 'information_sheet_metadata';

    protected $fillable = ['document_version_id'];
}
