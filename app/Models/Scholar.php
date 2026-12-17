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

    /**
     * Per-instance memo for hasUploadedInfoSheet().
     */
    protected ?bool $hasUploadedInfoSheetMemo = null;

    /**
     * Per-process memo for the "Information Sheet" file type id.
     */
    protected static ?int $infoSheetFileTypeIdMemo = null;

    public static function infoSheetFileTypeId(): int
    {
        if (self::$infoSheetFileTypeIdMemo !== null) {
            return self::$infoSheetFileTypeIdMemo;
        }

        $id = \App\Models\FileType::where('name', 'Information Sheet')->value('id');

        return self::$infoSheetFileTypeIdMemo = (int) ($id ?? 3);
    }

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
     *
     * Memoised per instance: one ZIP build asks up to three times, and a batch
     * export asks again for every scholar it touches.
     */
    private function hasUploadedInfoSheet(): bool
    {
        if ($this->hasUploadedInfoSheetMemo !== null) {
            return $this->hasUploadedInfoSheetMemo;
        }

        if (array_key_exists('has_uploaded_info_sheet', $this->attributes)) {
            return $this->hasUploadedInfoSheetMemo = (bool) $this->attributes['has_uploaded_info_sheet'];
        }

        $infoSheetTypeId = self::infoSheetFileTypeId();

        return $this->hasUploadedInfoSheetMemo = $this->documents()
            ->whereHas('currentVersion', function ($query) use ($infoSheetTypeId) {
                $query->where('file_type_id', $infoSheetTypeId)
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
                $chunkSize = 65536;
                $length = strlen($pdfStream);

                for ($offset = 0; $offset < $length; $offset += $chunkSize) {
                    echo substr($pdfStream, $offset, $chunkSize);
                    flush();

                    if (connection_aborted() !== 0) {
                        break;
                    }
                }
            },
            200,
            [
                'Content-Type' => 'application/pdf',
                'Content-Length' => (string) strlen($pdfStream),
                'Content-Disposition' => 'inline; filename="' . $resolvedName . '"',
                'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
                'Pragma' => 'no-cache',
                'Expires' => '0',
                'X-Content-Type-Options' => 'nosniff',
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
                $chunkSize = 65536;
                $length = strlen($pdfStream);

                for ($offset = 0; $offset < $length; $offset += $chunkSize) {
                    echo substr($pdfStream, $offset, $chunkSize);
                    flush();

                    if (connection_aborted() !== 0) {
                        break;
                    }
                }
            },
            $resolvedName,
            [
                'Content-Type' => 'application/pdf',
                'Content-Length' => (string) strlen($pdfStream),
                'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
                'Pragma' => 'no-cache',
                'Expires' => '0',
                'X-Content-Type-Options' => 'nosniff',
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
     * A function that will FORCE delete the scholars whose ID are in the scholarIds array, even if there is ATLEAST one invalid scholarId passed.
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
     * Fetch the latest grouped documents for a batch of scholars in one query.
     *
     * Unlike the legacy per-scholar helpers, the windowed CTE itself is narrowed
     * to the requested scholar ids so MySQL never ranks every row in
     * document_versions on each call.
     *
     * @param  array<int, int|string>  $scholarIds
     * @param  array<int, string>  $fileTypes  Empty means every file type.
     * @return array<int, array<string, array<int, array<string, mixed>>>>
     *         Keyed by scholar id, then file type name.
     */
    public static function getGroupedDocumentsForScholars(array $scholarIds, array $fileTypes = []): array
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
                    d.metadata,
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
        $grouped = self::getGroupedDocumentsForScholars([$this->id]);

        return $grouped[(int) $this->id] ?? [];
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
        $file_types = self::normalizeStringList($file_types);

        if (empty($file_types)) {
            return [];
        }

        $grouped = self::getGroupedDocumentsForScholars([$this->id], $file_types);

        return $grouped[(int) $this->id] ?? [];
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

    /**
     * Build a ZIP archive holding every document of this scholar, plus their
     * profile (JSON + TXT) and Information Sheet.
     *
     * The caller owns the export: it passes both the export id and the acting
     * user id, so this also runs from a queue worker where Auth::id() is null.
     */
    public function downloadAllScholarDocuments(string $exportId, int $userId): string
    {
        return $this->buildScholarZip(
            $userId,
            $exportId,
            $this->getScholarGroupedDocumentsForDownloading(),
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
        string $exportId,
        int $userId,
        array $fileTypes,
        array $documentUuids,
        bool $includeInformation = false
    ): string {
        $groupedDocuments = $this->getScholarGroupedDocumentsForDownloading();

        if (empty($groupedDocuments) && ! $includeInformation) {
            throw new \RuntimeException('No documents found for this scholar.');
        }

        $selectedGroups = $this->filterGroupedDocumentsForExport(
            $groupedDocuments,
            $fileTypes,
            $documentUuids,
            $includeInformation
        );

        if (empty($selectedGroups) && ! $includeInformation) {
            throw new \RuntimeException('No matching documents were found for the selected files.');
        }

        return $this->buildScholarZip($userId, $exportId, $selectedGroups, $includeInformation);
    }

    /**
     * Assemble a downloadable ZIP archive for a scholar from grouped document rows.
     *
     * This method reports progress only. It deliberately never emits the final
     * "ready" event: only the caller (Livewire component or queue job) knows the
     * signed download URL, so the caller owns that broadcast.
     *
     * @param  array<string, array<int, array<string, mixed>>>  $groupedDocuments
     */
    private function buildScholarZip(
        int $userId,
        string $exportId,
        array $groupedDocuments,
        bool $includeInformation = true
    ): string {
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

        $needsTemporaryInfoSheet = $includeInformation && ! $this->hasUploadedInfoSheet();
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
                        . Str::replace(' ', '_', (string) $file['file_type_name']) . '/'
                        . Str::replace(' ', '_', (string) $file['file_name']),
                ];
            }
        }

        $totalFiles = count($exportFiles) + ($needsTemporaryInfoSheet ? 1 : 0);
        $processedFiles = 0;
        $reportedPercent = 10;

        $starting_name = $this->last_name . '_' . $this->first_name;
        $zipFileName = $starting_name . '_' . $exportId . '.zip';

        // Create a temporary folder for the ZIP File.
        Storage::disk('local')->makeDirectory('temp');

        // Creates the temporary path for the zip file
        $zipPath = Storage::disk('local')->path('temp/' . $zipFileName);
        $zip = new ZipArchive();
        $openResult = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($openResult !== true) {
            throw new \RuntimeException('Failed to open ZIP archive. Error code: ' . $openResult);
        }

        if ($includeInformation) {
            $zip->addFromString($starting_name . '.json', $this->getScholarProfileAsJSON());
            $zip->addFromString($starting_name . '.txt', $this->getScholarProfileAsTXT());

            if ($needsTemporaryInfoSheet) {
                $this->appendTemporaryInfoSheetToZip($zip);
            }
        }

        foreach ($exportFiles as $exportFile) {
            $zip->addFile($exportFile['absolute_path'], $exportFile['entry_name']);

            $processedFiles++;
            $percent = $this->exportProgressPercent($processedFiles, $totalFiles);

            // Only broadcast real changes: repeating a percentage just costs Reverb round-trips.
            if ($percent > $reportedPercent) {
                $reportedPercent = $percent;

                self::reportExportProgress(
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
    
    public static function downloadAllScholarsDocuments(string $exportId, array $scholarIds, int $userId): string
    {
        $scholarIds = array_values(array_unique(array_filter(array_map(
            fn ($id): string => trim((string) $id),
            $scholarIds
        ))));

        if (empty($scholarIds)) {
            throw new \RuntimeException('No scholars selected for download.');
        }

        $infoSheetTypeId = self::infoSheetFileTypeId();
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

        $groupedByScholar = Scholar::getGroupedDocumentsForScholars($scholarIds);
        $disk = Storage::disk('local');

        $currentPercent = 3;
        $reportedPercent = 3;
        $totalScholars = max($selectedScholars->flatten(1)->count(), 1);
        $scholarShare = 97 / $totalScholars;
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
                $groupedDocuments = $groupedByScholar[(int) $scholar->id] ?? [];

                $needsTempInfoSheet = !isset($groupedDocuments['Information Sheet']) && !$scholar->hasUploadedInfoSheet();

                // Define the year and scholar naming convention
                $year = $scholar->year_of_award ?? 'Unknown_Year';
                $starting_name = $scholar->last_name . '_' . $scholar->first_name;

                // Define the internal path prefix inside the zip
                $internalFolderPrefix = $year . '/' . $starting_name . '/';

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
                            'entry_name' => $internalFolderPrefix . 'documents/'
                                . Str::replace(' ', '_', (string) $file['file_type_name']) . '/'
                                . Str::replace(' ', '_', (string) $file['file_name']),
                        ];
                    }
                }

                $totalFiles = count($exportFiles) + ($needsTempInfoSheet ? 1 : 0);

                $zip->addFromString($internalFolderPrefix . $starting_name . '.json', $scholar->getScholarProfileAsJSON());
                $zip->addFromString($internalFolderPrefix . $starting_name . '.txt', $scholar->getScholarProfileAsTXT());
                $hasArchivedEntries = true;

                // Add a temporary PDF Info Sheet if the scholar has no uploaded Information Sheet
                if ($needsTempInfoSheet) {
                    $scholar->appendTemporaryInfoSheetToZip($zip, $internalFolderPrefix);
                }

                foreach ($exportFiles as $exportFile) {
                    $zip->addFile($exportFile['absolute_path'], $exportFile['entry_name']);
                }

                $processedScholars += 1;

                $currentPercent = (int) min(round($scholarStartPercent + ($scholarShare * 0.9)), 99);

                if ($currentPercent > $reportedPercent) {
                    $reportedPercent = $currentPercent;

                    self::reportExportProgress(
                        $userId,
                        $exportId,
                        $currentPercent,
                        "Zipping all files for {$year} - {$scholar->last_name} ({$processedScholars} out of {$totalScholars} scholars)..."
                    );
                }
            }
        }

        $zip->close();

        if (!$hasArchivedEntries || !file_exists($zipPath)) {
            throw new \RuntimeException('No downloadable documents were found for the selected scholars.');
        }

        return $zipPath;
    }

    public static function downloadSelectedScholarsDocuments(int $userId, string $exportId, array $scholarIds, array $file_types): string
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
            throw new \RuntimeException('No scholars selected for download.');
        }

        if (empty($file_types)) {
            throw new \RuntimeException('No file types selected for download.');
        }

        $infoSheetTypeId = self::infoSheetFileTypeId();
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

        $groupedByScholar = Scholar::getGroupedDocumentsForScholars($scholarIds, $file_types);
        $disk = Storage::disk('local');

        $totalScholars = max($selectedScholars->flatten(1)->count(), 1);
        $scholarShare = 100 / $totalScholars;
        $processedScholars = 0;
        $currentPercent = 3;
        $reportedPercent = 3;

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
                $groupedDocuments = $groupedByScholar[(int) $scholar->id] ?? [];

                $needsTempInfoSheet = $includeInfoSheet && !isset($groupedDocuments['Information Sheet']) && !$scholar->hasUploadedInfoSheet();

                // Define the year and scholar naming convention
                $year = $scholar->year_of_award ?? 'Unknown_Year';
                $starting_name = $scholar->last_name . '_' . $scholar->first_name;

                // Define the internal path prefix inside the zip
                $internalFolderPrefix = $year . '/' . $starting_name . '/';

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
                            'entry_name' => $internalFolderPrefix . 'documents/'
                                . Str::replace(' ', '_', (string) $file['file_type_name']) . '/'
                                . Str::replace(' ', '_', (string) $file['file_name']),
                        ];
                    }
                }

                // Skips scholars without any matching documents under the given file types
                if (empty($exportFiles) && ! $needsTempInfoSheet) {
                    $processedScholars += 1;
                    continue;
                }

                if ($includeInfoSheet) {
                    $zip->addFromString($internalFolderPrefix . $starting_name . '.json', $scholar->getScholarProfileAsJSON());
                    $zip->addFromString($internalFolderPrefix . $starting_name . '.txt', $scholar->getScholarProfileAsTXT());
                }
                $hasArchivedEntries = true;

                // Add a temporary PDF Info Sheet if the scholar has no uploaded Information Sheet
                if ($needsTempInfoSheet) {
                    $scholar->appendTemporaryInfoSheetToZip($zip, $internalFolderPrefix);
                }

                foreach ($exportFiles as $exportFile) {
                    $zip->addFile($exportFile['absolute_path'], $exportFile['entry_name']);
                }

                $processedScholars += 1;

                $currentPercent = (int) min(round($scholarStartPercent + ($scholarShare * 0.9)), 99);

                if ($currentPercent > $reportedPercent) {
                    $reportedPercent = $currentPercent;

                    self::reportExportProgress(
                        $userId,
                        $exportId,
                        $currentPercent,
                        "Zipping all files for {$year} - {$scholar->last_name} ({$processedScholars} out of {$totalScholars} scholars)..."
                    );
                }
            }
        }

        $zip->close();

        if (!$hasArchivedEntries || !file_exists($zipPath)) {
            throw new \RuntimeException('No matching documents were found for the selected scholars and file types.');
        }

        return $zipPath;
    }

    /**
     * Map "N of M files" onto the 10–99 stretch of the progress bar.
     */
    private function exportProgressPercent(int $processedFiles, int $totalFiles): int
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
    private static function reportExportProgress(int $userId, string $exportId, int $percent, string $label): void
    {
        try {
            ScholarExportProgressUpdated::dispatch($userId, $exportId, $percent, $label, 'processing');
        } catch (\Throwable $e) {
            report($e);
        }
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
    private function filterGroupedDocumentsForExport(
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
    private static function normalizeStringList(array $values): array
    {
        $normalized = array_map(static fn ($value): string => trim((string) $value), $values);

        return array_values(array_unique(array_filter(
            $normalized,
            static fn (string $value): bool => $value !== ''
        )));
    }
}
