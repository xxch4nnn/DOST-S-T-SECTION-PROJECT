<?php

namespace App\Models\DocumentMetadata;

class CommunicationsMetadata extends DocumentMetadata
{
    protected $table = 'communications_metadata';

    protected $fillable = ['document_version_id', 'title', 'communication_type', 'recipient_agency', 'recipient_person', 'sender'];
}
