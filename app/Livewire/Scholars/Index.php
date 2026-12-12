<?php

namespace App\Livewire\Scholars;

use Illuminate\Support\Facades\Cache;
use App\Models\AuditLog;
use App\Models\ClearanceStatus;
use App\Models\Scholar;
use App\Models\Scholarship;
use App\Models\ScholarshipType;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Attributes\Renderless;

class Index extends Component
{

    public bool $hasEventListener = false;
    public string $search = '';

    public array $expandedYears = [];

    public function mount(): void
    {
        // $firstYear = Scholar::query()->distinct()->pluck('year_of_award')->sortDesc()->first();
        // if ($firstYear) {
        //     $this->expandedYears[] = (string) $firstYear;
        // }
    }

    #[Renderless]
    public function downloadScholars(
        string $exportId,
        array $scholarIds,
        array $fileTypes = [],
        bool $includeInformation = false,
        bool $selectAll = false
    ) {
        $scholarIds = array_values(array_unique(array_filter(
            array_map('intval', $scholarIds),
            fn (int $id): bool => $id > 0
        )));

        if (empty($scholarIds)) {
            return ['error' => 'No scholars selected for download.'];
        }

        try {
            if ($selectAll === true) {
                $zipPath = Scholar::downloadAllScholarsDocuments($exportId, $scholarIds, Auth::id());
            } else {
                // Prepare unique available file types for the selected scholars via getAvailableFileTypes()
                $availableRows = Scholar::getAvailableFileTypes($scholarIds);
                $availableFileTypes = array_values(array_unique(array_filter(array_map(
                    fn ($row): string => trim((string) ($row->{'File Type Name'} ?? '')),
                    $availableRows
                ))));

                $requestedFileTypes = array_values(array_unique(array_filter(array_map(
                    fn ($type): string => trim((string) $type),
                    $fileTypes
                ))));

                $resolvedFileTypes = array_values(array_intersect($requestedFileTypes, $availableFileTypes));

                if ($includeInformation && !in_array('Information Sheet', $resolvedFileTypes, true)) {
                    $resolvedFileTypes[] = 'Information Sheet';
                }

                // Refactor to receive a boolean value
                $zipPath = Scholar::downloadSelectedScholarsDocuments($exportId, $scholarIds, $resolvedFileTypes);
            }

            if ($zipPath && file_exists($zipPath)) {
                $safeExportId = preg_replace('/[^A-Za-z0-9_-]/', '', $exportId);
                $signedUrl = URL::temporarySignedRoute(
                    'scholars.exports.multiple.download',
                    now()->addMinutes(10),
                    [
                        'exportId' => $safeExportId,
                        'user' => Auth::id(),
                    ]
                );

                return ['download_url' => $signedUrl];
            }

            /**
             * Example of a signed route: /scholars/exports/{exportId}/download?expires={expires}&user={userId}&signature={signature}
             * 
             * http://localhost:8000/scholars/exports/c0ed0de2-b3f3-4854-a149-a4ee730b5010/download?expires=1796914753&user=2&signature=5b0da91b448fb935d9ef5c0a77eff5b185a532ef6f4b24ee6f5f154155862e44
             */

            return ['error' => 'Failed to locate the generated ZIP archive.'];
        } catch (\Throwable $e) {
            return ['error' => $e->getMessage()];
        }
    }

    public function moveScholars(array $scholarIds): void {

    }

    #[Renderless]
    public function getAvailableFileTypes(array $scholarIds): array
    {
        $scholarIds = array_values(array_unique(array_map('intval', $scholarIds)));

        if (empty($scholarIds)) {
            return [];
        }

        $rows = Scholar::getAvailableFileTypes($scholarIds);

        return array_values(array_filter(
            array_map(
                fn ($row): string => trim((string) ($row->{'File Type Name'} ?? '')),
                $rows
            ),
            fn (string $name): bool => $name !== '' && $name !== 'Information Sheet'
        ));
    }

    /**
     * Query requested document groups and generate stream URLs for selected scholars
     * sorted in descending scholar ID order.
     *
     * @param  array<int, int|string>  $scholarIds
     * @param  array<int, string>  $fileTypes
     * @return array<int, array<string, mixed>>
     */
    #[Renderless]
    public function getBatchScholarFiles(
        array $scholarIds,
        array $fileTypes = [],
        bool $includeInformation = false,
        bool $selectAll = false
    ): array {
        $scholarIds = array_values(array_unique(array_filter(array_map('intval', $scholarIds), fn (int $id): bool => $id > 0)));
        if (empty($scholarIds)) {
            return [];
        }

        // 1. Sort selected scholars in descending order
        rsort($scholarIds, SORT_NUMERIC);

        $requestedTypes = array_values(array_unique(array_filter(array_map(
            fn ($type): string => trim((string) $type),
            $fileTypes
        ))));

        if (($includeInformation || $selectAll) && !in_array('Information Sheet', $requestedTypes, true)) {
            $requestedTypes[] = 'Information Sheet';
        }

        $scholarsById = Scholar::whereIn('id', $scholarIds)->get()->keyBy('id');
        $scholar_files = [];

        // 2. Query all requested file groups per scholar first
        foreach ($scholarIds as $scholarId) {
            $scholar = $scholarsById->get($scholarId);
            if (!$scholar) {
                continue;
            }

            if ($selectAll && empty($requestedTypes)) {
                $fileGroups = $scholar->getScholarGroupedDocumentsForDownloading();
            } else {
                $fileGroups = $scholar->getScholarSelectedGroupedDocumentsForDownloading($requestedTypes);
            }

            foreach ($fileGroups as $groupName => &$files) {
                foreach ($files as &$file) {
                    if (empty($file['document_uuid'])) {
                        continue;
                    }

                    $uploadedAt = strtotime($file['updated_at'] ?? $file['created_at'] ?? 'now');
                    $file['secure_stream_url'] = route('documents.view', ['document' => $file['document_uuid']]) . '?v=' . $uploadedAt;
                }
                unset($file);
            }
            unset($files);

            // Include generated temporary Information Sheet stream when scholar has no uploaded Information Sheet
            if (($includeInformation || $selectAll) && empty($fileGroups['Information Sheet']) && !$scholar->hasInfoSheet()) {
                $fileGroups = [
                    'Information Sheet' => [
                        [
                            'file_name' => 'Temporary Information Sheet.pdf',
                            'file_type_name' => 'Information Sheet',
                            'mime_type' => 'application/pdf',
                            'document_uuid' => null,
                            'secure_stream_url' => route('scholars.info-sheet.view', ['scholar' => $scholar->id]),
                        ],
                    ],
                ] + $fileGroups;
            }

            if (!empty($fileGroups)) {
                $scholar_files[] = [
                    'scholar_id' => $scholar->id,
                    'scholar_name' => $scholar->getFullName(),
                    'file_groups' => $fileGroups,
                ];
            }
        }

        return $scholar_files;
    }

    #[Renderless]
    public function writeAudit(
        string $action,
        array $scholarIds = [],
        array $fileTypes = [],
        bool $includeInformation = false,
        bool $selectAll = false
    ): void {
        $scholarIds = array_values(array_unique(array_filter(
            array_map('intval', $scholarIds),
            fn (int $id): bool => $id > 0
        )));

        if (empty($scholarIds)) {
            return;
        }

        if ($selectAll) {
            $fileTypesIncluded = $this->getAvailableFileTypes($scholarIds);
            array_unshift($fileTypesIncluded, 'Information Sheet');
        } else {
            $fileTypesIncluded = array_values(array_unique(array_filter(array_map(
                fn ($type): string => trim((string) $type),
                $fileTypes
            ))));

            if ($includeInformation && !in_array('Information Sheet', $fileTypesIncluded, true)) {
                $fileTypesIncluded[] = 'Information Sheet';
            }
        }

        $fileTypesIncluded = array_values(array_unique($fileTypesIncluded));
        $normalizedAction = Str::lower($action);
        $deliveryMode = $normalizedAction === 'downloaded' ? 'zip' : 'inline';

        AuditLog::recordBatchDocumentAccess(
            $normalizedAction,
            $scholarIds,
            $fileTypesIncluded,
            $deliveryMode
        );
    }

    #[Renderless]
    public function getNumberOfFilesLinkedToScholars(array $scholarIds){
        $num_files_linked = Scholar::getNumberOfFilesLinkedToScholars($scholarIds);

        if ($num_files_linked == -1){
            session()->flash('error', 'An error occured. (Invalid Scholar ID was passed)');
            return -1;
        } else {
            return $num_files_linked < 0 ? 0 : $num_files_linked;
        }
    }

    public function deleteScholars(array $scholarIds): void{
        Scholar::deleteScholars($scholarIds);
    }

    // Runs the openDrawer() method of the scholar-drawer blade file
    public function openScholar(int $scholarId): void
    {
        $scholarId = (int) $scholarId;
        $this->dispatch('open-scholar-drawer', scholarId: $scholarId);
    }

    // Re-rendered to support empty strings
    public function render()
    {
        $trimmed = trim(strtolower($this->search));

        /**
         * Columns being used in each query:
         * 
         * Last name
         * First name
         * Middle name
         * Generational suffix (Jr, Sr, II, III, etc.)
         * SPAS Number (SPAS-2023-00855-02236)
         * Scholarship Program (RA 10612, RA 7687, etc.)
         * Scholarship Type (DOST-SEI Undergraduate Scholarship)
         * Clearance Status
         * Year of Award
         */

        // Base SQL query
        $sql = '
            SELECT 
                s.id,
                s.last_name,
                s.first_name,
                s.middle_name,
                s.generational_suffix,
                s.spas_no,
                s.year_of_award,
                clearance_statuses.name as clearance_status,
                scholarships.name as scholarship_program,
                scholarship_types.name as scholarship_program_type
            FROM scholars as s
            INNER JOIN schools ON s.school_id = schools.id
            INNER JOIN scholarship_types ON s.scholarship_type_id = scholarship_types.id
            INNER JOIN scholarships ON s.scholarship_id = scholarships.id
            INNER JOIN courses ON s.course_id = courses.id
            INNER JOIN regions ON s.region_id = regions.id
            INNER JOIN clearance_statuses ON s.clearance_status_id = clearance_statuses.id
        ';

        $bindings = [];

        // Only append the search WHERE clause if actual text was entered
        if ($trimmed !== '') {
            $sql .= '
                WHERE (
                    s.last_name LIKE ? 
                    OR s.first_name LIKE ? 
                    OR s.middle_name LIKE ? 
                    OR s.generational_suffix LIKE ? 
                    OR s.spas_no LIKE ? 
                    OR scholarship_types.name LIKE ? 
                    OR scholarships.name LIKE ? 
                    OR s.contact_number LIKE ? 
                    OR s.email_address LIKE ? 
                    OR schools.name LIKE ? 
                    OR courses.name LIKE ?
                    OR regions.name LIKE ?
                    OR regions.abbreviation LIKE ?
                )
            ';
            $bindings = array_fill(0, 13, '%'.$trimmed.'%');
        }

        $sql .= ' ORDER BY year_of_award DESC, last_name ASC';

        if ($trimmed == ""){
            $cachedArray = Cache::remember("all_scholars", now()->addMinutes(2), function () use ($sql, $bindings) {
                return Scholar::fromQuery($sql, $bindings)->toArray(); 
            });
            $scholars = Scholar::hydrate($cachedArray);
        } else {
            $scholars = Cache::remember("search_scholars::" . $trimmed, now()->addMinutes(2), function () use ($sql, $bindings) {
                return Scholar::fromQuery($sql, $bindings); 
            });
        }
        
        // Group scholars by year_of_award
        $groupedScholars = $scholars->groupBy(function ($scholar) {
            return (string) ($scholar->year_of_award ?? 'Unknown');
        });

        if ($groupedScholars->isEmpty()) {
            $groupedScholars = collect(['2023' => collect([])]);
        }

        // $this->groupedScholars = json_decode(json_encode($groupedScholars), true);
        // dd($this->groupedScholars);

        return view('livewire.scholars.index', [
            'groupedScholars' => $groupedScholars,
            'allYears' => $groupedScholars->keys()->toArray(),
        ])->layout('layouts.app');
    }

    private function getMockScholars()
    {
        $mockNames = [
            ['first' => 'Wakin Cean', 'last' => 'Maclang', 'mid' => 'C'],
            ['first' => 'John Doe', 'last' => 'Smith', 'mid' => 'A'],
            ['first' => 'Jane', 'last' => 'Doe', 'mid' => 'B'],
            ['first' => 'Alice', 'last' => 'Johnson', 'mid' => 'D'],
            ['first' => 'Bob', 'last' => 'Williams', 'mid' => 'E'],
            ['first' => 'Charlie', 'last' => 'Brown', 'mid' => 'F'],
            ['first' => 'David', 'last' => 'Davis', 'mid' => 'G'],
            ['first' => 'Eve', 'last' => 'Miller', 'mid' => 'H'],
            ['first' => 'Frank', 'last' => 'Wilson', 'mid' => 'I'],
        ];

        $mockScholars = collect();
        foreach ($mockNames as $index => $name) {
            $scholar = new Scholar([
                'first_name' => $name['first'],
                'last_name' => $name['last'],
                'middle_name' => $name['mid'],
                'spas_no' => '2023-00855-'.(2235 + $index),
                'year_of_award' => '2023',
            ]);
            $scholar->id = $index + 1;

            $programName = $index % 2 === 0 ? 'RA 10612' : 'RA 7687';
            $statusName = $index % 3 === 0 ? 'Cleared' : 'Not Cleared';

            $scholarship = new Scholarship(['name' => $programName]);
            $scholarshipType = new ScholarshipType(['name' => 'DOST - SEI Undergraduate Scholarship']);
            $clearanceStatus = new ClearanceStatus(['name' => $statusName]);

            $scholar->setRelation('scholarship', $scholarship);
            $scholar->setRelation('scholarshipType', $scholarshipType);
            $scholar->setRelation('clearanceStatus', $clearanceStatus);

            $mockScholars->push($scholar);
        }

        return $mockScholars;
    }
}
