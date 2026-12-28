<?php

namespace App\Actions\Scholar;

use App\Models\Scholar;
use App\Services\Scholar\DocumentQueryService;
use App\Services\Scholar\InfoSheetService;
use App\Services\Scholar\ScholarProfileService;
use App\Services\Scholar\ScholarZipAssembler;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class BuildBatchScholarZipAction
{
    public function __construct(
        private readonly DocumentQueryService $documentQueryService,
        private readonly InfoSheetService $infoSheetService,
        private readonly ScholarProfileService $profileService,
        private readonly ScholarZipAssembler $assembler,
    ) {}

    public function downloadAllScholarsDocuments(string $exportId, array $scholarIds, int $userId): string
    {
        $scholarIds = array_values(array_unique(array_filter(array_map(
            fn ($id): string => trim((string) $id),
            $scholarIds
        ))));

        if (empty($scholarIds)) {
            throw new RuntimeException('No scholars selected for download.');
        }

        $infoSheetTypeId = $this->infoSheetService->infoSheetFileTypeId();
        $selectedScholars = Scholar::whereIn('id', $scholarIds)
            ->with([
                'scholarship',
                'scholarshipType',
                'school',
                'course',
                'region',
                'province',
                'municipality',
                'barangay',
                'clearanceStatus',
            ])
            ->withExists(['documents as has_uploaded_info_sheet' => function ($query) use ($infoSheetTypeId) {
                $query->whereHas('currentVersion', fn ($q) => $q->where('file_type_id', $infoSheetTypeId));
            }])
            ->orderBy('last_name', 'asc')
            ->get()
            ->groupBy(function ($scholar) {
                return (string) ($scholar->year_of_award ?? 'Unknown');
            });

        $groupedByScholar = $this->documentQueryService->getGroupedDocumentsForScholars($scholarIds);
        $disk = Storage::disk('local');

        $currentPercent = 3;
        $reportedPercent = 3;
        $totalScholars = max($selectedScholars->flatten(1)->count(), 1);
        $scholarShare = 97 / $totalScholars;
        $processedScholars = 0;

        // Prepares the ZIP File name & path
        $safeExportId = preg_replace('/[^A-Za-z0-9_-]/', '', $exportId) ?: Str::uuid()->toString();
        $zip = new ZipArchive;
        $zipFileName = "Scholar_Information_{$safeExportId}.zip";

        // Create a temporary folder for the ZIP File.
        if (! Storage::disk('local')->exists('temp')) {
            Storage::disk('local')->makeDirectory('temp');
        }

        // Creates the temporary path for the zip file
        $zipPath = Storage::disk('local')->path('temp/'.$zipFileName);
        $openResult = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($openResult !== true) {
            throw new RuntimeException('Failed to open ZIP archive. Error code: '.$openResult);
        }

        $hasArchivedEntries = false;

        foreach ($selectedScholars as $scholars) {
            foreach ($scholars as $scholar) {
                $scholarStartPercent = $processedScholars * $scholarShare;
                $groupedDocuments = $groupedByScholar[(int) $scholar->id] ?? [];

                $needsTempInfoSheet = ! isset($groupedDocuments['Information Sheet']) && ! $this->infoSheetService->hasUploadedInfoSheet($scholar);

                // Define the year and scholar naming convention
                $year = $scholar->year_of_award ?? 'Unknown_Year';
                $starting_name = $scholar->last_name.'_'.$scholar->first_name;

                // Define the internal path prefix inside the zip
                $internalFolderPrefix = $year.'/'.$starting_name.'/';

                $exportFiles = [];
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
                            'entry_name' => $internalFolderPrefix.'documents/'
                                .Str::replace(' ', '_', (string) $file['file_type_name']).'/'
                                .Str::replace(' ', '_', (string) $file['file_name']),
                        ];
                    }
                }

                $totalFiles = count($exportFiles) + ($needsTempInfoSheet ? 1 : 0);

                $zip->addFromString($internalFolderPrefix.$starting_name.'.json', $this->profileService->getScholarProfileAsJSON($scholar));
                $zip->addFromString($internalFolderPrefix.$starting_name.'.txt', $this->profileService->getScholarProfileAsTXT($scholar));
                $hasArchivedEntries = true;

                // Add a temporary PDF Info Sheet if the scholar has no uploaded Information Sheet
                if ($needsTempInfoSheet) {
                    $this->infoSheetService->appendTemporaryInfoSheetToZip($scholar, $zip, $internalFolderPrefix);
                }

                foreach ($exportFiles as $exportFile) {
                    $zip->addFile($exportFile['absolute_path'], $exportFile['entry_name']);
                }

                $processedScholars += 1;

                $currentPercent = (int) min(round($scholarStartPercent + ($scholarShare * 0.9)), 99);

                if ($currentPercent > $reportedPercent) {
                    $reportedPercent = $currentPercent;

                    $this->assembler->reportExportProgress(
                        $userId,
                        $exportId,
                        $currentPercent,
                        "Zipping all files for {$year} - {$scholar->last_name} ({$processedScholars} out of {$totalScholars} scholars)..."
                    );
                }
            }
        }

        $zip->close();

        if (! $hasArchivedEntries || ! file_exists($zipPath)) {
            throw new RuntimeException('No downloadable documents were found for the selected scholars.');
        }

        return $zipPath;
    }

    public function downloadSelectedScholarsDocuments(int $userId, string $exportId, array $scholarIds, array $file_types): string
    {
        $scholarIds = array_values(array_unique(array_filter(array_map(
            fn ($id): string => trim((string) $id),
            $scholarIds
        ))));

        $file_types = array_values(array_unique(array_filter(array_map(
            fn ($type): string => trim((string) $type),
            $file_types
        ))));

        if (empty($scholarIds)) {
            throw new RuntimeException('No scholars selected for download.');
        }

        if (empty($file_types)) {
            throw new RuntimeException('No file types selected for download.');
        }

        $infoSheetTypeId = $this->infoSheetService->infoSheetFileTypeId();
        $selectedScholars = Scholar::whereIn('id', $scholarIds)
            ->with([
                'scholarship',
                'scholarshipType',
                'school',
                'course',
                'region',
                'province',
                'municipality',
                'barangay',
                'clearanceStatus',
            ])
            ->withExists(['documents as has_uploaded_info_sheet' => function ($query) use ($infoSheetTypeId) {
                $query->whereHas('currentVersion', fn ($q) => $q->where('file_type_id', $infoSheetTypeId));
            }])
            ->orderBy('last_name', 'asc')
            ->get()
            ->groupBy(function ($scholar) {
                return (string) ($scholar->year_of_award ?? 'Unknown');
            });

        $groupedByScholar = $this->documentQueryService->getGroupedDocumentsForScholars($scholarIds, $file_types);
        $disk = Storage::disk('local');

        $totalScholars = max($selectedScholars->flatten(1)->count(), 1);
        $scholarShare = 100 / $totalScholars;
        $processedScholars = 0;
        $currentPercent = 3;
        $reportedPercent = 3;

        // Prepares the ZIP File name & path
        $safeExportId = preg_replace('/[^A-Za-z0-9_-]/', '', $exportId) ?: Str::uuid()->toString();
        $zip = new ZipArchive;
        $zipFileName = "Scholar_Information_{$safeExportId}.zip";

        // Create a temporary folder for the ZIP File.
        if (! Storage::disk('local')->exists('temp')) {
            Storage::disk('local')->makeDirectory('temp');
        }

        // Creates the temporary path for the zip file
        $zipPath = Storage::disk('local')->path('temp/'.$zipFileName);
        $openResult = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($openResult !== true) {
            throw new RuntimeException('Failed to open ZIP archive. Error code: '.$openResult);
        }

        $includeInfoSheet = in_array('Information Sheet', $file_types, true);
        $hasArchivedEntries = false;

        foreach ($selectedScholars as $scholars) {
            foreach ($scholars as $scholar) {
                $scholarStartPercent = $processedScholars * $scholarShare;
                $groupedDocuments = $groupedByScholar[(int) $scholar->id] ?? [];

                $needsTempInfoSheet = $includeInfoSheet && ! isset($groupedDocuments['Information Sheet']) && ! $this->infoSheetService->hasUploadedInfoSheet($scholar);

                // Define the year and scholar naming convention
                $year = $scholar->year_of_award ?? 'Unknown_Year';
                $starting_name = $scholar->last_name.'_'.$scholar->first_name;

                // Define the internal path prefix inside the zip
                $internalFolderPrefix = $year.'/'.$starting_name.'/';

                $exportFiles = [];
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
                            'entry_name' => $internalFolderPrefix.'documents/'
                                .Str::replace(' ', '_', (string) $file['file_type_name']).'/'
                                .Str::replace(' ', '_', (string) $file['file_name']),
                        ];
                    }
                }

                // Skips scholars without any matching documents under the given file types
                if (empty($exportFiles) && ! $needsTempInfoSheet) {
                    $processedScholars += 1;

                    continue;
                }

                if ($includeInfoSheet) {
                    $zip->addFromString($internalFolderPrefix.$starting_name.'.json', $this->profileService->getScholarProfileAsJSON($scholar));
                    $zip->addFromString($internalFolderPrefix.$starting_name.'.txt', $this->profileService->getScholarProfileAsTXT($scholar));
                }
                $hasArchivedEntries = true;

                // Add a temporary PDF Info Sheet if the scholar has no uploaded Information Sheet
                if ($needsTempInfoSheet) {
                    $this->infoSheetService->appendTemporaryInfoSheetToZip($scholar, $zip, $internalFolderPrefix);
                }

                foreach ($exportFiles as $exportFile) {
                    $zip->addFile($exportFile['absolute_path'], $exportFile['entry_name']);
                }

                $processedScholars += 1;

                $currentPercent = (int) min(round($scholarStartPercent + ($scholarShare * 0.9)), 99);

                if ($currentPercent > $reportedPercent) {
                    $reportedPercent = $currentPercent;

                    $this->assembler->reportExportProgress(
                        $userId,
                        $exportId,
                        $currentPercent,
                        "Zipping all files for {$year} - {$scholar->last_name} ({$processedScholars} out of {$totalScholars} scholars)..."
                    );
                }
            }
        }

        $zip->close();

        if (! $hasArchivedEntries || ! file_exists($zipPath)) {
            throw new RuntimeException('No matching documents were found for the selected scholars and file types.');
        }

        return $zipPath;
    }
}
