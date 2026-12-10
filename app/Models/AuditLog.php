<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditLog extends Model
{
    use HasFactory;

    // public $timestamps = false;

    protected $fillable = [
        'user_id', 'action', 'record_type', 'record_id',
        'before_payload', 'after_payload', 'ip_address',
    ];

    protected $casts = [
        'before_payload' => 'array',
        'after_payload' => 'array',
    ];

    public function loggable()
    {
        return $this->morphTo('loggable', 'record_type', 'record_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    private static function writeAudit(
        string $action, 
        Scholar $scholar, 
        ?array $before, 
        ?array $after
    ): void {
        $userId = Auth::id();
        if (! $userId) {
            return;
        }

        AuditLog::query()->create([
            'user_id' => $userId,
            'action' => $action,
            'record_type' => Scholar::class,
            'record_id' => $scholar->id,
            'before_payload' => $before,
            'after_payload' => $after,
            'ip_address' => request()->ip() ?? '127.0.0.1',
        ]);
    }

    public static function recordDocumentAccess(
        string $action, // 'viewed' | 'downloaded' | 'printed' 
        Scholar $scholar, 
        array $files,
        string $deliveryMode = 'inline'
    ): void {
        $action = str($action)->lower();
        $after_payload = [
            'delivery_mode' => $deliveryMode,
            'items' => array_values($files)
        ];

        AuditLog::writeAudit($action, $scholar, null, $after_payload);
    }

    public static function recordBatchDocumentAccess(
        string $action, // 'downloaded' | 'printed'
        array $selectedIds,
        array $fileTypesIncluded,
        string $deliveryMode = 'batch'
    ): void {
        $userId = Auth::id();
        if (! $userId) {
            return;
        }

        $after_payload = [
            'delivery_mode' => $deliveryMode,
            'selected_ids' => array_values(array_map('intval', $selectedIds)),
            'file_types_included' => array_values(array_map('strval', $fileTypesIncluded)),
        ];

        AuditLog::query()->create([
            'user_id' => $userId,
            'action' => (string) str($action)->lower(),
            'record_type' => Scholar::class,
            'record_id' => null,
            'before_payload' => null,
            'after_payload' => $after_payload,
            'ip_address' => request()->ip() ?? '127.0.0.1',
        ]);
    }
}
