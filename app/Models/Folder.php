<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Folder extends Model
{
    use SoftDeletes;

    protected $primaryKey = 'uuid';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = true;

    protected $fillable = [
        'uuid',
        'parent_uuid',
        'user_id',
        'name',
        'path',
        'description',
        'record_type',
        'series_number',
        'title',
        'recipient',
        'year',
        'quarter',
        'for_disposal',
        'created_by',
    ];

    protected $casts = [
        'year' => 'integer',
        'for_disposal' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (Folder $folder): void {
            if (empty($folder->uuid)) {
                $folder->uuid = (string) Str::uuid();
            }

            if (empty($folder->name)) {
                $folder->name = Str::limit(
                    (string) ($folder->title ?: ($folder->series_number ?: ($folder->record_type ?: 'Administrative Record'))),
                    100,
                    ''
                );
            }

            if (empty($folder->path)) {
                $folder->path = 'admin-records/'.$folder->uuid;
            }

            if ($folder->description === null) {
                $folder->description = '';
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }
}
