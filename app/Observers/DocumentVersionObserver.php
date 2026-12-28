<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DocumentVersion;
use Illuminate\Support\Facades\Auth;

class DocumentVersionObserver
{
    public bool $afterCommit = true;

    public function created(DocumentVersion $documentVersion): void
    {
        $documentVersion->loadMissing('document');
        $parentDocument = $documentVersion->document;

        $previousVersion = DocumentVersion::where('document_uuid', $documentVersion->document_uuid)
            ->where('id', '!=', $documentVersion->id)
            ->orderByDesc('version_number')
            ->first();

        $docData = $parentDocument ? $parentDocument->attributesToArray() : [];

        $beforePayload = $previousVersion
            ? array_merge($docData, ['current_version' => $previousVersion->attributesToArray()])
            : null;

        $afterPayload = array_merge($docData, ['current_version' => $documentVersion->attributesToArray()]);

        if ($parentDocument) {
            $parentDocument->forceFill([
                'latest_version_id' => $documentVersion->id,
            ])->save();
        }

        AuditLog::create([
            'user_id' => Auth::id() ?? 2,
            'action' => ($documentVersion->version_number ?? 1) > 1 ? 'updated' : 'created',
            'record_type' => Document::class,
            'record_id' => $documentVersion->document_uuid,
            'before_payload' => $beforePayload,
            'after_payload' => $afterPayload,
            'ip_address' => request()->ip() ?? '127.0.0.1',
        ]);
    }

    public function updated(DocumentVersion $document): void
    {
        $document->loadMissing('document');
        $parentDocument = $document->document;
        $docData = $parentDocument ? $parentDocument->attributesToArray() : [];

        $beforePayload = array_merge($docData, ['current_version' => $document->getOriginal()]);
        $afterPayload = array_merge($docData, ['current_version' => $document->attributesToArray()]);

        AuditLog::create([
            'user_id' => Auth::id() ?? 2,
            'action' => 'updated',
            'record_type' => Document::class,
            'record_id' => $document->document_uuid,
            'before_payload' => $beforePayload,
            'after_payload' => $afterPayload,
            'ip_address' => request()->ip() ?? '127.0.0.1',
        ]);
    }

    public function deleted(DocumentVersion $documentVersion): void
    {
        $documentVersion->loadMissing('document');
        $parentDocument = $documentVersion->document;

        if (! $parentDocument) {
            return;
        }

        if ((int) $parentDocument->latest_version_id !== (int) $documentVersion->id) {
            return;
        }

        $previousVersion = DocumentVersion::where('document_uuid', $documentVersion->document_uuid)
            ->where('id', '!=', $documentVersion->id)
            ->orderByDesc('version_number')
            ->first();

        $parentDocument->forceFill([
            'latest_version_id' => $previousVersion?->id,
        ])->save();
    }
}
