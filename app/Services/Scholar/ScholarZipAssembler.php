<?php

namespace App\Services\Scholar;

use App\Models\Scholar;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class ScholarZipAssembler
{
    public function __construct(
        private readonly InfoSheetService $infoSheetService,
        private readonly ScholarProfileService $profileService,
    ) {}

    /**
     * Assemble a downloadable ZIP archive for a scholar from grouped document rows.
     *
     * This method reports progress only. It deliberately never emits the final
     * "ready" event: only the caller (Livewire component or queue job) knows the
     * signed download URL, so the caller owns that broadcast.
     *
     * @param  array<string, array<int, array<string, mixed>>>  $groupedDocuments
     */
    public function buildScholarZip(
        Scholar $scholar,
        int $userId,
        string $exportId,
        array $groupedDocuments,
        bool $includeInformation = true
    ): string {
        $scholar->loadMissing([
            'scholarship',
            'scholarshipType',
            'school',
            'course',
            'region',
            'province',
            'municipality',
            'barangay',
            'clearanceStatus',
        ]);

        $needsTemporaryInfoSheet = $includeInformation && ! $this->infoSheetService->hasUploadedInfoSheet($scholar);
        $exportFiles = [];
        $disk = Storage::disk('local');

        foreach ($groupedDocuments as $files) {
            foreach ($files as $file) {
                if (empty($file['file_path'])) {
                    continue;
                }

                $absolutePath = $disk->path($file['file_path']);
                if (! is_file($absolutePath)) {
                    continue;
                }

                $exportFiles[] = [
                    'absolute_path' => $absolutePath,
                    'entry_name' => 'documents/'
                        .Str::replace(' ', '_', (string) $file['file_type_name']).'/'
                        .Str::replace(' ', '_', (string) $file['file_name']),
                ];
            }
        }

        $totalFiles = count($exportFiles) + ($needsTemporaryInfoSheet ? 1 : 0);
        $processedFiles = 0;
        $reportedPercent = 10;

        $starting_name = $scholar->last_name.'_'.$scholar->first_name;
        $zipFileName = $starting_name.'_'.$exportId.'.zip';

        // Create a temporary folder for the ZIP File.
        Storage::disk('local')->makeDirectory('temp');

        // Creates the temporary path for the zip file
        $zipPath = Storage::disk('local')->path('temp/'.$zipFileName);
        $zip = new ZipArchive;
        $openResult = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($openResult !== true) {
            throw new RuntimeException('Failed to open ZIP archive. Error code: '.$openResult);
        }

        if ($includeInformation) {
            $zip->addFromString($starting_name.'.json', $this->profileService->getScholarProfileAsJSON($scholar));
            $zip->addFromString($starting_name.'.txt', $this->profileService->getScholarProfileAsTXT($scholar));

            if ($needsTemporaryInfoSheet) {
                $this->infoSheetService->appendTemporaryInfoSheetToZip($scholar, $zip);
            }
        }

        foreach ($exportFiles as $exportFile) {
            $zip->addFile($exportFile['absolute_path'], $exportFile['entry_name']);

            $processedFiles++;
            $percent = $this->exportProgressPercent($processedFiles, $totalFiles);

            // Only broadcast real changes: repeating a percentage just costs Reverb round-trips.
            if ($percent > $reportedPercent) {
                $reportedPercent = $percent;

                $this->reportExportProgress(
                    $userId,
                    $exportId,
                    $percent,
                    "Compiling documents {$processedFiles} of {$totalFiles}..."
                );
            }
        }

        $zip->close();

        return $zipPath;
    }

    /**
     * Map "N of M files" onto the 10–99 stretch of the progress bar.
     */
    public function exportProgressPercent(int $processedFiles, int $totalFiles): int
    {
        if ($totalFiles <= 0) {
            return 99;
        }

        return min(10 + intdiv(89 * $processedFiles, $totalFiles), 99);
    }

    /**
     * Push a progress tick to the export channel.
     *
     * A dead Reverb socket must never abort a ZIP that is already being built,
     * so failures are reported instead of thrown — same contract as the job.
     */
    public function reportExportProgress(int $userId, string $exportId, int $percent, string $label): void
    {
        // Persist progress first so polling clients still see updates when Reverb is down.
        app(ScholarExportStatus::class)->notify(
            $userId,
            $exportId,
            $percent,
            $label,
            ScholarExportStatus::STATUS_PROCESSING
        );
    }

    /**
     * Narrow the full grouped-document map down to the file types and UUIDs the user ticked.
     *
     * An empty UUID list means "every document of the selected file types", which is
     * how whole-file-type selection behaves on the batch export.
     *
     * @param  array<string, array<int, array<string, mixed>>>  $groupedDocuments
     * @param  array<int, mixed>  $fileTypes
     * @param  array<int, mixed>  $documentUuids
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function filterGroupedDocumentsForExport(
        array $groupedDocuments,
        array $fileTypes,
        array $documentUuids,
        bool $includeInformation
    ): array {
        $fileTypes = self::normalizeStringList($fileTypes);
        $documentUuids = self::normalizeStringList($documentUuids);

        // Keep only the file types the user ticked.
        $selectedGroups = array_intersect_key($groupedDocuments, array_flip($fileTypes));

        // Then keep only the individual documents they ticked inside those types.
        if (! empty($documentUuids)) {
            foreach ($selectedGroups as $fileType => $files) {
                $selectedGroups[$fileType] = array_values(array_filter(
                    $files,
                    static fn (array $file): bool => in_array(
                        (string) ($file['document_uuid'] ?? ''),
                        $documentUuids,
                        true
                    )
                ));
            }
        }

        // Drop file types left empty by the UUID filter.
        $selectedGroups = array_filter($selectedGroups, static fn (array $files): bool => ! empty($files));

        // "Information Sheet" is its own checkbox: honour it even when no individual
        // Information Sheet card was ticked, provided the scholar actually has one.
        if ($includeInformation && ! isset($selectedGroups['Information Sheet']) && isset($groupedDocuments['Information Sheet'])) {
            $selectedGroups['Information Sheet'] = $groupedDocuments['Information Sheet'];
        }

        return $selectedGroups;
    }

    /**
     * Trim, drop empties and de-duplicate a list of user-supplied strings.
     *
     * @param  array<int|string, mixed>  $values
     * @return array<int, string>
     */
    public static function normalizeStringList(array $values): array
    {
        $normalized = array_map(static fn ($value): string => trim((string) $value), $values);

        return array_values(array_unique(array_filter(
            $normalized,
            static fn (string $value): bool => $value !== ''
        )));
    }
}
