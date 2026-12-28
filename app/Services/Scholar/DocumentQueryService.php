<?php

namespace App\Services\Scholar;

use App\Models\Scholar;
use Illuminate\Support\Facades\DB;

class DocumentQueryService
{
    public function getAvailableFileTypes(array $scholarIds): array
    {
        $scholarIds = array_values(array_unique(array_map('strval', $scholarIds)));

        if (empty($scholarIds)) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($scholarIds), '?'));

        $all_scholar_file_types = DB::select("
            WITH
                RankedVersions AS (
                    SELECT
                        document_uuid,
                        file_type_id,
                        version_number as document_version,
                        ROW_NUMBER() OVER (
                            PARTITION BY
                                document_uuid
                            ORDER BY
                                version_number DESC
                        ) as rn
                    FROM
                        document_versions
                )
            SELECT DISTINCT
                ft.name AS 'File Type Name'
            FROM
                documents AS d
                INNER JOIN RankedVersions AS rv ON d.uuid = rv.document_uuid
                AND rv.rn = 1
                INNER JOIN file_types AS ft ON rv.file_type_id = ft.id
            WHERE
                d.documentable_type = ?
                AND d.documentable_id IN ({$placeholders})
                AND d.deleted_at IS NULL
            ORDER BY
                ft.name ASC;
        ", [Scholar::class, ...$scholarIds]);

        return $all_scholar_file_types;
    }

    public function getNumberOfFilesLinkedToScholar(int $scholarId): int
    {
        if (Scholar::find($scholarId) == null) {
            return -1;
        }

        $num_count = DB::select("
            SELECT
                COUNT(*) AS 'count'
            FROM documents as d
            WHERE
                d.documentable_type = :documentable_type AND
                d.documentable_id = :scholarId;
        ", [
            'documentable_type' => 'App\Models\Scholar',
            'scholarId' => $scholarId,
        ])[0]->count;

        return ($num_count < 0) ? 0 : $num_count;
    }

    /**
     * Function to return the total number of files linked to the different set of scholars passed in the scholarIds array.
     * It will return -1 if any scholar ID in the array does not exist.
     *
     * @return int|mixed
     */
    public function getNumberOfFilesLinkedToScholars(array $scholarIds): int
    {
        $total_count = 0;

        for ($i = 0; $i < count($scholarIds); $i++) {
            if (Scholar::find($scholarIds[$i]) == null) {
                return -1;
            }

            $total_count += DB::select("
                SELECT
                    COUNT(*) AS 'count'
                FROM documents as d
                WHERE
                    d.documentable_type = :documentable_type AND
                    d.documentable_id = :scholarId;
            ", [
                'documentable_type' => 'App\Models\Scholar',
                'scholarId' => $scholarIds[$i],
            ])[0]->count;
        }

        return ($total_count < 0) ? 0 : $total_count;
    }

    /**
     * Fetch the latest grouped documents for a batch of scholars in one query.
     *
     * Unlike the legacy per-scholar helpers, the windowed CTE itself is narrowed
     * to the requested scholar ids so MySQL never ranks every row in
     * document_versions on each call.
     *
     * @param  array<int, int|string>  $scholarIds
     * @param  array<int, string>  $fileTypes  Empty means every file type.
     * @return array<int, array<string, array<int, array<string, mixed>>>>
     *                                                                     Keyed by scholar id, then file type name.
     */
    public function getGroupedDocumentsForScholars(array $scholarIds, array $fileTypes = []): array
    {
        $scholarIds = array_values(array_unique(array_filter(
            array_map(static fn ($id): string => trim((string) $id), $scholarIds),
            static fn (string $id): bool => $id !== ''
        )));

        if (empty($scholarIds)) {
            return [];
        }

        $fileTypes = self::normalizeStringList($fileTypes);
        $grouped = [];

        // Chunk the ID list so huge selections never exceed MySQL's prepared
        // statement placeholder limit; ordinary exports stay one query.
        foreach (array_chunk($scholarIds, 5000) as $scholarIdChunk) {
            $scholarPlaceholders = implode(', ', array_fill(0, count($scholarIdChunk), '?'));
            $params = [Scholar::class, ...$scholarIdChunk, Scholar::class, ...$scholarIdChunk];
            $fileTypeFilter = '';

            if (! empty($fileTypes)) {
                $fileTypePlaceholders = implode(', ', array_fill(0, count($fileTypes), '?'));
                $fileTypeFilter = " AND ft.name IN ({$fileTypePlaceholders})";
                $params = [...$params, ...$fileTypes];
            }

            $documents = DB::select("
                WITH RankedVersions AS (
                    SELECT
                        dv.document_uuid,
                        dv.file_type_id,
                        dv.original_filename as file_name,
                        dv.file_path,
                        dv.created_at as uploaded_at,
                        dv.version_number,
                        dv.mime_type,
                        ROW_NUMBER() OVER(PARTITION BY dv.document_uuid ORDER BY dv.version_number DESC) as rn
                    FROM document_versions AS dv
                    INNER JOIN documents AS d_filter ON d_filter.uuid = dv.document_uuid
                    WHERE d_filter.documentable_type = ?
                        AND d_filter.documentable_id IN ({$scholarPlaceholders})
                        AND d_filter.deleted_at IS NULL
                )
                SELECT
                    d.documentable_id AS scholar_id,
                    rv.file_name,
                    ft.name as file_type_name,
                    d.status,
                    d.created_at,
                    rv.uploaded_at as updated_at,
                    rv.version_number,
                    rv.file_path,
                    rv.mime_type,
                    d.uuid as document_uuid
                FROM documents AS d
                INNER JOIN RankedVersions AS rv ON d.uuid = rv.document_uuid AND rv.rn = 1
                INNER JOIN file_types AS ft ON rv.file_type_id = ft.id
                WHERE d.documentable_type = ?
                    AND d.documentable_id IN ({$scholarPlaceholders})
                    AND d.deleted_at IS NULL
                    {$fileTypeFilter}
                ORDER BY ft.name ASC, rv.file_name ASC;
            ", $params);

            foreach ($documents as $document) {
                $row = (array) $document;
                $scholarId = (int) ($row['scholar_id'] ?? 0);
                $fileTypeName = (string) ($row['file_type_name'] ?? '');
                unset($row['scholar_id']);

                if ($scholarId <= 0 || $fileTypeName === '') {
                    continue;
                }

                $grouped[$scholarId][$fileTypeName][] = $row;
            }
        }

        return $grouped;
    }

    public function getScholarGroupedDocumentsForDownloading(Scholar $scholar): array
    {
        $grouped = $this->getGroupedDocumentsForScholars([$scholar->id]);

        return $grouped[(int) $scholar->id] ?? [];
    }

    /**
     * Trim, drop empties and de-duplicate a list of user-supplied strings.
     *
     * @param  array<int|string, mixed>  $values
     * @return array<int, string>
     */
    private static function normalizeStringList(array $values): array
    {
        $normalized = array_map(static fn ($value): string => trim((string) $value), $values);

        return array_values(array_unique(array_filter(
            $normalized,
            static fn (string $value): bool => $value !== ''
        )));
    }
}
