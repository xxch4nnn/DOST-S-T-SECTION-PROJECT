<?php

namespace App\Models;

use App\Observers\ScholarObserver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Events\ScholarExportProgressUpdated;
use Illuminate\Support\Facades\Auth;

#[Fillable(['first_name', 'middle_name', 'last_name', 'generational_suffix', 'year_of_award', 'scholarship_id', 'scholarship_type_id', 'spas_no', 'sex', 'birthdate', 'contact_number', 'email_address', 'school_id', 'course_id', 'home_address', 'barangay_id', 'municipality_id', 'province_id', 'region_id', 'clearance_status_id', 'clearance_date', 'for_disposal', 'fts_search_data'])]
#[ObservedBy(ScholarObserver::class)]
class Scholar extends Model
{
    protected $casts = [
        'birthdate' => 'date:Y-m-d',
        'clearance_date' => 'date:Y-m-d',
        'for_disposal' => 'boolean',
    ];

    public $timestamps = false;

    public function scholarship()
    {
        return $this->belongsTo(Scholarship::class, 'scholarship_id');
    }

    public function scholarshipProgram()
    {
        return $this->belongsTo(Scholarship::class, 'scholarship_id');
    }

    public function scholarshipType()
    {
        return $this->belongsTo(ScholarshipType::class, 'scholarship_type_id');
    }

    public function scholarshipProgramType()
    {
        return $this->belongsTo(ScholarshipType::class, 'scholarship_type_id');
    }

    public function school()
    {
        return $this->belongsTo(School::class, 'school_id');
    }

    public function course()
    {
        return $this->belongsTo(Course::class, 'course_id');
    }

    public function region()
    {
        return $this->belongsTo(Region::class, 'region_id');
    }

    public function clearanceStatus()
    {
        return $this->belongsTo(ClearanceStatus::class, 'clearance_status_id');
    }

    public function documents()
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function province()
    {
        return $this->belongsTo(Province::class, 'province_id');
    }

    public function municipality()
    {
        return $this->belongsTo(Municipality::class, 'municipality_id');
    }

    public function barangay()
    {
        return $this->belongsTo(Barangay::class, 'barangay_id');
    }

    public function getScholarData(): Scholar
    {
        $scholar = Scholar::with('documents', 'documents.versions', 'documents.versions.fileType')->findOrFail($this->id);

        return $scholar;
    }

    public function getSchoolAndCampus(): string
    {
        $campus = $this->school->campus ? " (" . $this->school->campus : "";
        if (!empty($campus) && !Str::contains($campus, ' Campus')) {
            $campus .= " Campus)";
        }

        $school = $this->school ? $this->school->name . " " . $campus : 'N/A';
        return $school;
    }

    public function getFullName(): string
    {
        return trim("{$this->last_name}, {$this->first_name} {$this->middle_name} {$this->suffix}");
    }

    public function hasInfoSheet(): bool
    {
        return $this->hasUploadedInfoSheet();
    }

    /**
     * Check whether this scholar already has an active Information Sheet document.
     */
    private function hasUploadedInfoSheet(): bool
    {
        return $this->documents()
            ->whereHas('currentVersion', function ($query) {
                $query->where('file_type_id', 3)
                    ->orWhereHas('fileType', fn ($q) => $q->where('name', 'Information Sheet'));
            })
            ->exists();
    }

    /**
     * Generate and add a temporary Information Sheet PDF to the ZIP when none is uploaded.
     */
    private function appendTemporaryInfoSheetToZip(ZipArchive $zip, string $prefix = ''): void
    {
        if ($this->hasUploadedInfoSheet()) {
            return;
        }

        $pdfBytes = $this->generateInfoSheetStream();
        $zip->addFromString(
            $prefix . 'documents/Information_Sheet/' . $this->defaultInfoSheetFilename(),
            $pdfBytes
        );
    }

    public function printInfoSheet(){
        return null; // Placeholder for now
    }

    /**
     * Render the temporary scholar Information Sheet Blade view into raw PDF bytes.
     *
     * @throws \RuntimeException When barryvdh/laravel-dompdf is not installed.
     */
    public function generateInfoSheetStream(string $paper = 'a4', string $orientation = 'portrait'): string
    {
        if (! class_exists(Pdf::class)) {
            throw new \RuntimeException(
                'DomPDF is not installed. Run "composer require barryvdh/laravel-dompdf" to generate PDF info sheets.'
            );
        }

        $this->loadMissing([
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

        return Pdf::loadView('pdfs.temporary-info-sheet', [
            'scholar' => $this,
        ])
            ->setPaper($paper, $orientation)
            ->output();
    }

    /**
     * Stream the temporary scholar Information Sheet PDF inline (e.g. for viewer or iframe printing).
     */
    public function streamInfoSheet(
        ?string $filename = null,
        string $paper = 'a4',
        string $orientation = 'portrait',
    ): StreamedResponse {
        $pdfStream = $this->generateInfoSheetStream($paper, $orientation);
        $resolvedName = $filename ?? $this->defaultInfoSheetFilename();

        return response()->stream(
            function () use ($pdfStream): void {
                echo $pdfStream;
            },
            200,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $resolvedName . '"',
            ]
        );
    }

    /**
     * Return the temporary scholar Information Sheet PDF as a downloadable file response.
     */
    public function downloadInfoSheet(
        ?string $filename = null,
        string $paper = 'a4',
        string $orientation = 'portrait',
    ): StreamedResponse {
        $pdfStream = $this->generateInfoSheetStream($paper, $orientation);
        $resolvedName = $filename ?? $this->defaultInfoSheetFilename();

        return response()->streamDownload(
            function () use ($pdfStream): void {
                echo $pdfStream;
            },
            $resolvedName,
            [
                'Content-Type' => 'application/pdf',
            ]
        );
    }

    protected function defaultInfoSheetFilename(): string
    {
        $identifier = $this->spas_no ?: "scholar_{$this->id}";
        $safeName = Str::slug(trim("{$this->last_name}_{$this->first_name}_{$identifier}"), '_');

        return ($safeName !== '' ? $safeName : "scholar") . '_temporary_info_sheet.pdf';
    }

    // Function to delete the scholar
    public static function deleteScholar(int $scholarID): bool{
        try {
            $scholar = Scholar::findOrFail($scholarID);
            $scholar->delete();
            return true;
        } catch (\Exception $e) {
            throw new \Exception('Unable to find scholar. (ID: ' . $scholarID . ')');
                return false;
        }
    }

    /**
     * Deletes the set of scholars passed into the array of scholarIds
     * @param array<int> $scholarIds
     * @return bool
     */
    public static function deleteScholars(array $scholarIds): bool{
        $total = count($scholarIds);
        $deleted = 0;
        try {
            foreach($scholarIds as $scholarId){
                if (Scholar::find($scholarId) == null)
                    continue;

                Scholar::deleteScholar($scholarId);
                $deleted++;
            }
            return true;
        } catch(\Exception $e){
            throw new \Exception('Unable to delete all scholars.' .  " \n Deleted: " . $deleted . "/" . $total . ". Error: " . $e->getMessage());
        }
    }

    public static function getAvailableFileTypes(array $scholarIds): array {
        $scholarIds = array_values(array_unique(array_map("strval", $scholarIds)));

        if (empty($scholarIds))
            return [];

        $placeholders = implode(", ", array_fill(0, count($scholarIds), '?'));
       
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
        ", [ Scholar::class, ...$scholarIds ]);
        
        return $all_scholar_file_types;
    }

    public static function getNumberOfFilesLinkedToScholar(int $scholarId): int{
        if (Scholar::find($scholarId) == null)
            return -1;

        $num_count = DB::select("
            SELECT
                COUNT(*) AS 'count'
            FROM documents as d 
            WHERE
                d.documentable_type = :documentable_type AND
                d.documentable_id = :scholarId;
        ", [
            'documentable_type' => 'App\Models\Scholar',
            'scholarId' => $scholarId
        ])[0]->count;

        return ($num_count < 0) ? 0 : $num_count;
    }

    /**
     * Function to return the total number of files linked to the different set of scholars passed in the scholarIds array.
     * It will return -1 if any scholar ID in the array does not exist. 
     * @param array $scholarIds
     * @return int|mixed
     */
    public static function getNumberOfFilesLinkedToScholars(array $scholarIds): int{
        $total_count = 0;
        
        for ($i = 0; $i < count($scholarIds); $i++){
            // dd('Scholar IDs: ', $scholarIds, 'Checking Scholar ID: '. $scholarIds[$i], Scholar::find($scholarIds[$i]));
            if (Scholar::find($scholarIds[$i]) == null){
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
                'scholarId' => $scholarIds[$i]
            ])[0]->count;
        }

        return ($total_count < 0) ? 0 : $total_count;
    }
    

    /**
     * TODO: Edit the function to allow the following parameters:
     *  - uuids (allow the user to pass their own set of document uuids to be included in the returned array)
     *  - file types (allow the user to pass their own set of file types to be included in the returned array)
     * 
     * (Implement tring concatenation to handle the different parameters)
     * 
    */
    public function getScholarGroupedDocumentsForDownloading(): array
    {
        // Only get the information needed.
        $documents = DB::select("
            WITH RankedVersions AS (
                SELECT 
                    document_uuid,
                    file_type_id,
                    original_filename as file_name,
                    file_path,
                    created_at as uploaded_at,
                    version_number,
                    mime_type,
                    ROW_NUMBER() OVER(PARTITION BY document_uuid ORDER BY version_number DESC) as rn
                FROM document_versions
            )
            SELECT
                rv.file_name,
                ft.name as file_type_name,
                d.status,
                d.metadata,
                d.created_at,
                rv.uploaded_at as updated_at,
                rv.version_number,

                -- Columns for the internal query
                rv.file_path,
                rv.mime_type,
                d.uuid as document_uuid
            FROM documents AS d
            INNER JOIN RankedVersions AS rv ON d.uuid = rv.document_uuid AND rv.rn = 1
            INNER JOIN file_types AS ft 
                ON rv.file_type_id = ft.id
            WHERE d.documentable_type = :documentableType
                AND d.documentable_id = :scholarId
                AND d.deleted_at IS NULL
            ORDER BY ft.name ASC, rv.file_name ASC;
        ", [
            "documentableType" => "App\\Models\\Scholar", 
            "scholarId" => $this->id
        ]);

        $filesArray = json_decode(json_encode($documents), true);
        $file_groups = collect($filesArray)->groupBy('file_type_name')->toArray();
        return $file_groups;
    }

    /**
     * TODO: Edit the function to allow the following parameters:
     *  - uuids (allow the user to pass their own set of document uuids to be included in the returned array)
     *  - file types (allow the user to pass their own set of file types to be included in the returned array)
     * 
     * (Implement tring concatenation to handle the different parameters)
     * 
    */
    public function getScholarSelectedGroupedDocumentsForDownloading(array $file_types): array
    {
        $file_types = array_values(array_unique(array_filter(array_map(
            fn ($type): string => trim((string) $type),
            $file_types
        ))));

        if (empty($file_types)) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($file_types), '?'));

        // Only get the information needed.
        $documents = DB::select("
            WITH RankedVersions AS (
                SELECT 
                    document_uuid,
                    file_type_id,
                    original_filename as file_name,
                    file_path,
                    created_at as uploaded_at,
                    version_number,
                    mime_type,
                    ROW_NUMBER() OVER(PARTITION BY document_uuid ORDER BY version_number DESC) as rn
                FROM document_versions
            )
            SELECT
                rv.file_name,
                ft.name as file_type_name,
                d.status,
                d.metadata,
                d.created_at,
                rv.uploaded_at as updated_at,
                rv.version_number,

                -- Columns for the internal query
                rv.file_path,
                rv.mime_type,
                d.uuid as document_uuid
            FROM documents AS d
            INNER JOIN RankedVersions AS rv ON d.uuid = rv.document_uuid AND rv.rn = 1
            INNER JOIN file_types AS ft 
                ON rv.file_type_id = ft.id
            WHERE d.documentable_type = ?
                AND d.documentable_id = ?
                AND d.deleted_at IS NULL
                AND ft.name IN ({$placeholders})
            ORDER BY ft.name ASC, rv.file_name ASC;
        ", [Scholar::class, $this->id, ...$file_types]);

        $filesArray = json_decode(json_encode($documents), true);
        $file_groups = collect($filesArray)->groupBy('file_type_name')->toArray();
        return $file_groups;
    }

    public function getScholarProfileAsJSON(): string
    {
        $fullName = $this->getFullName();
        $school = $this->getSchoolAndCampus();

        $data = [
            'basic_information' => [
                'full_name'   => $fullName,
                'last_name'   => $this->last_name ?? null,
                'first_name'  => $this->first_name ?? null,
                'middle_name' => $this->middle_name ?? null,
                'suffix'      => $this->suffix ?: null,
            ],
            'scholarship_details' => [
                'spas_number'         => $this->spas_no ?? null,
                'scholarship'         => $this->scholarship->name ?? null,
                'program_type'        => $this->scholarshipType->name ?? null,
                'year_of_award'       => $this->year_of_award ?? null,
                'university_school'   => $school ?: null,
                'degree_program'      => $this->course->name ?? null,
                'clearance_status'    => $this->clearanceStatus->name ?? 'Not Cleared',
                'clearance_date'      => $this->clearance_date 
                    ? \Carbon\Carbon::parse($this->clearance_date)->format('m/d/Y') 
                    : null,
            ],
            'demographic_and_contact_information' => [
                'email_address'  => $this->email_address ?? null,
                'contact_number' => $this->contact_number ?? null,
                'birthdate'      => $this->birthdate 
                    ? \Carbon\Carbon::parse($this->birthdate)->format('m/d/Y') 
                    : null,
                'sex'            => $this->sex ?? null,
                'region'         => isset($this->region) 
                    ? "{$this->region->name} ({$this->region->abbreviation})" 
                    : null,
                'province'            => $this->province->name ?? null,
                'municipality_city'   => $this->municipality->name ?? null,
                'barangay_address'    => $this->barangay->name ?? null,
                'street_lot'          => $this->home_address ?: null,
            ],
            'metadata' => [
                'exported_at' => now()->toIso8601String(),
                'note'        => 'Scholars on and before the 2010s are prone to have missing entries due to the type of data requested back then.',
            ],
        ];

        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    
    public function getScholarProfileAsTXT(): string
    {
        $fullName = $this->getFullName();
        $school = $this->getSchoolAndCampus();

        return implode("\n", [
            "======================================================================",
            "                       SCHOLAR PROFILE SUMMARY                        ",
            "======================================================================",
            "",
            "[ BASIC INFORMATION ]",
            "----------------------------------------------------------------------",
            str_pad("Full Name:", 21) . $fullName,
            str_pad("Last Name:", 21) . ($this->last_name ?? 'N/A'),
            str_pad("First Name:", 21) . ($this->first_name ?? 'N/A'),
            str_pad("Middle Name:", 21) . ($this->middle_name ?? 'N/A'),
            str_pad("Suffix:", 21) . ($this->suffix ?: 'N/A'),
            "",
            "[ SCHOLARSHIP DETAILS ]",
            "----------------------------------------------------------------------",
            str_pad("SPAS Number:", 21) . ($this->spas_no ?? 'N/A'),
            str_pad("Scholarship", 21) . ($this->scholarship->name ?? 'N/A'),
            str_pad("Program Type:", 21) . ($this->scholarshipType->name ?? 'N/A'),
            str_pad("Year of Award:", 21) . ($this->year_of_award ?? 'N/A'),
            str_pad("University / School:", 21) . ($school),
            str_pad("Degree Program:", 21) . ($this->course->name ?? 'N/A'),
            str_pad("Clearance Status:", 21) . ($this->clearanceStatus->name ?? 'Not Cleared'),
            str_pad("Clearance Date:", 21) . ($this->clearance_date ? \Carbon\Carbon::parse($this->clearance_date)->format('m/d/Y') : 'N/A'),
            "",
            "[ DEMOGRAPHIC & CONTACT INFORMATION ]",
            "----------------------------------------------------------------------",
            str_pad("Email Address:", 21) . ($this->email_address ?? 'N/A'),
            str_pad("Contact Number:", 21) . ($this->contact_number ?? 'N/A'),
            str_pad("Birthdate:", 21) . ($this->birthdate ? \Carbon\Carbon::parse($this->birthdate)->format('m/d/Y') : 'N/A'),
            str_pad("Sex:", 21) . ($this->sex ?? 'N/A'),
            str_pad("Region:", 21) . ($this->region->name . "(" . $this->region->abbreviation . ")" ?? 'N/A'),
            str_pad("Province:", 21) . ($this->province->name ?? 'N/A'),
            str_pad("Municipality / City:", 21) . ($this->municipality->name ?? 'N/A'),
            str_pad("Barangay / Address:", 21) . ($this->barangay->name ?? 'N/A'),
            str_pad("Street / Lot:", 21) . ($this->home_address ?: 'N/A'),
            "",
            "======================================================================",
            str_pad("Exported At:", 21) . now()->format('Y-m-d H:i:s T'),
            "======================================================================",
            "",
            "Note: Scholars on and before the 2010s are prone to have missing entries due to the type of data requested back then."
        ]);
    }

    public function downloadAllScholarDocuments(
        string $exportId
    ): string {
        $groupedDocuments = $this->getScholarGroupedDocumentsForDownloading();

        return $this->buildScholarZip($exportId, $groupedDocuments, includeInformation: true);
    }

    /**
     * Build a ZIP archive containing only the selected file types / document UUIDs
     * (and optionally the scholar's profile + Info Sheet).
     *
     * @param  array<int, string>  $fileTypes
     * @param  array<int, string>  $uuids
     */
    public function downloadSelectedScholarDocuments(
        string $exportId,
        array $fileTypes,
        array $uuids,
        bool $includeInformation = false
    ): ?string {
        $groupedDocuments = $this->getScholarGroupedDocumentsForDownloading();

        $selectedFileTypes = array_values(array_unique(array_filter(array_map('strval', $fileTypes))));
        $selectedUuids = array_values(array_unique(array_filter(array_map('strval', $uuids))));

        if (empty($groupedDocuments) && ! $includeInformation) {
            throw new \RuntimeException('No documents found for this scholar.');
        }

        // Filter grouped documents to include only the selected file types
        $filteredGroups = array_intersect_key($groupedDocuments, array_flip($selectedFileTypes));

        // Re-filter each file type group to include only the selected document UUIDs
        $filteredGroups = collect($filteredGroups)
            ->map(function (array $files) use ($selectedUuids): array {
                return array_values(array_filter(
                    $files,
                    fn (array $file): bool => in_array($file['document_uuid'] ?? null, $selectedUuids, true)
                ));
            })
            ->filter(fn (array $files): bool => ! empty($files))
            ->toArray();

        // Ensure checking "Information Sheet" includes an uploaded Information Sheet if one exists
        if ($includeInformation && isset($groupedDocuments['Information Sheet']) && ! isset($filteredGroups['Information Sheet'])) {
            $filteredGroups['Information Sheet'] = $groupedDocuments['Information Sheet'];
        }

        if (empty($filteredGroups) && ! $includeInformation) {
            throw new \RuntimeException('No matching documents were found for the selected files.');
        }

        return $this->buildScholarZip($exportId, $filteredGroups, includeInformation: $includeInformation);
    }

    /**
     * Assemble a downloadable ZIP archive for a scholar from grouped document rows.
     *
     * @param  array<string, array<int, array<string, mixed>>>  $groupedDocuments
     */
    private function buildScholarZip(
        string $exportId,
        array $groupedDocuments, 
        bool $includeInformation = true
    ): string {
        $userId = Auth::id();
        $totalFiles = $includeInformation == true ? 1 : 0;

        foreach ($groupedDocuments as $documents) {
            foreach ($documents as $document){
                if (Storage::disk('local')->exists($document['file_path']))
                    $totalFiles += 1;
            }
        }
        
        $startPercent = 10;
        $incrementPercent = (int) round(90 / $totalFiles);
        $currentPercent = $startPercent;
        $currentFile = 0;
        
        $zip = new ZipArchive();
        $starting_name = $this->last_name . '_' . $this->first_name;
        $zipFileName = $starting_name . '.zip';

        // Create a temporary folder for the ZIP File.
        if (!Storage::disk('local')->exists('temp')) {
            Storage::disk('local')->makeDirectory('temp');
        }

        // Creates the temporary path for the zip file
        $zipPath = Storage::disk('local')->path('temp/' . $zipFileName);
        $openResult = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($openResult !== true) {
            throw new \RuntimeException('Failed to open ZIP archive. Error code: ' . $openResult);
        }

        if ($includeInformation) {
            $zip->addFromString($starting_name . '.json', $this->getScholarProfileAsJSON());
            $zip->addFromString($starting_name . '.txt', $this->getScholarProfileAsTXT());
            $this->appendTemporaryInfoSheetToZip($zip);

            $currentFile += $this->hasUploadedInfoSheet() ? 0 : 1;
        }

        foreach ($groupedDocuments as $files) {
            foreach ($files as $file) {
                if (Storage::disk('local')->exists($file['file_path'])) {
                    $absolute_path = Storage::disk('local')->path($file['file_path']);
                    $fileType = Str::replace(' ', '_', $file['file_type_name']);
                    $fileName = Str::replace(' ', '_', $file['file_name']);
                    $zip->addFile($absolute_path, 'documents/' . $fileType . '/' . $fileName);

                    $currentFile += 1;
                    $currentPercent = min(round($incrementPercent + $currentPercent), 99);

                    ScholarExportProgressUpdated::dispatch(
                        $userId,
                        $exportId,
                        min($currentPercent, 99),
                        "Compiling documents {$currentFile} of {$totalFiles}...",
                        'processing'
                    );
                }
            }
        }

        $zip->close();

        ScholarExportProgressUpdated::dispatch(
            $userId,
            $exportId,
            100,
            'Archive ready!',
            'ready'
        );

        return $zipPath;
    }
    
    public static function downloadAllScholarsDocuments(string $exportId, array $scholarIds): string
    {
        $userId = Auth::id();

        $scholarIds = array_values(array_unique(array_filter(array_map(
            fn ($id): string => trim((string) $id),
            $scholarIds
        ))));

        if (empty($scholarIds)) {
            throw new \RuntimeException('No scholars selected for download.');
        }

        $selectedScholars = Scholar::whereIn('id', $scholarIds)
            ->orderBy('last_name', 'asc')
            ->get()
            ->groupBy(function ($scholar) {
                return (string) ($scholar->year_of_award ?? 'Unknown');
            });

        $totalScholars = max($selectedScholars->flatten(1)->count(), 1);
        $scholarShare = 100 / $totalScholars;
        $processedScholars = 0;

        // Prepares the ZIP File name & path
        $safeExportId = preg_replace('/[^A-Za-z0-9_-]/', '', $exportId) ?: Str::uuid()->toString();
        $zip = new ZipArchive();
        $zipFileName = "Scholar_Information_{$safeExportId}.zip";

        // Create a temporary folder for the ZIP File.
        if (!Storage::disk('local')->exists('temp')) {
            Storage::disk('local')->makeDirectory('temp');
        }

        // Creates the temporary path for the zip file
        $zipPath = Storage::disk('local')->path('temp/' . $zipFileName);
        $openResult = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($openResult !== true) {
            throw new \RuntimeException('Failed to open ZIP archive. Error code: ' . $openResult);
        }

        $hasArchivedEntries = false;

        foreach ($selectedScholars as $scholars) {
            foreach ($scholars as $scholar) {
                $scholarStartPercent = $processedScholars * $scholarShare;
                $groupedDocuments = $scholar->getScholarGroupedDocumentsForDownloading();

                $needsTempInfoSheet = !isset($groupedDocuments['Information Sheet']) && !$scholar->hasUploadedInfoSheet();
                $totalFiles = $needsTempInfoSheet ? 1 : 0;

                foreach ($groupedDocuments as $documents) {
                    foreach ($documents as $document) {
                        if (!empty($document['file_path']) && Storage::disk('local')->exists($document['file_path'])) {
                            $totalFiles += 1;
                        }
                    }
                }

                // Define the year and scholar naming convention
                $year = $scholar->year_of_award ?? 'Unknown_Year';
                $starting_name = $scholar->last_name . '_' . $scholar->first_name;

                // Define the internal path prefix inside the zip
                $internalFolderPrefix = $year . '/' . $starting_name . '/';

                $zip->addFromString($internalFolderPrefix . $starting_name . '.json', $scholar->getScholarProfileAsJSON());
                $zip->addFromString($internalFolderPrefix . $starting_name . '.txt', $scholar->getScholarProfileAsTXT());
                $hasArchivedEntries = true;


                // Add a temporary PDF Info Sheet if the scholar has no uploaded Information Sheet
                if ($needsTempInfoSheet) {
                    $scholar->appendTemporaryInfoSheetToZip($zip, $internalFolderPrefix);
                }

                foreach ($groupedDocuments as $files) {
                    foreach ($files as $file) {
                        if (!empty($file['file_path']) && Storage::disk('local')->exists($file['file_path'])) {
                            $absolute_path = Storage::disk('local')->path($file['file_path']);
                            $fileType = Str::replace(' ', '_', $file['file_type_name']);
                            $fileName = Str::replace(' ', '_', $file['file_name']);

                            $zip->addFile(
                                $absolute_path,
                                $internalFolderPrefix . 'documents/' . $fileType . '/' . $fileName
                            );
                        }
                    }
                }

                $processedScholars += 1;

                $currentPercent = (int) min(round($scholarStartPercent + ($scholarShare * 0.9)), 99);

                ScholarExportProgressUpdated::dispatch(
                    $userId,
                    $exportId,
                    $currentPercent,
                    "Zipping all files for {$year} - {$scholar->last_name} ({$processedScholars} out of {$totalScholars} scholars)...",
                    'processing'
                );
            }
        }

        $zip->close();

        if (!$hasArchivedEntries || !file_exists($zipPath)) {
            throw new \RuntimeException('No downloadable documents were found for the selected scholars.');
        }

        ScholarExportProgressUpdated::dispatch(
            $userId,
            $exportId,
            100,
            'Download ready!',
            'ready'
        );

        return $zipPath;
    }

    public static function downloadSelectedScholarsDocuments(string $exportId, array $scholarIds, array $file_types): string
    {
        $userId = Auth::id();

        $scholarIds = array_values(array_unique(array_filter(array_map(
            fn ($id): string => trim((string) $id),
            $scholarIds
        ))));

        $file_types = array_values(array_unique(array_filter(array_map(
            fn ($type): string => trim((string) $type),
            $file_types
        ))));

        if (empty($scholarIds)) {
            throw new \RuntimeException('No scholars selected for download.');
        }

        if (empty($file_types)) {
            throw new \RuntimeException('No file types selected for download.');
        }

        $selectedScholars = Scholar::whereIn('id', $scholarIds)
            ->orderBy('last_name', 'asc')
            ->get()
            ->groupBy(function ($scholar) {
                return (string) ($scholar->year_of_award ?? 'Unknown');
            });

        $totalScholars = max($selectedScholars->flatten(1)->count(), 1);
        $scholarShare = 100 / $totalScholars;
        $processedScholars = 0;

        // Prepares the ZIP File name & path
        $safeExportId = preg_replace('/[^A-Za-z0-9_-]/', '', $exportId) ?: Str::uuid()->toString();
        $zip = new ZipArchive();
        $zipFileName = "Scholar_Information_{$safeExportId}.zip";

        // Create a temporary folder for the ZIP File.
        if (!Storage::disk('local')->exists('temp')) {
            Storage::disk('local')->makeDirectory('temp');
        }

        // Creates the temporary path for the zip file
        $zipPath = Storage::disk('local')->path('temp/' . $zipFileName);
        $openResult = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($openResult !== true) {
            throw new \RuntimeException('Failed to open ZIP archive. Error code: ' . $openResult);
        }

        $includeInfoSheet = in_array('Information Sheet', $file_types, true);
        $hasArchivedEntries = false;

        foreach ($selectedScholars as $scholars) {
            foreach ($scholars as $scholar) {
                $scholarStartPercent = $processedScholars * $scholarShare;
                $groupedDocuments = $scholar->getScholarSelectedGroupedDocumentsForDownloading($file_types);

                $needsTempInfoSheet = $includeInfoSheet && !isset($groupedDocuments['Information Sheet']) && !$scholar->hasUploadedInfoSheet();
                $totalFiles = $needsTempInfoSheet ? 1 : 0;

                foreach ($groupedDocuments as $documents) {
                    foreach ($documents as $document) {
                        if (!empty($document['file_path']) && Storage::disk('local')->exists($document['file_path'])) {
                            $totalFiles += 1;
                        }
                    }
                }

                // Skips scholars without any matching documents under the given file types
                if ($totalFiles === 0) {
                    $processedScholars += 1;
                    continue;
                }

                // Define the year and scholar naming convention
                $year = $scholar->year_of_award ?? 'Unknown_Year';
                $starting_name = $scholar->last_name . '_' . $scholar->first_name;

                // Define the internal path prefix inside the zip
                $internalFolderPrefix = $year . '/' . $starting_name . '/';

                if ($includeInfoSheet) {
                    $zip->addFromString($internalFolderPrefix . $starting_name . '.json', $scholar->getScholarProfileAsJSON());
                    $zip->addFromString($internalFolderPrefix . $starting_name . '.txt', $scholar->getScholarProfileAsTXT());
                }
                $hasArchivedEntries = true;

                $currentFile = 0;

                // Add a temporary PDF Info Sheet if the scholar has no uploaded Information Sheet
                if ($needsTempInfoSheet) {
                    $scholar->appendTemporaryInfoSheetToZip($zip, $internalFolderPrefix);
                    $currentFile += 1;
                }

                foreach ($groupedDocuments as $files) {
                    foreach ($files as $file) {
                        if (!empty($file['file_path']) && Storage::disk('local')->exists($file['file_path'])) {
                            $absolute_path = Storage::disk('local')->path($file['file_path']);
                            $fileType = Str::replace(' ', '_', $file['file_type_name']);
                            $fileName = Str::replace(' ', '_', $file['file_name']);

                            $zip->addFile(
                                $absolute_path,
                                $internalFolderPrefix . 'documents/' . $fileType . '/' . $fileName
                            );
                            $currentFile += 1;
                        }
                    }
                }

                $processedScholars += 1;

                $currentPercent = (int) min(round($scholarStartPercent + ($scholarShare * 0.9)), 99);

                ScholarExportProgressUpdated::dispatch(
                    $userId,
                    $exportId,
                    $currentPercent,
                    "Zipping all files for {$year} - {$scholar->last_name} ({$processedScholars} out of {$totalScholars} scholars)...",
                    'processing'
                );
            }
        }

        $zip->close();

        if (!$hasArchivedEntries || !file_exists($zipPath)) {
            throw new \RuntimeException('No matching documents were found for the selected scholars and file types.');
        }

        ScholarExportProgressUpdated::dispatch(
            $userId,
            $exportId,
            100,
            'Download ready!',
            'ready'
        );

        return $zipPath;
    }

    public static function downloadScholars(array $scholarIds){
        $selectedScholars = Scholar::whereIn('id', $scholarIds)
            ->orderBy('last_name', 'asc')
            ->get()
            ->groupBy(function ($scholar) {
            return (string) ($scholar->year_of_award ?? 'Unknown');
        });

        // Prepares the ZIP File name & path
        $zip = new ZipArchive();
        $zipFileName = "Scholar_Information.zip";

        // Create a temporary folder for the ZIP File.
        if (!Storage::disk('local')->exists('temp')) {
            Storage::disk('local')->makeDirectory('temp');
        }

        // Creates the temporary path for the zip file
        $zipPath = Storage::disk('local')->path('temp/' . $zipFileName);
        $result = ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === TRUE);
        if (!$result) {
            throw new \Exception("Failed to open ZIP archive. Error code: " . $result);
        }

        foreach ($selectedScholars as $year => $scholars){
            foreach($scholars as $scholar){
                $groupedDocuments = $scholar->getScholarGroupedDocumentsForDownloading();

                // Define the year and scholar naming convention
                $year = $scholar->year_of_award ?? 'Unknown_Year';
                $starting_name = $scholar->last_name . '_' . $scholar->first_name;

                // Define the internal path prefix inside the zip
                $internalFolderPrefix = $year . '/' . $starting_name . '/';

                $scholarJSON = $scholar->getScholarProfileAsJSON();
                $scholarTXT = $scholar->getScholarProfileAsTXT();

                $zip->addFromString($internalFolderPrefix . $starting_name . '.json', $scholarJSON);
                $zip->addFromString($internalFolderPrefix . $starting_name . '.txt', $scholarTXT);

                // Add a temporary PDF Info Sheet if the scholar has no uploaded Information Sheet
                $scholar->appendTemporaryInfoSheetToZip($zip, $internalFolderPrefix);

                foreach ($groupedDocuments as $key => $value) {
                    foreach ($value as $file) {
                        if (Storage::disk('local')->exists($file['file_path'])) {
                            $absolute_path = Storage::disk('local')->path($file['file_path']);
                            $fileType = Str::replace(' ', '_', $file['file_type_name']);
                            $fileName = Str::replace(' ', '_', $file['file_name']);

                            $zip->addFile(
                                $absolute_path, 
                                $internalFolderPrefix . 'documents/' . $fileType . '/' . $fileName
                            );
                        }
                    }
                }
            }
        }

        $zip->close();

        return $zipPath;
    }
}
