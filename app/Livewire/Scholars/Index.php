<?php

namespace App\Livewire\Scholars;

use App\Jobs\BuildScholarExportZip;
use Illuminate\Support\Facades\Cache;
use App\Models\AuditLog;
use App\Models\Scholar;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Attributes\Renderless;
use App\Models\ClearanceStatus;
use App\Models\Region;
use App\Models\Province;
use App\Models\Scholarship;
use App\Models\ScholarshipType;

class Index extends Component
{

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
            return ['queued' => false, 'error' => 'No scholars selected for download.'];
        }

        $resolvedFileTypes = [];

        if ($selectAll === false){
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

            if (empty($resolvedFileTypes)){
                return ['queued' => false, 'error' => "No file types selected for download"];
            }
        }
        
        $userId = (int) Auth::id();
        $safeExportId = preg_replace('/[^A-Za-z0-9_-]/', '', $exportId);
        
        if (! Cache::add("scholar-export:{$userId}:{$safeExportId}", true, now()->addHours(1))){
            return ['queued' => false, 'error' => "This export has already been queued"];
        }
        
        try {
            BuildScholarExportZip::dispatch(
                $safeExportId,
                $userId,
                $scholarIds,
                $resolvedFileTypes,
                (bool) $selectAll
            );
        } catch (\Throwable $e) {
            return ['error' => $e->getMessage()];
        }

        return [
            'queued' => true,
            'exportId' => $safeExportId,
            'channel' => "scholar-exports.{$userId}.{$safeExportId}"
        ];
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

    #[Renderless]
    public function deleteScholars(array $scholarIds): void{
        Scholar::deleteScholars($scholarIds);
    }

    /**
     * Runs the openDrawer() method of the scholar-drawer blade file
     */
    #[Renderless]
    public function openScholar(int $scholarId): void
    {
        $scholarId = (int) $scholarId;
        $this->dispatch('open-scholar-drawer', scholarId: $scholarId);
    }

    
    private function clearanceStatusIds(): array {
        return ClearanceStatus::getClearanceStatuses();
    }

    /**
     * 
     */
    private function normalizeFilters(array $filter) {
        // Checks if the elements for each filter exists in the database
        // Trims input elements

        $keyString = ['search', 'scholarship', 'scholarship_type', 'clearance_status', 'region', 'province'];

        foreach ($keyString as $key){
            if (!array_key_exists($key, $filter)) 
                throw new \Exception("Filter array doesn't follow the prescribed index and format.");
        }

        foreach($keyString as $key) {
            if ($key === 'search')
                $filter[$key] = str($filter[$key])->trim()->lower();
            else {
                $filter[$key] = (is_numeric($filter[$key]) && $filter[$key] >= 1) ? (int) $filter[$key] : null;
            }
        }
    }

    private function scholarQuery(array $filter) {
        $query = Scholar::query();
        $query = $query->with([
            'clearanceStatus:id,name',
            'school:id,name',
            'course:id,name',
            'region:id,name',
            'scholarship:id, name',
            'scholarshipType:id, name'
        ]);

        $query = $query->select([
            'id',
            'last_name',
            'first_name',
            'middle_name',
            'generational_suffix',
            'spas_no',
            'year_of_award',
            'scholarships_name',
            'scholarship_types_name',
            'clearance_statuses_name',
            'clearance_statuses_id',
            'regions_id',
            'regions_name',
            'schools_id',
            'schools_name'
        ]);
        
        $keyString = ['search', 'scholarship', 'scholarship_type', 'clearance_status', 'region', 'province'];
        
        // Handles the conditionals based on the filters.
        if (!empty($filter[$keyString[0]])){
            $search = '%' . $filter[$keyString[0]] . '%';

            $query = $query->where('last_name', 'LIKE', '%'.$search.'%')
                ->orWhere('first_name', 'LIKE', '%'.$search.'%')
                ->orWhere('middle_name', 'LIKE', '%'.$search.'%')
                ->orWhere('generational_suffix', 'LIKE', '%'.$search.'%')
                ->orWhere('spas_no', 'LIKE', '%'.$search.'%')

                ->orWhereHas('scholarshipType', fn($rel) => $rel->where('name', 'LIKE', $search))
                ->orWhereHas('scholarship', fn($rel) => $rel->where('name', 'LIKE', $search))
                ->orWhereHas('school', fn($rel) => $rel->where('name', 'LIKE', $search))
                ->orWhereHas('course', fn($rel) => $rel->where('name', 'LIKE', $search))
                ->orWhereHas('region', fn($rel) => $rel->where('name', 'LIKE', $search))
                ->orWhereHas('region', fn($rel) => $rel->where('abbreviation', 'LIKE', $search));
        }

        if (!empty($filter[$keyString[1]]))
            $query = $query->where('scholarships.id', $filter[$keyString[1]]);
        if (!empty($filter[$keyString[2]]))
            $query = $query->where('scholarship_types.id', $filter[$keyString[2]]);
        if (!empty($filter[$keyString[3]]))
            $query = $query->where('clearance_statuses.id', $filter[$keyString[3]]);
        if (!empty($filter[$keyString[4]]))
            $query = $query->where('regions.id', $filter[$keyString[4]]);
        if (!empty($filter[$keyString[5]]))
            $query = $query->where('province.id', $filter[$keyString[5]]);

        return $query;
    }

    private function toCardPayload(Scholar $scholar): array{
        if (empty($scholar)){
            throw new \Exception('Invalid Scholar ID was passed.');
        }

        return [
            'id' => $scholar->id,
            'last_name' => str($scholar->last_name)->trim()->title(),
            'first_name' => str($scholar->first_name)->trim()->title(),
            'middle_name' => !empty($scholar->middle_name) ? substr(str($scholar->middle_name)->trim()->title(), 0, 1) . '.' : '',
            'generational_suffix' => !empty($scholar->generational_suffix) ? str($scholar->generational_suffix)->trim()->upper() : '',

            'spas_no' => !empty($scholar->spas_no) ? str($scholar->spas_no)->trim() : '-',
            'year_of_award' => !empty($scholar->year_of_award) ? (int) str($scholar->year_of_award)->trim() : '-',
            'scholarship_program' => !empty($scholar->scholarship) ? str($scholar->scholarship->name)->trim()->title() : '-',
            'scholarship_program_type' => !empty($scholar->scholarship_type) ? str($scholar->scholarship_type->name)->trim()->title() : '-',
            'clearance_status' => str($scholar->clearance_status->name)->trim()->title(),
            'clearance_status_id' => $scholar->clearance_status->id,
        ];
    }

    private function scholarsCacheKey(string $suffix, string $filters): string {
        
        return '';
    }


    // Re-rendered to support empty strings
    public function render()
    {
        $trimmed = trim(strtolower($this->search ?? ''));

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
         * 
         * For Filtering:
         * 
         * Scholarship
         * Scholarship Type
         * Province
         * Region
         * Clearance Status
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
                scholarships.name as scholarship_program,
                scholarship_types.name as scholarship_program_type,
                clearance_statuses.name as clearance_status,
                clearance_statuses.id as clearance_status_id,
                regions.id as region_id,
                regions.name as region_name,
                schools.id as school_id,
                schools.name as school_name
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

        $sql .= ' ORDER BY 
                    year_of_award DESC, 
                    last_name ASC,
                    first_name ASC,
                    s.id';

        if ($trimmed == ""){
            $cachedArray = Cache::remember("all_scholars", now()->addMinutes(2), function () use ($sql, $bindings) {
                return Scholar::fromQuery($sql, $bindings)->toArray(); 
            });
            $scholars = Scholar::hydrate($cachedArray);
        } else {
            $cachedArray = Cache::remember("search_scholars::" . $trimmed, now()->addMinutes(2), function () use ($sql, $bindings) {
                return Scholar::fromQuery($sql, $bindings)->toArray(); 
            });

            $scholars = Scholar::hydrate($cachedArray);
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
}
