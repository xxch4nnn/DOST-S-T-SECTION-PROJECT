<?php

namespace App\Models\DocumentMetadata;

use App\Models\DocumentVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

abstract class DocumentMetadata extends Model
{
    protected $primaryKey = 'document_version_id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $guarded = [];

    public function documentVersion(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'document_version_id');
    }
}
