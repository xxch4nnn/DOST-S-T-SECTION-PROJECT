<?php

namespace App\Models\DocumentMetadata;

class TranscriptOfRecordsMetadata extends DocumentMetadata
{
    protected $table = 'transcript_of_records_metadata';

    protected $fillable = ['document_version_id'];
}
