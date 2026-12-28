<?php

namespace App\Models\DocumentMetadata;

class ShiftingOrTransferMetadata extends DocumentMetadata
{
    protected $table = 'shifting_or_transfer_metadata';

    protected $fillable = ['document_version_id'];
}
