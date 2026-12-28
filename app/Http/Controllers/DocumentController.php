<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Folder;
use App\Models\Scholar;
use App\Services\Scholar\InfoSheetService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    use AuthorizesRequests;

    public const int SINGLE_SCHOLAR_DOWNLOAD = 1;

    public const int MULTIPLE_SCHOLAR_DOWNLOAD = 2;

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
            $this->authorize('download', $doc);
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

        return response()->download(
            $absolutePath,
            $fileName ?? basename($absolutePath),
            $this->noStoreHeaders()
        )->setPrivate();
    }

    /**
     * Headers that keep streamed document bytes out of browser HTTP caches.
     *
     * @return array<string, string>
     */
    private function noStoreHeaders(): array
    {
        return [
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }

    /**
     * View/Stream the specified file inline.
     */
    public function viewFile(string|int $id)
    {
        session_write_close();

        $relativePath = null;
        $fileName = null;
        $version = null;

        $doc = Document::with('currentVersion')->where('uuid', $id)->first();
        if ($doc) {
            $this->authorize('view', $doc);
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
        $noStoreHeaders = $this->noStoreHeaders();

        // Check if client sent If-None-Match header matching current ETag
        $ifNoneMatch = request()->header('If-None-Match');
        if ($ifNoneMatch && (trim($ifNoneMatch) === $etag || trim($ifNoneMatch) === '*')) {
            return response()->noContent(304, ['ETag' => $etag] + $noStoreHeaders);
        }

        $mimeType = (function_exists('mime_content_type') ? @mime_content_type($absolutePath) : null)
            ?? 'application/pdf';

        return response()->file($absolutePath, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="'.($fileName ?? basename($absolutePath)).'"',
            'ETag' => $etag,
        ] + $noStoreHeaders)->setPrivate();
    }

    public function deleteDocument(string|int $document)
    {
        $document = Document::findOrFail($document);
        $documentable = $document->documentable;
        $document->delete();

        if ($documentable instanceof Scholar) {
            return to_route('scholars.show', $documentable->id);
        }

        if ($documentable instanceof Folder) {
            return to_route('admin-records.show', $documentable);
        }

        return to_route('admin-records.index');
    }

    /**
     * Stream a scholar's generated temporary Information Sheet PDF inline.
     */
    public function viewTemporaryInfoSheet(Scholar $scholar, InfoSheetService $infoSheetService)
    {
        session_write_close();

        $pdfStream = $infoSheetService->generateInfoSheetStream($scholar);
        $resolvedName = $infoSheetService->defaultInfoSheetFilename($scholar);

        return response()->stream(
            function () use ($pdfStream): void {
                $chunkSize = 65536;
                $length = strlen($pdfStream);

                for ($offset = 0; $offset < $length; $offset += $chunkSize) {
                    echo substr($pdfStream, $offset, $chunkSize);
                    flush();

                    if (connection_aborted() !== 0) {
                        break;
                    }
                }
            },
            200,
            [
                'Content-Type' => 'application/pdf',
                'Content-Length' => (string) strlen($pdfStream),
                'Content-Disposition' => 'inline; filename="'.$resolvedName.'"',
                'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
                'Pragma' => 'no-cache',
                'Expires' => '0',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    public function downloadBatchSingleExport(Request $request, string $exportId): StreamedResponse
    {
        session_write_close();

        if ((int) $request->query('user') !== (int) Auth::id()) {
            abort(403, 'Unauthorized export download request.');
        }

        $safeExportId = preg_replace('/[^A-Za-z0-9_-]/', '', $exportId);
        $rawFileName = (string) $request->query('fileName', '');
        $safeFileName = basename(str_replace('\\', '/', $rawFileName));

        if (
            $safeExportId === ''
            || $safeFileName === ''
            || $safeFileName !== $rawFileName
            || str_contains($safeFileName, '..')
            || ! Str::contains($safeFileName, $safeExportId)
        ) {
            abort(403, 'Unable to find the name of the export file.');
        }

        $relativePath = $this->generateRelativePath($safeExportId, self::SINGLE_SCHOLAR_DOWNLOAD, $safeFileName);

        if (! Storage::disk('local')->exists($relativePath)) {
            abort(404, 'Export archive not found or has already expired.');
        }

        $absolutePath = Storage::disk('local')->path($relativePath);
        $fileSize = file_exists($absolutePath) ? filesize($absolutePath) : false;

        $downloadName = Str::finish(
            Str::replace("_{$safeExportId}", '', pathinfo($safeFileName, PATHINFO_FILENAME)),
            '.zip'
        );

        $headers = [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($fileSize !== false) {
            $headers['Content-Length'] = (string) $fileSize;
        }

        return response()->streamDownload(function () use ($absolutePath): void {
            ignore_user_abort(true);

            // Flush any existing output buffer without destroying buffers owned
            // by the caller (for example, the HTTP test client's capture buffer).
            if (ob_get_level() > 0) {
                @ob_flush();
            }

            $handle = fopen($absolutePath, 'rb');
            if ($handle === false) {
                return;
            }

            try {
                while (! feof($handle)) {
                    if (connection_aborted() !== 0) {
                        break;
                    }
                    echo fread($handle, 1024 * 1024);
                    if (ob_get_level() > 0) {
                        @ob_flush();
                    }
                    flush();
                }
            } finally {
                fclose($handle);
                @unlink($absolutePath);
            }
        }, $downloadName, $headers);
    }

    /**
     * Stream a pre-compiled batch scholar ZIP export in chunks and delete it after sending.
     */
    public function downloadBatchMultipleExport(Request $request, string $exportId): StreamedResponse
    {
        session_write_close();

        if ((int) $request->query('user') !== (int) Auth::id()) {
            abort(403, 'Unauthorized export download request.');
        }

        $safeExportId = preg_replace('/[^A-Za-z0-9_-]/', '', $exportId);
        $relativePath = $this->generateRelativePath(safeExportId: $safeExportId, type: self::MULTIPLE_SCHOLAR_DOWNLOAD);

        if ($safeExportId === '' || ! Storage::disk('local')->exists($relativePath)) {
            abort(404, 'Export archive not found or has already expired.');
        }

        $absolutePath = Storage::disk('local')->path($relativePath);
        $fileSize = file_exists($absolutePath) ? filesize($absolutePath) : false;

        $headers = [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($fileSize !== false) {
            $headers['Content-Length'] = (string) $fileSize;
        }

        return response()->streamDownload(function () use ($absolutePath): void {
            ignore_user_abort(true);

            // Flush any existing output buffer without destroying buffers owned
            // by the caller (for example, the HTTP test client's capture buffer).
            if (ob_get_level() > 0) {
                @ob_flush();
            }

            $handle = fopen($absolutePath, 'rb');
            if ($handle === false) {
                return;
            }

            try {
                while (! feof($handle)) {
                    if (connection_aborted() !== 0) {
                        break;
                    }
                    echo fread($handle, 1024 * 1024);
                    if (ob_get_level() > 0) {
                        @ob_flush();
                    }
                    flush();
                }
            } finally {
                fclose($handle);
                @unlink($absolutePath);
            }
        }, 'Scholar_Information.zip', $headers);
    }

    private function generateRelativePath(string $safeExportId = '', int $type = 0, string $fileName = ''): string
    {
        return match ($type) {
            self::MULTIPLE_SCHOLAR_DOWNLOAD => "temp/Scholar_Information_{$safeExportId}.zip",
            self::SINGLE_SCHOLAR_DOWNLOAD => 'temp/'.Str::finish(basename($fileName), '.zip'),
            default => throw new \InvalidArgumentException('Invalid type.'),
        };
    }
}
