<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\Document;
use Illuminate\Support\Facades\Auth;

class DocumentObserver
{
    public bool $afterCommit = true;

    public function created(Document $file): void {}

    public function updated(Document $file): void {}

    public function deleted(Document $document)
    {
        if (! $document->isForceDeleting()) {
            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'deleted',
                'record_type' => Document::class,
                'record_id' => $document->uuid,
                'before_payload' => $document->toArray(),
                'after_payload' => null,
                'ip_address' => request()->ip() ?? '127.0.0.1',
            ]);
        }
    }

    public function restored(Document $file): void {}

    public function forceDeleted(Document $file): void {}
}
