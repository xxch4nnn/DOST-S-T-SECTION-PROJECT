<?php

namespace App\Jobs;

use App\Actions\Scholar\BuildBatchScholarZipAction;
use App\Services\Scholar\ScholarExportStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;


class BuildScholarExportZip implements ShouldQueue
{
    use Queueable, InteractsWithQueue, Dispatchable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 1;

    public bool $failOnTimeout = true;

    /**
     * Initializes the parameters of the job instance.
     * @param array<int, int|string> $scholarIds
     * @param array<int, string> $fileTypes
     */
    public function __construct(
        public string $exportId,
        public int $userId,
        public array $scholarIds,
        public array $fileTypes,
        public bool $selectAll = false
    ){
        // Normalize once so the action, the temp path, and the status cache
        // always agree on the same export ID.
        $this->exportId = preg_replace('/[^A-Za-z0-9_-]/', '', $exportId) ?: Str::uuid()->toString();
    }

    /**
     * Execute the job.
     */
    public function handle(BuildBatchScholarZipAction $batchZip): void
    {
        @ini_set("memory_limit", "512M");
        @set_time_limit(0);

        $exportId = $this->exportId;

        $this->broadcast(3, "Starting export...", "processing");

        try {
            if ($this->selectAll){
                $batchZip->downloadAllScholarsDocuments(
                    $exportId, 
                    $this->scholarIds,
                    $this->userId
                );
            } else {
                $batchZip->downloadSelectedScholarsDocuments(
                    $this->userId,
                    $exportId,
                    $this->scholarIds,
                    $this->fileTypes
                );
            }
        } catch (Throwable $e) {
            $this->broadcast(0, 'Export failed.', 'failed', errorMessage: $e->getMessage());
            throw $e;
        }

        $relativePath = "temp/Scholar_Information_{$exportId}.zip";

        if (!Storage::disk("local")->exists($relativePath)){
            $this->broadcast(0, "Archive was not created.", "failed", errorMessage: "The ZIP Archive could not be located after building.");

            return;
        }

        $downloadUrl = URL::temporarySignedRoute(
            'scholars.exports.multiple.download',
            now()->addMinutes(10),
            [
                'exportId' => $exportId,
                'user'     => $this->userId
            ]
        );

        $this->broadcast(100, "Download ready!", 'ready', downloadUrl: $downloadUrl);

        /**
         * Example of a signed route: /scholars/exports/{exportId}/download?expires={expires}&user={userId}&signature={signature}
         * 
         * http://localhost:8000/scholars/exports/c0ed0de2-b3f3-4854-a149-a4ee730b5010/download?expires=1796914753&user=2&signature=5b0da91b448fb935d9ef5c0a77eff5b185a532ef6f4b24ee6f5f154155862e44
         */
    }

    public function failed(?Throwable $e): void
    {
        // Cleanup must never hide the failure from polling clients.
        try {
            $relativePath = "temp/Scholar_Information_{$this->exportId}.zip";
            $disk = Storage::disk('local');
            if ($disk->exists($relativePath)) {
                $disk->delete($relativePath);
            }
        } catch (Throwable $storageError) {
            report($storageError);
        }

        $this->broadcast(0, "Export failed.", "failed", errorMessage: $e?->getMessage() ?? "Unknown server error.");
    }

    private function broadcast(
        int $percent,
        string $label, 
        string $type, 
        ?string $downloadUrl = null,
        ?string $errorMessage = null 
    ){
        // Persist the status BEFORE broadcasting: when Reverb is down the
        // broadcast is swallowed but polling clients still get progress and
        // the signed download URL.
        app(ScholarExportStatus::class)->notify(
            (int) $this->userId,
            $this->exportId,
            $percent,
            $label,
            $type,
            $downloadUrl,
            $errorMessage
        );
    }
}
