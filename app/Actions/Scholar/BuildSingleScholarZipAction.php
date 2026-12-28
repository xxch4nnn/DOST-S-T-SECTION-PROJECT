<?php

namespace App\Actions\Scholar;

use App\Models\Scholar;
use App\Services\Scholar\DocumentQueryService;
use App\Services\Scholar\ScholarZipAssembler;
use RuntimeException;

class BuildSingleScholarZipAction
{
    public function __construct(
        private readonly DocumentQueryService $documentQueryService,
        private readonly ScholarZipAssembler $assembler,
    ) {}

    /**
     * Build a ZIP archive holding every document of this scholar, plus their
     * profile (JSON + TXT) and Information Sheet.
     *
     * The caller owns the export: it passes both the export id and the acting
     * user id, so this also runs from a queue worker where Auth::id() is null.
     */
    public function downloadAllScholarDocuments(Scholar $scholar, string $exportId, int $userId): string
    {
        return $this->assembler->buildScholarZip(
            $scholar,
            $userId,
            $exportId,
            $this->documentQueryService->getScholarGroupedDocumentsForDownloading($scholar),
            includeInformation: true
        );
    }

    /**
     * Build a ZIP archive containing only the selected file types / document UUIDs
     * (and optionally the scholar's profile + Info Sheet).
     *
     * @param  array<int, string>  $fileTypes  File type names, e.g. ['Notice of Award']
     * @param  array<int, string>  $documentUuids  Empty means "every document of the selected file types"
     */
    public function downloadSelectedScholarDocuments(
        Scholar $scholar,
        string $exportId,
        int $userId,
        array $fileTypes,
        array $documentUuids,
        bool $includeInformation = false
    ): string {
        $groupedDocuments = $this->documentQueryService->getScholarGroupedDocumentsForDownloading($scholar);

        if (empty($groupedDocuments) && ! $includeInformation) {
            throw new RuntimeException('No documents found for this scholar.');
        }

        $selectedGroups = $this->assembler->filterGroupedDocumentsForExport(
            $groupedDocuments,
            $fileTypes,
            $documentUuids,
            $includeInformation
        );

        if (empty($selectedGroups) && ! $includeInformation) {
            throw new RuntimeException('No matching documents were found for the selected files.');
        }

        return $this->assembler->buildScholarZip($scholar, $userId, $exportId, $selectedGroups, $includeInformation);
    }
}
