<?php

namespace App\Models\DocumentMetadata;

class MemorandumsMetadata extends DocumentMetadata
{
    protected $table = 'memorandums_metadata';

    protected $fillable = ['document_version_id', 'series_number', 'subject'];
}
