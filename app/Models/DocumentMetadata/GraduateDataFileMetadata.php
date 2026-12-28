<?php

namespace App\Models\DocumentMetadata;

class GraduateDataFileMetadata extends DocumentMetadata
{
    protected $table = 'graduate_data_file_metadata';

    protected $fillable = ['document_version_id'];
}
