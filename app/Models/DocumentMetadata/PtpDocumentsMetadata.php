<?php

namespace App\Models\DocumentMetadata;

class PtpDocumentsMetadata extends DocumentMetadata
{
    protected $table = 'ptp_documents_metadata';

    protected $fillable = ['document_version_id'];
}
