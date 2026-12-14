<?php

namespace App\Jobs;

use App\Models\Scholar;
use App\Events\ScholarExportProgressUpdated;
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
    ){}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        @ini_set("memory_limit", "512M");
        @set_time_limit(0);

        $exportId = preg_replace('/[^A-Za-z0-9_-]/', '', $this->exportId) ?: Str::uuid()->toString();

        $this->broadcast(3, "Starting export...", "processing");

        try {
            if ($this->selectAll){
                Scholar::downloadAllScholarsDocuments(
                    $exportId, 
                    $this->scholarIds,
                    $this->userId
                );
            } else {
                Scholar::downloadSelectedScholarsDocuments(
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

        $relativePath = "temp/Scholar_Information_{$this->exportId}.zip";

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

    public function failed(?Throwable $e){
        $exportId = preg_replace('/[^A-Za-z0-9_-]/', '', $this->exportId) ?: Str::uuid()->toString();

        $relativePath = "temp/Scholar_Information_{$exportId}.zip";
        if (Storage::disk("local")->exists($relativePath)){
            Storage::disk("local")->delete($relativePath);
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
        try {
            ScholarExportProgressUpdated::dispatch(
                (int) $this->userId,
                preg_replace('/[^A-Za-z0-9_-]/', '', $this->exportId) ?: Str::uuid()->toString(),
                $percent, 
                $label, 
                $type, 
                $downloadUrl,
                $errorMessage 
            );

        } catch (Throwable $e) {
            report($e);
        }
    }
}
