<?php

namespace App\Livewire\Scholars;

use App\Actions\Scholar\DeleteScholarsAction;
use App\Jobs\BuildScholarExportZip;
use Illuminate\Support\Facades\Cache;
use App\Models\AuditLog;
use App\Models\Scholar;
use App\Services\Scholar\DocumentQueryService;
use App\Services\Scholar\InfoSheetService;
use App\Services\Scholar\ScholarExportStatus;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Attributes\Renderless;
use App\Models\ClearanceStatus;
use App\Models\Province;
use App\Models\Region;
use App\Models\Scholarship;
use App\Models\ScholarshipType;
use Illuminate\Support\Facades\DB;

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
            $availableRows = app(DocumentQueryService::class)->getAvailableFileTypes($scholarIds);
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
        $exportStatus = app(ScholarExportStatus::class);
        $safeExportId = $exportStatus->sanitizeExportId($exportId);

        if ($safeExportId === '') {
            return ['queued' => false, 'error' => 'Invalid export ID.'];
        }

        if (! $exportStatus->reserve($userId, $safeExportId)) {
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
            $exportStatus->markFailed($userId, $safeExportId, $e->getMessage(), 'Export could not be queued.');

            return ['queued' => false, 'error' => $e->getMessage()];
        }

        return [
            'queued' => true,
            'exportId' => $safeExportId,
            'channel' => "scholar-exports.{$userId}.{$safeExportId}"
        ];
    }

    /**
     * Returns the cache-backed status of a batch ZIP export for the
     * authenticated user, used by the client's polling fallback when Reverb is
     * unavailable. Statuses: queued | processing | ready | failed | missing.
     *
     * @return array<string, mixed>
     */
    #[Renderless]
    public function getExportStatus(string $exportId): array
    {
        return app(ScholarExportStatus::class)->present((int) Auth::id(), $exportId);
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

        $rows = app(DocumentQueryService::class)->getAvailableFileTypes($scholarIds);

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

        // "Select All Documents" includes every file type; otherwise an empty
        // request means nothing was picked (same contract as the legacy helper).
        if (! $selectAll && empty($requestedTypes)) {
            return [];
        }

        $infoSheetTypeId = app(InfoSheetService::class)->infoSheetFileTypeId();
        $scholarsById = Scholar::whereIn('id', $scholarIds)
            ->withExists(['documents as has_uploaded_info_sheet' => function ($query) use ($infoSheetTypeId) {
                $query->whereHas('currentVersion', fn ($q) => $q->where('file_type_id', $infoSheetTypeId));
            }])
            ->get()
            ->keyBy('id');
        $groupedByScholar = app(DocumentQueryService::class)->getGroupedDocumentsForScholars(
            $scholarIds,
            $selectAll ? [] : $requestedTypes
        );
        $scholar_files = [];

        // 2. Query all requested file groups for every selected scholar in one statement
        foreach ($scholarIds as $scholarId) {
            $scholar = $scholarsById->get($scholarId);
            if (!$scholar) {
                continue;
            }

            $fileGroups = $groupedByScholar[(int) $scholar->id] ?? [];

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
            if (($includeInformation || $selectAll) && empty($fileGroups['Information Sheet']) && ! app(InfoSheetService::class)->hasInfoSheet($scholar)) {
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
        $num_files_linked = app(DocumentQueryService::class)->getNumberOfFilesLinkedToScholars($scholarIds);

        if ($num_files_linked == -1){
            session()->flash('error', 'An error occured. (Invalid Scholar ID was passed)');
            return -1;
        } else {
            return $num_files_linked < 0 ? 0 : $num_files_linked;
        }
    }

    /**
     * Force deletes the scholars whose IDs are passed in.
     * Returns the IDs that were requested for deletion together with the new
     * remaining scholar count per affected year so the client can show fresh counts.
     *
     * @param  array<int, int|string>  $scholarIds
     * @return array{deleted: array<int, int>, years: array<string, int>}
     */
    #[Renderless]
    public function deleteScholars(array $scholarIds): array
    {
        $scholarIds = array_values(array_unique(array_filter(
            array_map('intval', $scholarIds),
            fn (int $id): bool => $id > 0
        )));

        if (empty($scholarIds)) {
            return ['deleted' => [], 'years' => []];
        }

        // Remember which award years are affected BEFORE deleting the rows.
        $affectedYears = Scholar::whereIn('id', $scholarIds)
            ->pluck('year_of_award')
            ->map(fn ($year) => (int) $year)
            ->unique()
            ->values()
            ->all();

        try {
            app(DeleteScholarsAction::class)->deleteScholars($scholarIds);
        } catch (\Exception $e) {
            session()->flash('error', 'Canceled the deletion of scholars. Reason: ' . $e->getMessage());
            return ['deleted' => [], 'years' => []];
        }

        // Recount the affected years after the deletion.
        $remainingPerYear = Scholar::selectRaw('year_of_award, COUNT(*) as total')
            ->whereIn('year_of_award', $affectedYears)
            ->groupBy('year_of_award')
            ->pluck('total', 'year_of_award');

        $years = [];
        foreach ($affectedYears as $year) {
            $years[(string) $year] = (int) ($remainingPerYear[$year] ?? 0);
        }

        return ['deleted' => $scholarIds, 'years' => $years];
    }

    /**
     * Returns the options used to populate the five filter selects
     * (scholarship program, program type, clearance status, region, province).
     * Provinces include their region_id so the client can filter them when a region is chosen.
     *
     * @return array{scholarships: array<int, array{id: int, name: string}>, scholarshipTypes: array<int, array{id: int, name: string}>, clearanceStatuses: array<int, array{id: int, name: string}>, regions: array<int, array{id: int, name: string, abbreviation: string}>, provinces: array<int, array{id: int, name: string, region_id: int}>}
     */
    #[Renderless]
    public function getSelectFilterOptions(): array
    {
        $mapOptions = function ($rows, array $extraColumns = []): array {
            return $rows->map(function ($row) use ($extraColumns) {
                $option = [
                    'id' => (int) $row->id,
                    'name' => (string) $row->name,
                ];

                foreach ($extraColumns as $column) {
                    $option[$column] = $column === 'region_id'
                        ? (int) $row->{$column}
                        : (string) $row->{$column};
                }

                return $option;
            })->values()->all();
        };

        return [
            'scholarships' => $mapOptions(
                Scholarship::query()->orderBy('name')->get(['id', 'name'])
            ),
            'scholarshipTypes' => $mapOptions(
                ScholarshipType::query()->orderBy('name')->get(['id', 'name'])
            ),
            'clearanceStatuses' => $mapOptions(
                ClearanceStatus::query()->orderBy('name')->get(['id', 'name'])
            ),
            'regions' => $mapOptions(
                Region::query()->orderBy('id')->get(['id', 'name', 'abbreviation']),
                ['abbreviation']
            ),
            'provinces' => $mapOptions(
                Province::query()->orderBy('name')->get(['id', 'name', 'region_id']),
                ['region_id']
            ),
        ];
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

    /**
     * Normalizes the filters passed to the scholar-related methods.
     * Checks if the elements for each filter exists in the database
     * Trims input elements
     */
    private function normalizeFilters(
        array $filters = []
    ): array {
        $allowed = ['search', 'scholarship', 'scholarship_type', 'clearance', 'region', 'province'];
        $clean = [];

        foreach ($allowed as $key) {
            $clean[$key] = $filters[$key] ?? null;
        }

        $clean['search'] = trim((string) ($clean['search'] ?? ''));

        foreach (['scholarship', 'scholarship_type', 'clearance', 'region', 'province'] as $key) {
            $value = $clean[$key];
            $clean[$key] = ($value === null || $value === '') ? null : (int) $value;
        }

        return $clean;
    }

    /**
     * Function to apply the search parameters to the query based on the filters passed onto said method.
     * @param mixed $query     - The query buiilder to be modified by said function
     * @param array $filters   - The conditionals that determines the outcome of the query.
     */
    private function applySearch($query, array $filters){
        if ($filters['search'] !== ''){
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['search']) . '%';

            $query = $query->where(function ($q) use ($like) {
                foreach ([
                    'scholars.last_name', 'scholars.first_name', 'scholars.middle_name',
                    'scholars.generational_suffix', 'scholars.spas_no',
                    'scholarships.name', 'scholarship_types.name',
                    'schools.name', 'courses.name',
                    'regions.name', 'regions.abbreviation',
                ] as $column) {
                    $q->orWhere($column, 'LIKE', $like);
                }
            });
        }

        if (!empty($filters['scholarship']))
            $query = $query->where('scholarships.id', '=', $filters['scholarship']);
        if (!empty($filters['scholarship_type']))
            $query = $query->where('scholarship_types.id', '=', $filters['scholarship_type']);
        if (!empty($filters['clearance']))
            $query = $query->where('clearance_statuses.id', '=', $filters['clearance']);
        if (!empty($filters['region']))
            $query = $query->where('regions.id', $filters['region']);
        if (!empty($filters['province']))
            $query = $query->where('provinces.id', $filters['province']);

        return $query;
    }

    /**
     * Builds the single base query used to list / count scholars with every filter applied.
     * Returns an Eloquent Builder (NOT a collection) so callers can count, paginate or pluck.
     *
     * @param array $filters Normalized filter values.
     * @return \Illuminate\Database\Eloquent\Builder
     */
    private function scholarQuery(array $filters = []) {
        $query = Scholar::query()
            ->leftJoin('clearance_statuses', 'scholars.clearance_status_id', '=', 'clearance_statuses.id')
            ->leftJoin('scholarships', 'scholars.scholarship_id', '=', 'scholarships.id')
            ->leftJoin('scholarship_types', 'scholars.scholarship_type_id', '=', 'scholarship_types.id')
            ->leftJoin('schools', 'scholars.school_id', '=', 'schools.id')
            ->leftJoin('courses', 'scholars.course_id', '=', 'courses.id')
            ->leftJoin('regions', 'scholars.region_id', '=', 'regions.id')
            ->leftJoin('provinces', 'scholars.province_id', '=', 'provinces.id')
            ->select([
                // Always prefix columns with the table name to avoid "ambiguous column" errors (especially `id` and `name`)
                'scholars.id',
                'scholars.last_name',
                'scholars.first_name',
                'scholars.middle_name',
                'scholars.generational_suffix',
                'scholars.spas_no',
                'scholars.year_of_award',
                'scholars.clearance_status_id',
                'scholars.region_id',
                'scholars.school_id',
                
                // Alias the joined `name` columns so they don't overwrite each other
                'scholarships.name as scholarship_name',
                'scholarship_types.name as scholarship_type_name',
                'clearance_statuses.name as clearance_status_name',
                'regions.name as region_name',
                'schools.name as school_name',
            ]);
        
        // Handles the conditionals and orders the result of said query.
        return $this->applySearch($query, $filters)
            ->orderByDesc('scholars.year_of_award')
            ->orderBy('scholars.last_name')
            ->orderBy('scholars.first_name')
            ->orderBy('scholars.id');
    }

    /**
     * Shapes one scholar row into the small, PII-safe payload the browser renders on a card.
     *
     * @param Scholar $scholar
     * @return array<string, mixed>
     */
    private function toCardPayload(Scholar $scholar): array{
        return [
            'id' => (int) $scholar->id,
            'last_name' => (string) trim((string) $scholar->last_name),
            'first_name' => (string) trim((string) $scholar->first_name),
            'middle_name' => filled($scholar->middle_name)
                ? mb_strtoupper(mb_substr(trim((string) $scholar->middle_name), 0, 1)) . '.'
                : '',
            'generational_suffix'  => (string) ($scholar->generational_suffix ?? ''),
            'spas_no'              => (string) ($scholar->spas_no ?? ''),
            'year_of_award' => (int) $scholar->year_of_award,
            'scholarship_program' => (string) ($scholar->scholarship_name ?? ''),
            'scholarship_program_type' => (string) ($scholar->scholarship_type_name ?? ''),
            'clearance_status' => (string) ($scholar->clearance_status_name ?? 'Not Cleared'),
            'is_cleared' => (int) $scholar->clearance_status_id === ClearanceStatus::getClearedId()
        ];
    }

    /**
     * Generates a string representing the version, type of information requested, and the filter parameters into a single string.
     * Used for generating the cache key for scholar-related queries.
     * @param string $suffix
     * @param array $filters
     * @return string
     */
    private function scholarsCacheKey(string $suffix, array $filters): string {
        ksort($filters);   
        $version = (int) Cache::get('scholars:version', 1);
        $hash = md5(json_encode($filters));

        return "scholars:v{$version}:{$suffix}:{$hash}";
    }

    #[Renderless]
    public function getYearFolders(array $filters = []): array{
        $filters = $this->normalizeFilters($filters);

        return Cache::remember($this->scholarsCacheKey('years', $filters), now()->addSeconds(300), function () use ($filters) {
            $clearedId = ClearanceStatus::getClearedId();

            $query = DB::table('scholars')
            ->leftJoin('clearance_statuses', 'scholars.clearance_status_id', '=', 'clearance_statuses.id')
            ->leftJoin('schools', 'scholars.school_id', '=', 'schools.id')
            ->leftJoin('courses', 'scholars.course_id', '=', 'courses.id')
            ->leftJoin('regions', 'scholars.region_id', '=', 'regions.id')
            ->leftJoin('scholarships', 'scholars.scholarship_id', '=', 'scholarships.id')
            ->leftJoin('scholarship_types', 'scholars.scholarship_type_id', '=', 'scholarship_types.id')
            ->leftJoin('provinces', 'scholars.province_id', '=', 'provinces.id')
                ->selectRaw("scholars.year_of_award as year_of_award")
                ->selectRaw("COUNT(*) as total")
                ->selectRaw("SUM(CASE WHEN clearance_status_id = ? THEN 1 ELSE 0 END) as total_cleared", [$clearedId])
                ->whereNull('scholars.deleted_at');

            // Handles the conditionals based on the filters.
            $years = $this->applySearch($query, $filters)
                ->groupBy('scholars.year_of_award')
                ->orderByDesc('scholars.year_of_award')
                ->get()
                ->map(fn ($row) => [
                    'year'    => (int) $row->year_of_award,
                    'total'   => (int) $row->total,
                    'cleared' => (int) $row->total_cleared,
                ])
                ->values()
                ->all();

            $total = $totalCleared = 0;
            foreach($years as $year){
                $total += $year['total'];
                $totalCleared += $year['cleared'];
            }

            return [
                'years' => $years,
                'total' => $total,
                'totalCleared' => $totalCleared,
                'generatedAt' => now()->toIso8601String(),
            ];
        });
    }
    
    /**
     * A pagination method that gets scholar data for a specific year.
     * @param int $year
     * @param array $filters
     * @param int $page
     * @param int $perPage
     * @return array{data: list<array{id: int, fullName: string, yearOfAward: int, course: string, school: string}>, total: int, currentPage: int, lastPage: int, perPage: int}
     */
    #[Renderless]
    public function getScholarsForYear(
        int $year, 
        array $filters, 
        int $page, 
        int $perPage
    ): array{
        
        // Input sanitation
        $filters = $this->normalizeFilters($filters);
        $year = ($year <= 0) ? 1 : $year;
        $page = max(1, $page);
        if ($perPage <= 0)
            $perPage = 20;
        else if ($perPage > 100)
            $perPage = 100;

        return Cache::remember(
            $this->scholarsCacheKey("year:{$year}:p{$page}:pp{$perPage}", $filters),
            now()->addSeconds(300),
            function () use ($year, $filters, $page, $perPage) {
                $baseQuery = $this->scholarQuery($filters)
                    ->where('scholars.year_of_award', '=', (int) $year);

                $total = (clone $baseQuery)->count();
                $hasMore = ($page * $perPage) < $total;

                $scholars = $baseQuery
                    ->forPage($page, $perPage)
                    ->get()
                    ->map(fn ($scholar) => $this->toCardPayload($scholar))
                    ->all();

                return [
                    'year' => $year,
                    'page' => $page,
                    'perPage' => $perPage,
                    'total' => $total,
                    'hasMore' => $hasMore,
                    'scholars' => $scholars
                ];
            }
        );
    }

    /**
     * A function that returns an array of numbers containing the scholar ids of the scholars that match the filters and year.
     * @param array $filters
     * @param mixed $year
     * @return array
     */
    #[Renderless]
    public function getAllScholarIds(array $filters, ?string $year = null): array{
        $filters = $this->normalizeFilters($filters);
        $query = $this->scholarQuery($filters);
        if ($year !== null && $year !== ''){
            $query = $query->where('scholars.year_of_award', '=', (int) $year);
        }

        return $query
            ->pluck('scholars.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    // Re-rendered to support empty strings
    public function render(){
        return view('livewire.scholars.index')->layout('layouts.app');
    }
}
