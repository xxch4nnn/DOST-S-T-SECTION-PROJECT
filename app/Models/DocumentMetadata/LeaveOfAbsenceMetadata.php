<?php

namespace App\Models\DocumentMetadata;

class LeaveOfAbsenceMetadata extends DocumentMetadata
{
    protected $table = 'leave_of_absence_metadata';

    protected $fillable = ['document_version_id'];
}
