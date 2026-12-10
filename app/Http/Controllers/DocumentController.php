<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\File;
use App\Models\Scholar;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    use AuthorizesRequests;

    /**
     * Download the specified document (current version).
     */
    public function download(string|int $id)
    {
        session_write_close();

        $relativePath = null;
        $fileName = null;

        $doc = Document::where('uuid', $id)->first();
        if ($doc) {
            $version = $doc->currentVersion;
            $relativePath = $version?->file_path;
            $fileName = $version?->original_filename ?? $version?->stored_filename;
        } else {
            $relativePath = (string) $id;
        }

        if ($relativePath && Storage::disk('local')->exists($relativePath)) {
            $absolutePath = Storage::disk('local')->path($relativePath);
        } elseif ($relativePath && file_exists($relativePath)) {
            $absolutePath = $relativePath;
        } else {
            abort(404, 'File not found on server.');
        }

        return response()->download($absolutePath, $fileName ?? basename($absolutePath));
    }

    /**
     * View/Stream the specified file inline.
     */
    public function viewFile(string|int $id)
    {
        session_write_close();

        $relativePath = null;
        $fileName = null;

        $doc = Document::where('uuid', $id)->first();
        if ($doc) {
            $version = $doc->currentVersion;
            $relativePath = $version?->file_path;
            $fileName = $version?->original_filename ?? $version?->stored_filename;
        } else {
            $relativePath = (string) $id;
        }

        if ($relativePath && Storage::disk('local')->exists($relativePath)) {
            $absolutePath = Storage::disk('local')->path($relativePath);
        } elseif ($relativePath && file_exists($relativePath)) {
            $absolutePath = $relativePath;
        } else {
            abort(404, 'File not found on server.');
        }

        $lastModified = file_exists($absolutePath) ? filemtime($absolutePath) : time();
        $versionKey = $version ? ($version->id.'-'.$version->version_number) : $id;
        $etag = '"'.md5($versionKey.'-'.$lastModified).'"';

        // Check if client sent If-None-Match header matching current ETag
        $ifNoneMatch = request()->header('If-None-Match');
        if ($ifNoneMatch && (trim($ifNoneMatch) === $etag || trim($ifNoneMatch) === '*')) {
            return response()->noContent(304, [
                'ETag' => $etag,
                'Cache-Control' => 'private, no-cache, revalidate',
            ]);
        }

        $mimeType = (function_exists('mime_content_type') ? @mime_content_type($absolutePath) : null)
            ?? 'application/pdf';

        return response()->file($absolutePath, [
            'Content-Type'        => $mimeType,
            'Content-Disposition' => 'inline; filename="' . ($fileName ?? basename($absolutePath)) . '"',
            'ETag'                => $etag,
            'Cache-Control'       => 'private, no-cache, revalidate',
        ]);
    }

    public function deleteDocument(string|int $documentId)
    {
        $document = Document::findOrFail($documentId);
        $document->delete();
        return to_route('scholars.show', $document->scholar_id);
    }

    /**
     * Stream a scholar's generated temporary Information Sheet PDF inline.
     */
    public function viewTemporaryInfoSheet(Scholar $scholar)
    {
        session_write_close();

        return $scholar->streamInfoSheet();
    }

    /**
     * Stream a pre-compiled batch scholar ZIP export in chunks and delete it after sending.
     */
    public function downloadBatchExport(Request $request, string $exportId): StreamedResponse
    {
        session_write_close();

        if ((int) $request->query('user') !== (int) Auth::id()) {
            abort(403, 'Unauthorized export download request.');
        }

        $safeExportId = preg_replace('/[^A-Za-z0-9_-]/', '', $exportId);
        $relativePath = "temp/Scholar_Information_{$safeExportId}.zip";

        if ($safeExportId === '' || !Storage::disk('local')->exists($relativePath)) {
            abort(404, 'Export archive not found or has already expired.');
        }

        $absolutePath = Storage::disk('local')->path($relativePath);
        $fileSize = file_exists($absolutePath) ? filesize($absolutePath) : false;

        $headers = [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
        ];
        if ($fileSize !== false) {
            $headers['Content-Length'] = (string) $fileSize;
        }

        return response()->streamDownload(function () use ($absolutePath): void {
            ignore_user_abort(true);

            while (ob_get_level() > 0) {
                ob_end_flush();
            }

            $handle = fopen($absolutePath, 'rb');
            if ($handle === false) {
                return;
            }

            try {
                while (!feof($handle)) {
                    if (connection_aborted() !== 0) {
                        break;
                    }
                    echo fread($handle, 1024 * 1024);
                    flush();
                }
            } finally {
                fclose($handle);
                @unlink($absolutePath);
            }
        }, 'Scholar_Information.zip', $headers);
    }
}
