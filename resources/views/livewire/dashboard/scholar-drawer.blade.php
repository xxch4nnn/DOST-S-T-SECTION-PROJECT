<?php

use App\Actions\Scholar\BuildSingleScholarZipAction;
use App\Actions\Scholar\DeleteScholarAction;
use App\Models\Scholar;
use App\Services\Scholar\DocumentQueryService;
use App\Services\Scholar\InfoSheetService;
use App\Services\Scholar\ScholarExportStatus;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Livewire\Volt\Component;
use Livewire\Attributes\Renderless;
use App\Models\AuditLog;
use App\Models\Document;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Auth;

new class extends Component {
    public bool $isOpen = false;
    public bool $listenersPrepared = false;
    public ?int $scholarId = null;

    public string $activeFolderTab = 'Amendatory Agreement';
    public array $expandedFolders = [];

    /**
     * Protected memory cache for the current request lifecycle.
     * Prevents duplicate DB queries without serializing sensitive data into wire:snapshot.
     */
    protected ?array $cachedScholarData = null;

    public function mount(): void
    {
        if (request()->has('open_scholar')) {
            $this->openDrawer((int) request()->get('open_scholar'));
        } elseif (session()->has('open_scholar_id')) {
            $this->openDrawer((int) session()->get('open_scholar_id'));
        }
    }

    public function render(): \Illuminate\View\View
    {
        $data = $this->loadScholar();

        return view('livewire.dashboard.scholar-drawer', [
            'scholarData' => $data['scholarData'],
            'file_groups' => $data['file_groups'],
        ]);
    }

    #[On("document-deleted")]
    public function onDocumentDeleted(): void
    {
        $this->cachedScholarData = null;
    }

    #[On('open-scholar-drawer')]
    public function openDrawer(int|string $scholarId, ?array $scholarData = null): void
    {
        $this->scholarId = (int) $scholarId;
        $this->isOpen = true;
        $this->cachedScholarData = null;
        $data = $this->loadScholar();
        $this->expandedFolders = array_keys($data['file_groups']);
    }

    public function closeDrawer(): void
    {
        $this->dispatch('close-document-viewer');
        $this->isOpen = false;
        $this->dispatch('close-scholar-drawer');
    }

    public function updateStatus(string $newStatus): void
    {
        if ($this->scholarId) {
            $statusValue = in_array($newStatus, ['Clear', 'Cleared'], true) ? 'Cleared' : 'Not Cleared';
            $dbScholar = Scholar::find($this->scholarId);
            if ($dbScholar) {
                $statusModel = \App\Models\ClearanceStatus::where('name', $statusValue)->first();
                if ($statusModel) {
                    $dbScholar->clearance_status_id = $statusModel->id;
                    $dbScholar->save();
                    $this->cachedScholarData = null;
                }
            }
        }
    }

    public function toggleFolder(string $folderName): void
    {
        if (in_array($folderName, $this->expandedFolders, true)) {
            $this->expandedFolders = array_values(array_diff($this->expandedFolders, [$folderName]));
        } else {
            $this->expandedFolders[] = $folderName;
        }
    }

    public function openDocument(string $folderName, int $index): void
    {
        $data = $this->cachedScholarData ?? $this->loadScholar();
        $folderFiles = $data['file_groups'][$folderName] ?? [];
        $document = $folderFiles[$index] ?? null;

        if (!$document) {
            return;
        }

        $this->dispatch('highlight-selected-card', [
            'folderName' => $folderName,
            'index' => $index
        ]);

        $uploadedAt = strtotime($document['uploaded_at'] ?? 'now');
        $secureStreamUrl = route('documents.view', ['document' => $document['uuid']]) . '?v=' . $uploadedAt;

        // Runs the render() function in the document-viewer.blade.php file
        $this->dispatch(
            'open-document-viewer',
            title: (string) ($document['file_type_name'] ?? $document['file_name'] ?? 'Document'),
            fileUrl: (string) $secureStreamUrl,
            scholarName: (string) ($data['scholarData']['name'] ?? 'Scholar'),
            fileType: str_contains($document['mime_type'] ?? '', 'image') ? 'image' : 'pdf',
            documentIndex: (int) $index,
            scholarId: (int) ($this->scholarId ?? -1),
            documentId: (string) ($document['uuid'] ?? ''),
        );

        $this->writeAudit(
            'viewed',
            [
                'folder_name' => [$folderName],
                'index' => [$index]
            ],
            $folderName === "Information Sheet" ? true : false,
            false
        );
    }

    /**
     * A function that extracts the information of the scholar and the documents associated to them, given their scholar ID
     */
    public function loadScholar(): array
    {
        if ($this->cachedScholarData !== null) {
            return $this->cachedScholarData;
        }

        if (!$this->scholarId) {
            return $this->cachedScholarData = [
                'scholarData' => null,
                'file_groups' => [],
            ];
        }

        $dbScholar = Scholar::with([
            'scholarship',
            'scholarshipType',
            'school',
            'course',
            'region',
            'province',
            'municipality',
            'barangay',
            'clearanceStatus',
        ])->find($this->scholarId);

        // dd($dbScholar);

        $files = DB::select("
            SELECT 
                d.uuid,
                d.documentable_id AS scholar_id,
                ft.name as file_type_name,
                dv.original_filename as file_name,
                dv.file_path,
                dv.created_at as uploaded_at,
                u.name,
                dv.file_size_bytes as file_size,
                d.latest_version_id as document_version
            FROM documents AS d
            INNER JOIN document_versions AS dv ON d.latest_version_id = dv.id 
            INNER JOIN file_types AS ft 
                ON dv.file_type_id = ft.id
            INNER JOIN users AS u 
                ON u.id = dv.uploaded_by
            WHERE d.documentable_type = :documentableType
                AND d.documentable_id = :scholarId
                AND d.deleted_at IS NULL
            ORDER BY ft.name ASC, dv.original_filename ASC;
        ", [
            "documentableType" => "App\\Models\\Scholar",
            "scholarId" => $this->scholarId
        ]);

        $filesArray = json_decode(json_encode($files), true);
        $file_groups = collect($filesArray)->groupBy('file_type_name')->toArray();

        if ($dbScholar) {
            $scholarData = [
                'id' => $dbScholar->id,
                'name' => "{$dbScholar->last_name}, {$dbScholar->first_name} {$dbScholar->middle_name}",
                'last_name' => $dbScholar->last_name,
                'first_name' => $dbScholar->first_name,
                'middle_name' => $dbScholar->middle_name,
                'spas_id' => $dbScholar->spas_no ?? '—',
                'program' => $dbScholar->scholarship->name ?? ($dbScholar->scholarshipType->code ?? '—'),
                'program_type' => $dbScholar->scholarshipType->name ?? '—',
                'year_of_award' => $dbScholar->year_of_award ?? '—',
                'clearance_date' => $dbScholar->clearance_date ? \Carbon\Carbon::parse($dbScholar->clearance_date, 'Asia/Manila')->format('m / d / Y') : 'None (Not Cleared)',
                'course' => $dbScholar->course->name ?? '—',
                'university' => $dbScholar->school->name ? ($dbScholar->school->abbreviation ? ($dbScholar->school->name . ' (' . $dbScholar->school->abbreviation . ')') : $dbScholar->school->name) : '—',
                'address' => $dbScholar->barangay ? trim("{$dbScholar->barangay->name}") : '—',
                'municipality' => $dbScholar->municipality->name ?? '—',
                'province' => $dbScholar->province->name ?? '—',
                'region' => $dbScholar->region->name ?? '—',
                'email' => $dbScholar->email_address ?? '—',
                'contact' => $dbScholar->contact_number ?? '—',
                'birthdate' => $dbScholar->birthdate ? \Carbon\Carbon::parse($dbScholar->birthdate)->format('m / d / Y') : '—',
                'sex' => $dbScholar->sex ?? '—',
                'status' => $dbScholar->clearanceStatus->name ?? '—',
            ];
        } else {
            $scholarData = [
                'id' => $this->scholarId ?? 1,
                'name' => 'Maclang, Wakin Cean C.',
                'spas_id' => 'U-2023-00855-2235',
                'program' => 'RA 10612',
                'program_type' => 'DOST - SEI Undergraduate Scholarship',
                'year_of_award' => '2023',
                'clearance_date' => '23 / 06 / 2027',
                'course' => 'BS in Computer Science Major in Data Science',
                'university' => 'University of Southeastern Philippines',
                'address' => 'Brgy. 34 - D, C.M. Recto St. Poblacion District',
                'municipality' => 'Davao City',
                'province' => 'Davao del Sur',
                'region' => 'Region XI - Davao Region',
                'email' => 'maclangw26@gmail.com',
                'contact' => '09762941445',
                'birthdate' => '08 / 23 / 2005',
                'sex' => 'Male',
                'status' => 'Not Cleared',
            ];
        }

        return $this->cachedScholarData = [
            'scholarData' => $scholarData,
            'file_groups' => $file_groups,
        ];
    }

    #[Renderless]
    public function getNumberOfFilesLinkedToScholar()
    {
        $num_files_linked = app(DocumentQueryService::class)->getNumberOfFilesLinkedToScholar($this->scholarId);

        if ($num_files_linked == -1) {
            session()->flash('error', 'An error occured. (Invalid Scholar ID was passed)');
            return -1;
        } else {
            return $num_files_linked;
        }
    }

    #[Renderless]
    public function doesScholarHaveInfoSheet()
    {
        $scholar = Scholar::find($this->scholarId);

        if (! $scholar) {
            return false;
        }

        return app(InfoSheetService::class)->hasInfoSheet($scholar);
    }

    public function deleteScholar()
    {
        try {
            app(DeleteScholarAction::class)->deleteScholar($this->scholarId);
            session()->flash('swal_success', 'The scholar and their associated files were deleted successfully!');
            $this->closeDrawer();
            $this->redirect(route('scholars.index'), navigate: true);
        } catch (Exception $e) {
            $this->dispatch('swal:error', 'Failed to delete scholar. Error: ' . $e->getMessage());
        }
    }

    public function downloadScholar(string $exportId, array $fileIndices = [], bool $includeInformation = false, bool $selectAll = false)
    {
        $scholar = Scholar::find($this->scholarId);

        if (!$scholar) {
            $this->dispatch('swal:error', message: 'Unable to find the selected scholar.');
            return null;
        }

        $userId = (int) Auth::id();
        $safeExportId = preg_replace('/[^A-Za-z0-9_-]/', '', $exportId) ?: (string) Str::uuid();
        $exportStatus = app(ScholarExportStatus::class);

        // Cache progress/status first so clients still see updates when Reverb is down.
        $exportStatus->notify(
            $userId,
            $safeExportId,
            3,
            'Compiling documents to download...',
            ScholarExportStatus::STATUS_PROCESSING
        );

        try {
            if ($selectAll === true) {
                $zipPath = app(BuildSingleScholarZipAction::class)->downloadAllScholarDocuments($scholar, $safeExportId, $userId);
            } else {
                $data = $this->cachedScholarData ?? $this->loadScholar();
                $fileGroups = $data['file_groups'] ?? [];

                $fileTypes = [];
                $uuids = [];

                $folderNames = $fileIndices['folder_name'] ?? [];
                $indices = $fileIndices['index'] ?? [];

                foreach ($folderNames as $i => $folderName) {
                    if (!array_key_exists($i, $indices)) {
                        continue;
                    }

                    $index = (int) $indices[$i];
                    $document = $fileGroups[$folderName][$index] ?? null;

                    if (!$document || empty($document['uuid'])) {
                        continue;
                    }

                    $resolvedType = (string) ($document['file_type_name'] ?? $folderName);
                    if (!in_array($resolvedType, $fileTypes, true)) {
                        $fileTypes[] = $resolvedType;
                    }

                    $uuid = (string) $document['uuid'];
                    if (!in_array($uuid, $uuids, true)) {
                        $uuids[] = $uuid;
                    }
                }

                $zipPath = app(BuildSingleScholarZipAction::class)->downloadSelectedScholarDocuments(
                    $scholar,
                    $safeExportId,
                    $userId,
                    $fileTypes,
                    $uuids,
                    $includeInformation
                );
            }

            if ($zipPath && file_exists($zipPath)) {
                $signedUrl = URL::temporarySignedRoute(
                    'scholars.exports.single.download',
                    now()->addMinutes(10),
                    [
                        'exportId' => $safeExportId,
                        'user' => $userId,
                        'fileName' => basename($zipPath),
                    ]
                );

                // The model reports progress only; whoever holds the signed URL owns "ready".
                // notify() persists the URL before broadcasting so a dead Reverb
                // server cannot turn a successful ZIP into an error response.
                $exportStatus->notify(
                    $userId,
                    $safeExportId,
                    100,
                    'Download ready!',
                    ScholarExportStatus::STATUS_READY,
                    $signedUrl
                );

                return ['download_url' => $signedUrl];
            }

            /**
             * Example of a signed route: /scholars/exports/{exportId}/download?expires={expires}&user={userId}&signature={signature}
             * 
             * http://localhost:8000/scholars/exports/c0ed0de2-b3f3-4854-a149-a4ee730b5010/download?expires=1796914753&user=2&signature=5b0da91b448fb935d9ef5c0a77eff5b185a532ef6f4b24ee6f5f154155862e44
             */

            $exportStatus->notify(
                $userId,
                $safeExportId,
                0,
                'Export failed.',
                ScholarExportStatus::STATUS_FAILED,
                errorMessage: 'Failed to locate the generated ZIP archive.'
            );

            return ['error' => 'Failed to locate the generated ZIP archive.'];
        } catch (\Throwable $e) {
            $exportStatus->notify(
                $userId,
                $safeExportId,
                0,
                'Export failed.',
                ScholarExportStatus::STATUS_FAILED,
                errorMessage: $e->getMessage()
            );

            $this->dispatch('swal:error', message: $e->getMessage());
            return [
                'error' => $e->getMessage(),
            ];
        }

        return null;
    }

    /**
     * Cache-backed status of a single-scholar export, used by the drawer's
     * polling fallback when Reverb is unavailable.
     *
     * @return array<string, mixed>
     */
    #[Renderless]
    public function getExportStatus(string $exportId): array
    {
        return app(ScholarExportStatus::class)->present((int) Auth::id(), $exportId);
    }

    /**
     * Resolve selected folder/index pairs (and optional scholar info sheet) into stream URLs.
     *
     * @param  array{folder_name?: array<int, string>, index?: array<int, int|string>}  $fileIndices
     * @return array<int, string>
     */
    #[Renderless]
    public function getDownloadUrls(array $fileIndices = [], bool $includeInformation = false, bool $selectAll = false): array
    {
        $data = $this->cachedScholarData ?? $this->loadScholar();
        $fileGroups = $data['file_groups'] ?? [];
        $urls = [];

        if (($includeInformation || $selectAll) && $this->scholarId) {
            $scholar = Scholar::find($this->scholarId);

            if ($scholar && ! app(InfoSheetService::class)->hasInfoSheet($scholar)) {
                $urls[] = route('scholars.info-sheet.view', ['scholar' => $scholar->id]);
            } elseif (!empty($fileGroups['Information Sheet'][0]['uuid'])) {
                $infoDoc = $fileGroups['Information Sheet'][0];
                $uploadedAt = strtotime($infoDoc['uploaded_at'] ?? 'now');
                $urls[] = route('documents.view', ['document' => $infoDoc['uuid']]) . '?v=' . $uploadedAt;
            }
        }

        $folderNames = $fileIndices['folder_name'] ?? [];
        $indices = $fileIndices['index'] ?? [];

        foreach ($folderNames as $i => $folderName) {
            if (!array_key_exists($i, $indices)) {
                continue;
            }

            $index = (int) $indices[$i];
            $document = $fileGroups[$folderName][$index] ?? null;

            if (!$document || empty($document['uuid'])) {
                continue;
            }

            $uploadedAt = strtotime($document['uploaded_at'] ?? 'now');
            $urls[] = route('documents.view', ['document' => $document['uuid']]) . '?v=' . $uploadedAt;
        }

        return array_values(array_unique($urls));
    }

    #[Renderless]
    public function writeAudit(
        string $action,
        array $fileIndices = [],
        bool $includeInformation = false,
        bool $selectAll = false
    ) {
        $files = $this->formatFilesForAudit($fileIndices, $includeInformation, $selectAll);

        AuditLog::recordDocumentAccess(Str::lower($action), Scholar::find($this->scholarId), $files);
    }

    #[Renderless]
    public function formatFilesForAudit(array $fileIndices, bool $includeInformation = false, bool $selectAll = false): array
    {
        $data = $this->cachedScholarData ?? $this->loadScholar();
        $fileGroups = $data['file_groups'] ?? [];
        $files = [];

        /**
         * Format of Files:
         * 
         * $files = [
         *      [
         *          'document_uuid': 982374158273642, (Not real uuid)
         *          'document_version': 1,
         *          'original_file_name': Example.pdf,
         *          'file_path': something ..\Example.pdf
         *      ],
         *      [
         *          The same parameters for the remaining files...
         *      ]
         * ] 
         */

        $auditScholar = $this->scholarId ? Scholar::find($this->scholarId) : null;

        if (($selectAll || $includeInformation) && $auditScholar && app(InfoSheetService::class)->hasInfoSheet($auditScholar)) {
            $info_sheet = $fileGroups['Information Sheet'][0] ?? [];


            if (!$info_sheet || empty($info_sheet)) {
                $info_sheet = Document::where([
                    'documentable_type' => Scholar::class,
                    'documentable_id' => $this->scholarId,
                ])
                    ->first()
                    ->currentVersion();

                $files[] = [
                    'document_uuid' => $info_sheet->uuid,
                    'document_version' => $info_sheet->version->document_version,
                    'original_file_name' => $info_sheet->version->original_file_name,
                    'file_path' => $info_sheet->version->file_path,
                ];
            } else {
                $files[] = [
                    'document_uuid' => $info_sheet['uuid'],
                    'document_version' => $info_sheet['document_version'],
                    'original_file_name' => $info_sheet['file_name'],
                    'file_path' => $info_sheet['file_path'],
                ];
            }
        }

        $folderNames = $fileIndices['folder_name'] ?? [];
        $indices = $fileIndices['index'] ?? [];

        foreach ($folderNames as $i => $folderName) {
            if (!array_key_exists($i, $indices)) {
                continue;
            }

            $index = (int) $indices[$i];
            $document = $fileGroups[$folderName][$index] ?? null;

            if (!$document || empty($document['uuid'])) {
                continue;
            }

            $files[] = [
                'document_uuid' => $document['uuid'],
                'document_version' => $document['document_version'],
                'original_file_name' => $document['file_name'],
                'file_path' => $document['file_path'],
            ];
        }

        return $files;
    }

}; ?>

<div x-data="{ statusModal: false }">
    {{-- Slide-over Backdrop Overlay --}}
    @if($isOpen)
        <div wire:click="closeDrawer" class="scholar-drawer-backdrop"></div>
    @endif

    {{-- Slide-over Right Panel with Gray Header & White Folder Body --}}
    <div class="scholar-drawer {{ $isOpen ? 'scholar-drawer--open' : '' }}" x-data="{ download: false }">
        @if($scholarData)
            {{-- Gray Header Bar with White Protruding Action Tab --}}
            <div class="scholar-drawer__top-bar">
                <div class="scholar-drawer__action-tab">
                    <button type="button" class="btn btn-link text-muted p-1 border-0 shadow-none text-decoration-none"
                        title="Download" @click="download = !download; print = false;">
                        <i class="ph fs-5" :class="download ? 'ph-arrow-u-up-left' : 'ph-export'"></i>
                    </button>
                    {{-- <button type="button"
                        class="btn btn-link text-muted p-1 border-0 shadow-none text-decoration-none me-3" title="Print"
                        @click="print = !print; download = false;">
                        <i class="ph ph-printer fs-5"></i>
                    </button> --}}
                    <button wire:click="closeDrawer" type="button"
                        class="btn btn-link text-muted p-1 border-0 shadow-none text-decoration-none" title="Close">
                        <i class="ph ph-x fs-5"></i>
                    </button>
                </div>
            </div>

            {{-- Main White Folder Body Content Card --}}
            <div class="scholar-drawer__white-card">

                {{-- Default Screen: Displays Scholar Information --}}
                <div x-show="!download">

                    {{-- Header Title & Badges --}}
                    <div class="scholar-drawer__header">
                        <div class="d-flex align-items-center justify-content-between">
                            <h2 class="scholar-drawer__title">{{ $scholarData['name'] }}</h2>
                            <div class="d-flex align-items-center gap-2" x-data="{ actionMenu: false }"
                                @click.outside="actionMenu = false">
                                <span
                                    class="badge {{ in_array(($scholarData['status'] ?? ''), ['Cleared', 'Clear'], true) ? 'badge-status-cleared' : 'badge-status-not-cleared' }} rounded-pill px-3 py-1 fs-7">
                                    {{ $scholarData['status'] }}
                                </span>
                                <div class="scholar-action-dropdown-wrapper">
                                    <button x-modal="actionMenu" @click="actionMenu = !actionMenu" type="button"
                                        class="btn btn-link text-muted p-0 border-0 shadow-none text-decoration-none">
                                        <i class="ph ph-dots-three-vertical fs-5"></i>
                                    </button>
                                    <div class="scholar-action-dropdown" x-show="actionMenu" x-cloak>
                                        <button @click="statusModal = true" type="button" class="dropdown-item-btn">
                                            <i class="ph ph-arrows-counter-clockwise fs-6 text-primary"></i>
                                            <span>Update Status</span>
                                        </button>
                                        <a href="{{ route('scholars.edit', $scholarData['id'] ?? $scholarId ?? 1) }}"
                                            wire:navigate class="dropdown-item-btn text-decoration-none">
                                            <i class="ph ph-pencil-simple fs-6 text-secondary"></i>
                                            <span>Edit Scholar</span>
                                        </a>
                                        <button type="button" class="dropdown-item-btn dropdown-item-btn--danger"
                                            id="deleteScholar">
                                            <i class="ph ph-trash fs-6 text-danger"></i>
                                            <span>Delete Scholar</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="scholar-drawer__spas">
                            <span class="fw-bold text-dark">SPAS ID:</span>
                            <span>{{ $scholarData['spas_id'] }}</span>
                        </div>
                    </div>

                    <hr class="my-3 text-secondary opacity-25">

                    {{-- Metadata 2-Column Grid --}}
                    <div class="scholar-drawer__grid">
                        <div class="scholar-meta-item">
                            <label>Scholarship</label>
                            <value>{{ $scholarData['program'] }}</value>
                        </div>
                        <div class="scholar-meta-item">
                            <label>Scholarship Type</label>
                            <value>{{ $scholarData['program_type'] }}</value>
                        </div>

                        <div class="scholar-meta-item">
                            <label>Year of Award</label>
                            <value>{{ $scholarData['year_of_award'] }}</value>
                        </div>
                        <div class="scholar-meta-item">
                            <label>Clearance Date</label>
                            <value>{{ $scholarData['clearance_date'] }}</value>
                        </div>

                        <div class="scholar-meta-item">
                            <label>Course</label>
                            <value>{{ $scholarData['course'] }}</value>
                        </div>
                        <div class="scholar-meta-item">
                            <label>University</label>
                            <value>{{ $scholarData['university'] }}</value>
                        </div>

                        <div class="scholar-meta-item">
                            <label>Barangay/District</label>
                            <value>{{ $scholarData['address'] }}</value>
                        </div>
                        <div class="scholar-meta-item">
                            <label>Municipality</label>
                            <value>{{ $scholarData['municipality'] }}</value>
                        </div>

                        <div class="scholar-meta-item">
                            <label>Province</label>
                            <value>{{ $scholarData['province'] }}</value>
                        </div>
                        <div class="scholar-meta-item">
                            <label>Region</label>
                            <value>{{ $scholarData['region'] }}</value>
                        </div>

                        <div class="scholar-meta-item">
                            <label>Email</label>
                            <value>{{ $scholarData['email'] }}</value>
                        </div>
                        <div class="scholar-meta-item">
                            <label>Contact Number</label>
                            <value>{{ $scholarData['contact'] }}</value>
                        </div>

                        <div class="scholar-meta-item">
                            <label>Birthdate</label>
                            <value>{{ $scholarData['birthdate'] }}</value>
                        </div>
                        <div class="scholar-meta-item">
                            <label>Sex</label>
                            <value>{{ $scholarData['sex'] }}</value>
                        </div>
                    </div>

                    {{-- Bottom Section: Scanned Files Accordion --}}
                    <div class="scholar-drawer__scanned-section">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <span class="small text-muted fw-semibold text-uppercase" style="letter-spacing: 0.5px;">Scanned
                                Files</span>
                            <div class="folder-tab-actions">
                                <a href="{{ route('scholars.files.add', ['scholar' => $scholarId]) }}" wire:navigate
                                    class="btn-folder-action btn-folder-action--primary shadow-sm">
                                    Upload Document
                                </a>
                                <button type="button" class="btn-folder-action btn-folder-action--secondary shadow-sm">
                                    Sort
                                </button>
                            </div>
                        </div>

                        @if(empty($file_groups))
                            <div class="text-center text-muted py-4 px-3 border rounded-4 bg-light bg-opacity-50"
                                style="border-style: dashed !important;">
                                <i class="ph ph-folder-open display-6 mb-2 text-secondary"></i>
                                <p class="mb-1 fs-6 fw-semibold text-dark">No documents uploaded for this scholar yet.</p>
                                <p class="mb-3 small text-muted">Upload their first scholar document to get started.</p>
                                {{-- <a href="{{ route('scholars.files.add', ['scholar' => $scholarId]) }}" wire:navigate
                                    class="btn-folder-action btn-folder-action--primary shadow-sm d-inline-flex align-items-center gap-2">
                                    <i class="ph ph-plus-circle fs-6"></i>
                                    <span>Add New Document</span>
                                </a> --}}
                            </div>
                        @else
                            @foreach ($file_groups as $folderName => $items)
                                <div x-data="{ openFolder : true}"
                                    :class="'folder-accordion mb-2 ' + (openFolder ? 'folder-accordion--open' : '')">
                                    <button @click="openFolder = !openFolder" type="button" class="folder-tab-btn">
                                        <span>{{ $folderName }}</span>
                                    </button>

                                    <div x-show='openFolder' x-cloak class="folder-accordion__content">
                                        <div class="d-flex gap-3 overflow-auto pb-2">
                                            @foreach ($items as $index => $file)
                                                <div wire:click="openDocument('{{ $folderName }}', {{ $index }})" id="{{ $folderName . '_' . $index }}"
                                                    class="doc-thumbnail-card" role="button">
                                                    <div class="doc-thumbnail-card__preview">
                                                        <div class="doc-mini-paper">
                                                            <div class="doc-mini-header">
                                                                <div class="doc-mini-logo"></div>
                                                                <div class="doc-mini-title">{{ $file['file_type_name'] }}</div>
                                                                <div class="doc-mini-sub">{{ $file['file_name'] }}</div>
                                                            </div>
                                                            <div class="doc-mini-body">
                                                                <div class="doc-mini-line"></div>
                                                                <div class="doc-mini-line short"></div>
                                                                <div class="doc-mini-table"></div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        @endif
                    </div>
                </div>

                <div class="scholar-drawer__download_scholars" x-show="download" x-cloak
                    wire:key="download-panel-{{ $scholarId }}"
                    x-data="{ selectAll: false, selectInfo: false, selectDocs: false, docsOpen: true }">
                    {{-- Top Back Navigation --}}
                    <div class="download-panel__top">
                        <button type="button" class="download-back-btn" @click="download = false; print = false;">
                            <i class="ph ph-caret-left fs-5"></i>
                            <span>Back</span>
                        </button>
                    </div>

                    <hr class="my-3 text-secondary opacity-25">

                    <div class="download-panel__heading mt-2">
                        <h2 class="download-panel__title">Export Scholarly Documents</h2>
                        <p class="download-panel__subtitle mb-0">{{ $scholarData['name'] }}</p>
                    </div>

                    {{-- Folder-style selection stack (All -> Information -> Scholar Documents) --}}
                    <div class="year-folders-stack download-folders-stack">
                        {{-- 1. All --}}
                        <div class="year-folder-item" id="download-all-folder">
                            <label class="year-folder-header download-folder-header"
                                :class="{ 'year-folder-header--selected': selectAll }">
                                <div class="year-folder-tab">
                                    <input type="checkbox" id="download-all-checkbox" class="year-folder-checkbox"
                                        x-model="selectAll" @change="toggleAllSelection(selectAll)">
                                    <span class="year-folder-title download-folder-title">Select All Documents</span>
                                </div>
                            </label>
                        </div>

                        {{-- 2. Information --}}
                        <div class="year-folder-item" id="download-information-folder">
                            <label class="year-folder-header download-folder-header"
                                :class="{ 'year-folder-header--selected': selectInfo }">
                                <div class="year-folder-tab">
                                    <input type="checkbox" id="download-information-checkbox" class="year-folder-checkbox"
                                        x-model="selectInfo" @change="toggleInformationSelection(selectInfo)">
                                    <span class="year-folder-title download-folder-title">Information Sheet</span>
                                </div>
                            </label>
                        </div>

                        {{-- 3. Scholar Documents --}}
                        <div class="year-folder-item" id="download-scholar-documents-folder">
                            <div class="year-folder-header download-folder-header"
                                :class="{'year-folder-header--selected': selectDocs, 'year-folder-header--expanded': docsOpen}"
                                @click="docsOpen = !docsOpen">
                                <div class="year-folder-tab">
                                    <input type="checkbox" id="download-scholar-documents-checkbox"
                                        class="year-folder-checkbox" x-model="selectDocs" @click.stop
                                        @change="toggleScholarlyDocumentsSelection(selectDocs)">
                                    <span class="year-folder-title download-folder-title">Scholarly Documents</span>
                                </div>
                                <i class="ph ph-caret-right download-folder-chevron"
                                    :class="{ 'download-folder-chevron--open': docsOpen }"></i>
                            </div>

                            <div class="year-folder-body download-folder-body" x-show="docsOpen" x-cloak>
                                @if(empty($file_groups))
                                    <div class="text-center text-muted py-4">
                                        <i class="ph ph-folder-open display-6 mb-2 text-secondary"></i>
                                        <p class="mb-0 fs-6">No documents uploaded for this scholar yet.</p>
                                    </div>
                                @else
                                    {{-- Internal grid holding the document Types from $file_groups --}}
                                    <div class="scholars-grid download-types-grid">
                                        @foreach ($file_groups as $folderName => $items)
                                            {{-- Skip rendering information sheets --}}
                                            @if ($folderName === 'Information Sheet')
                                                @continue
                                            @endif

                                            <div class="scholar-grid-card download-type-card" data-folder-name="{{ $folderName }}"
                                                x-data="{ typeOpen: true }">
                                                <div class="download-type-card__header" @click="typeOpen = !typeOpen">
                                                    <div class="download-type-card__left">
                                                        <input type="checkbox" class="year-folder-checkbox download-type-checkbox"
                                                            data-folder-name="{{ $folderName }}" @click.stop
                                                            @change="toggleFileTypeSelection($el.dataset.folderName, $el.checked)">
                                                        <span class="download-type-card__title">{{ $folderName }}</span>
                                                        <span class="download-type-card__count">{{ count($items) }}</span>
                                                    </div>
                                                    <i class="ph ph-caret-right download-folder-chevron"
                                                        :class="{ 'download-folder-chevron--open': typeOpen }"></i>
                                                </div>

                                                {{-- Mini-paper thumbnails iterating over documents in this type --}}
                                                <div class="download-type-card__docs" x-show="typeOpen" x-cloak>
                                                    @foreach ($items as $index => $file)
                                                        <div class="doc-thumbnail-card download-doc-card"
                                                            data-folder-name="{{ $folderName }}" data-file-index="{{ $index }}"
                                                            role="button">
                                                            <div class="download-doc-card__check">
                                                                <input type="checkbox"
                                                                    class="year-folder-checkbox download-doc-checkbox"
                                                                    id="{{ 'file_checkbox_' . $folderName . '_' . $index }}"
                                                                    data-folder-name="{{ $folderName }}" data-file-index="{{ $index }}"
                                                                    @click.stop
                                                                    @change="toggleFileSelection($el.dataset.folderName, Number($el.dataset.fileIndex), $el.checked)">
                                                            </div>
                                                            <div class="doc-thumbnail-card__preview">
                                                                <div class="doc-mini-paper">
                                                                    <div class="doc-mini-header">
                                                                        <div class="doc-mini-logo"></div>
                                                                        <div class="doc-mini-title">{{ $file['file_type_name'] }}</div>
                                                                        <div class="doc-mini-sub">{{ $file['file_name'] }}</div>
                                                                    </div>
                                                                    <div class="doc-mini-body">
                                                                        <div class="doc-mini-line"></div>
                                                                        <div class="doc-mini-line short"></div>
                                                                        <div class="doc-mini-table"></div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <hr class="my-4 text-secondary opacity-25">

                    {{-- Action Buttons (Client-side PDF compilation for Download / Print) --}}
                    <div class="download-panel__actions mt-2 mb-4">
                        <button type="button" id="drawerDownloadCompiledBtn"
                            class="btn-download-placeholder btn-download-placeholder--primary">
                            <i class="ph ph-download-simple fs-5"></i>
                            <span>Download</span>
                        </button>
                        <button type="button" id="drawerPrintCompiledBtn"
                            class="btn-download-placeholder btn-download-placeholder--primary">
                            <i class="ph ph-printer fs-5"></i>
                            <span>Print</span>
                        </button>
                    </div>

                    <div class="progressBar mt-2 mb-4" id="printProgressContainer" hidden role="region" aria-live="polite">
                        <div class="progressBar__header">
                            <span class="progressBar__label" id="printProgressLabel">Extracting selected cards...</span>
                            <span class="progressBar__percent" id="printProgressPercent">0%</span>
                        </div>
                        <div class="progressBar__track" id="printProgressTrack" role="progressbar" aria-valuemin="0"
                            aria-valuemax="100" aria-valuenow="0">
                            <div class="progressBar__fill" id="printProgressFill" style="width: 0%;"></div>
                        </div>
                    </div>

                </div>
            </div>
        @endif
    </div>

    {{-- Update Status Modal --}}
    <div class="status-modal-backdrop" x-show='statusModal' x-cloak>
        <div class="status-modal-card" @click.outside="statusModal = false; actionModal = true;">
            <div class="status-modal__header">
                <h5 class="fw-bold">Update File Status</h5>
                <button x-modal='statusModal' @click="statusModal = false; actionModal = true;" type="button"
                    class="btn btn-link text-muted p-1 border-0 shadow-none">
                    <i class="ph ph-x fs-5"></i>
                </button>
            </div>
            <div class="status-modal__actions">
                <button wire:click="updateStatus('Not Cleared')" type="button"
                    class="btn-status-option btn-status-option--not-cleared">
                    Not Cleared
                </button>
                <button wire:click="updateStatus('Clear')" type="button"
                    class="btn-status-option btn-status-option--clear">
                    Cleared
                </button>
            </div>
        </div>
    </div>
</div>

@assets
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
@endassets

@script
<script>
    const DOWNLOAD_ACTION_ENUM = Object.freeze({
        PRINT: 'PRINT',
        DOWNLOAD: 'DOWNLOAD',
    });

    // Reverb-down fallback for the drawer's ZIP download (mirrors batch-export.js).
    const DRAWER_REALTIME_SILENCE_TIMEOUT_MS = 5000;
    const DRAWER_STATUS_POLL_INTERVAL_MS = 2500;
    const DRAWER_MAX_MISSING_STATUS_POLLS = 3;
    const DRAWER_EXPORT_TIMEOUT_MS = 16 * 60 * 1000;

    function loadCompiledImage(src) {
        return new Promise((resolve, reject) => {
            const img = new Image();
            img.onload = () => resolve(img);
            img.onerror = (err) => reject(err);
            img.src = src;
        });
    }

    function compressCompiledImage(img, quality = 1, maxWidth = 2480) {
        const canvas = document.createElement('canvas');
        let width = img.width;
        let height = img.height;

        if (width > maxWidth) {
            height = Math.round((height * maxWidth) / width);
            width = maxWidth;
        }

        canvas.width = width;
        canvas.height = height;

        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#FFFFFF';
        ctx.fillRect(0, 0, width, height);
        ctx.drawImage(img, 0, 0, width, height);

        const dataUrl = canvas.toDataURL('image/jpeg', quality);
        canvas.width = 0;
        canvas.height = 0;

        return dataUrl;
    }

    async function appendImagePageToPdf(doc, imgData, jsPDF) {
        const imgObj = await loadCompiledImage(imgData);
        const compressedImgData = compressCompiledImage(imgObj, 1);

        const isLandscape = imgObj.width > imgObj.height;
        const orientation = isLandscape ? 'landscape' : 'portrait';
        const pageWidth = isLandscape ? 297 : 210;
        const pageHeight = isLandscape ? 210 : 297;

        if (!doc) {
            doc = new jsPDF({
                orientation: orientation,
                unit: 'mm',
                format: 'a4'
            });
        } else {
            doc.addPage('a4', orientation);
        }

        const imgWidth = pageWidth;
        let imgHeight = (imgObj.height * imgWidth) / imgObj.width;

        if (imgHeight > pageHeight) {
            imgHeight = pageHeight;
        }

        const x = (pageWidth - imgWidth) / 2;
        const y = (pageHeight - imgHeight) / 2;

        doc.addImage(compressedImgData, 'JPEG', x, y, imgWidth, imgHeight, undefined, 'NONE');

        return doc;
    }

    /**
     * Adds an already-encoded JPEG page straight to a jsPDF doc without a
     * second decode/re-encode round trip.
     */
    function appendJpegPageToPdf(doc, imgData, width, height, jsPDF) {
        const isLandscape = width > height;
        const orientation = isLandscape ? 'landscape' : 'portrait';
        const pageWidth = isLandscape ? 297 : 210;
        const pageHeight = isLandscape ? 210 : 297;

        if (!doc) {
            doc = new jsPDF({
                orientation: orientation,
                unit: 'mm',
                format: 'a4'
            });
        } else {
            doc.addPage('a4', orientation);
        }

        const imgWidth = pageWidth;
        let imgHeight = (height * imgWidth) / width;

        if (imgHeight > pageHeight) {
            imgHeight = pageHeight;
        }

        const x = (pageWidth - imgWidth) / 2;
        const y = (pageHeight - imgHeight) / 2;

        doc.addImage(imgData, 'JPEG', x, y, imgWidth, imgHeight, undefined, 'NONE');

        return doc;
    }

    function setCompiledActionButtonsBusy(isBusy, activeAction = null) {
        const downloadBtn = document.getElementById('drawerDownloadCompiledBtn');
        const printBtn = document.getElementById('drawerPrintCompiledBtn');

        [downloadBtn, printBtn].forEach((btn) => {
            if (!btn) return;
            btn.disabled = isBusy;
            btn.style.opacity = isBusy ? '0.65' : '';
            btn.style.pointerEvents = isBusy ? 'none' : '';
        });

        if (downloadBtn) {
            downloadBtn.innerHTML = isBusy && activeAction === DOWNLOAD_ACTION_ENUM.DOWNLOAD
                ? '<i class="ph ph-spinner-gap ph-spin fs-5"></i><span>Compiling...</span>'
                : '<i class="ph ph-download-simple fs-5"></i><span>Download</span>';
        }

        if (printBtn) {
            printBtn.innerHTML = isBusy && activeAction === DOWNLOAD_ACTION_ENUM.PRINT
                ? '<i class="ph ph-spinner-gap ph-spin fs-5"></i><span>Preparing...</span>'
                : '<i class="ph ph-printer fs-5"></i><span>Print</span>';
        }
    }

    let printProgressHideTimer = null;

    function updatePrintProgress(percent, label) {
        const container = document.getElementById('printProgressContainer');
        const labelEl = document.getElementById('printProgressLabel');
        const percentEl = document.getElementById('printProgressPercent');
        const trackEl = document.getElementById('printProgressTrack');
        const fillEl = document.getElementById('printProgressFill');

        if (!container || !fillEl) return;

        const safePercent = Math.max(0, Math.min(100, Number(percent) || 0));
        const roundedPercent = Math.round(safePercent);

        if (labelEl && typeof label === 'string') {
            labelEl.textContent = label;
        }
        if (percentEl) {
            percentEl.textContent = `${roundedPercent}%`;
        }
        if (trackEl) {
            trackEl.setAttribute('aria-valuenow', String(roundedPercent));
        }
        fillEl.style.width = `${safePercent.toFixed(2)}%`;
    }

    function showPrintProgress(initialPercent = 0, initialLabel = 'Extracting selected cards...') {
        if (printProgressHideTimer) {
            clearTimeout(printProgressHideTimer);
            printProgressHideTimer = null;
        }

        const container = document.getElementById('printProgressContainer');
        if (!container) return;

        container.classList.remove('progressBar--error');
        container.hidden = false;
        updatePrintProgress(initialPercent, initialLabel);
        container.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function failPrintProgress(label = 'Error encountered.') {
        if (printProgressHideTimer) {
            clearTimeout(printProgressHideTimer);
            printProgressHideTimer = null;
        }

        const container = document.getElementById('printProgressContainer');
        const labelEl = document.getElementById('printProgressLabel');
        if (!container) return;

        container.hidden = false;
        container.classList.add('progressBar--error');

        if (labelEl && typeof label === 'string') {
            labelEl.textContent = label;
        }
    }

    function hidePrintProgress(delayMs = 0) {
        if (printProgressHideTimer) {
            clearTimeout(printProgressHideTimer);
            printProgressHideTimer = null;
        }

        const resetAndHide = () => {
            const container = document.getElementById('printProgressContainer');
            if (!container) return;
            container.hidden = true;
            container.classList.remove('progressBar--error');
            updatePrintProgress(0, 'Preparing...');
        };

        if (delayMs > 0) {
            printProgressHideTimer = setTimeout(() => {
                printProgressHideTimer = null;
                resetAndHide();
            }, delayMs);
            return;
        }

        resetAndHide();
    }

    async function mergeFiles(urls, onProgress = null) {
        if (!Array.isArray(urls) || urls.length === 0) {
            console.warn('[mergeFiles] No URLs provided to print.');
            return null;
        }

        const jsPDF = window.jspdf?.jsPDF;
        if (!jsPDF) {
            throw new Error('The jsPDF library failed to load.');
        }

        if (typeof window.pdfjsLib !== 'undefined') {
            window.pdfjsLib.GlobalWorkerOptions.workerSrc =
                'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
        }

        let doc = null;
        const MERGE_START_PERCENT = 20;
        const MERGE_TOTAL_PERCENT = 80;
        const perFilePercent = MERGE_TOTAL_PERCENT / urls.length;

        console.log(`[mergeFiles] Merging ${urls.length} file(s) for printing...`);

        for (let fileIdx = 0; fileIdx < urls.length; fileIdx++) {
            const url = urls[fileIdx];
            const fileBasePercent = MERGE_START_PERCENT + (fileIdx * perFilePercent);

            onProgress?.(fileBasePercent, `Merging file ${fileIdx + 1} of ${urls.length}...`);
            console.log(`[mergeFiles] (${fileIdx + 1}/${urls.length}) Fetching: ${url}`);

            const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store' });
            if (!response.ok) {
                throw new Error(`Failed to fetch file (${response.status}): ${url}`);
            }

            const contentType = (response.headers.get('Content-Type') || '').toLowerCase();
            const arrayBuffer = await response.arrayBuffer();
            console.log(
                `[mergeFiles] (${fileIdx + 1}/${urls.length}) Downloaded ${arrayBuffer.byteLength} bytes (${contentType || 'application/pdf'})`
            );

            if (contentType.startsWith('image/')) {
                const imgBlob = new Blob([arrayBuffer], { type: contentType });
                const imgObjectUrl = URL.createObjectURL(imgBlob);
                try {
                    onProgress?.(fileBasePercent, `Merging file ${fileIdx + 1} of ${urls.length} (Page 1/1)...`);
                    doc = await appendImagePageToPdf(doc, imgObjectUrl, jsPDF);
                    onProgress?.(fileBasePercent + perFilePercent, `Merging file ${fileIdx + 1} of ${urls.length} (Page 1/1)...`);
                } finally {
                    URL.revokeObjectURL(imgObjectUrl);
                }
                continue;
            }

            if (!window.pdfjsLib) {
                throw new Error('The PDF.js library failed to load.');
            }

            const pdf = await window.pdfjsLib.getDocument({ data: arrayBuffer }).promise;
            try {
                const totalPages = Math.max(pdf.numPages, 1);
                const perPagePercent = perFilePercent / totalPages;
                console.log(`[mergeFiles] (${fileIdx + 1}/${urls.length}) Rendering ${pdf.numPages} page(s)...`);

                for (let pageNum = 1; pageNum <= pdf.numPages; pageNum++) {
                    const page = await pdf.getPage(pageNum);
                    const viewport = page.getViewport({ scale: 2.0 });

                    const canvas = document.createElement('canvas');
                    const context = canvas.getContext('2d');
                    canvas.height = viewport.height;
                    canvas.width = viewport.width;

                    await page.render({ canvasContext: context, viewport: viewport }).promise;
                    const imgData = canvas.toDataURL('image/jpeg', 0.90);
                    canvas.width = 0;
                    canvas.height = 0;
                    if (typeof page.cleanup === 'function') {
                        page.cleanup();
                    }

                    doc = appendJpegPageToPdf(doc, imgData, viewport.width, viewport.height, jsPDF);

                    const currentPercent = fileBasePercent + (pageNum * perPagePercent);
                    onProgress?.(
                        currentPercent,
                        `Merging file ${fileIdx + 1} of ${urls.length} (Page ${pageNum}/${pdf.numPages})...`
                    );
                    console.log(`[mergeFiles]   -> Added page ${pageNum}/${pdf.numPages}`);
                }
            } finally {
                if (typeof pdf.destroy === 'function') {
                    await pdf.destroy();
                }
            }
        }

        if (!doc) {
            throw new Error('No pages could be compiled into the PDF.');
        }

        const mergedBlob = doc.output('blob');
        doc = null;
        console.log(`[mergeFiles] Compiled singular PDF Blob (${mergedBlob.size} bytes).`);
        onProgress?.(100, 'Ready to print');

        const blobUrl = URL.createObjectURL(mergedBlob);
        let printIframe = document.getElementById('scholarDrawerPrintIframe');
        if (!printIframe) {
            printIframe = document.createElement('iframe');
            printIframe.id = 'scholarDrawerPrintIframe';
            printIframe.style.display = 'none';
            document.body.appendChild(printIframe);
        }

        if (printIframe.dataset.blobUrl) {
            URL.revokeObjectURL(printIframe.dataset.blobUrl);
        }
        printIframe.dataset.blobUrl = blobUrl;

        printIframe.onload = () => {
            setTimeout(() => {
                printIframe.contentWindow.focus();
                printIframe.contentWindow.print();
                console.log('[mergeFiles] Client-side print dialog triggered.');
            }, 150);
        };
        printIframe.src = blobUrl;

        return mergedBlob;
    }

    async function prepareUrl(action = DOWNLOAD_ACTION_ENUM.DOWNLOAD) {
        const normalizedAction = String(action || '').toUpperCase();
        if (!Object.values(DOWNLOAD_ACTION_ENUM).includes(normalizedAction)) {
            console.error(`[prepareUrl] Invalid action "${action}". Expected "PRINT" or "DOWNLOAD".`);
            return;
        }

        const isPrintAction = normalizedAction === DOWNLOAD_ACTION_ENUM.PRINT;
        if (isPrintAction) {
            showPrintProgress(0, 'Extracting selected cards...');
        }

        const allFolderLabel = document.querySelector('#download-all-folder > label');
        const infoFolderLabel = document.querySelector('#download-information-folder > label');

        const allSelected = allFolderLabel?.classList.contains('year-folder-header--selected') ?? false;
        const includeInformation = infoFolderLabel?.classList.contains('year-folder-header--selected') ?? false;

        const fileIndices = {
            folder_name: [],
            index: [],
        };

        const cardSelector = allSelected
            ? '.scholar-drawer__download_scholars .download-doc-card'
            : '.scholar-drawer__download_scholars .download-doc-card--selected';

        const selectedCards = document.querySelectorAll(cardSelector);
        selectedCards.forEach((card) => {
            const folderName = card.getAttribute('data-folder-name');
            const rawIndex = card.getAttribute('data-file-index');
            const parsedIndex = Number(rawIndex);

            if (folderName !== null && rawIndex !== null && !Number.isNaN(parsedIndex)) {
                fileIndices.folder_name.push(folderName);
                fileIndices.index.push(parsedIndex);
            }
        });

        if (!allSelected && !includeInformation && fileIndices.folder_name.length === 0) {
            if (isPrintAction) {
                hidePrintProgress();
            }
            Swal.fire({
                title: 'No Files Selected',
                text: 'You cannot download or print an empty file silly! \n\n Please pick "Select All Documents", "Information Sheet", or at least one document first.',
                icon: 'info',
                confirmButtonText: 'Okay',
            });
            return;
        }

        if (isPrintAction) {
            updatePrintProgress(10, 'Getting download URLs...');
        }

        console.log(fileIndices);

        if (normalizedAction === DOWNLOAD_ACTION_ENUM.DOWNLOAD) {
            setCompiledActionButtonsBusy(true, normalizedAction);

            const exportId = crypto.randomUUID();
            const userId = @json(auth()->id());
            const channelName = `scholar-exports.${userId}.${exportId}`;
            const echo = window.Echo;

            let settled = false;
            let pollTimer = null;
            let silenceTimer = null;
            let overallTimer = null;
            let pollInFlight = false;
            let missingPolls = 0;
            let processingStartedAt = null;

            showPrintProgress(0, 'Compiling documents to download...');

            const clearExportTimers = () => {
                if (pollTimer) {
                    clearTimeout(pollTimer);
                    pollTimer = null;
                }
                if (silenceTimer) {
                    clearTimeout(silenceTimer);
                    silenceTimer = null;
                }
                if (overallTimer) {
                    clearTimeout(overallTimer);
                    overallTimer = null;
                }
            };

            const leaveExportChannel = () => {
                if (!echo) return;
                try {
                    echo.leave(channelName);
                } catch (error) {
                    console.warn('[ScholarDrawer] Failed to leave Echo channel:', error);
                }
            };

            const triggerDownload = (downloadUrl) => {
                // Trigger native browser download from the signed streaming route
                const downloadLink = document.createElement('a');
                downloadLink.href = downloadUrl;
                downloadLink.style.display = 'none';
                document.body.appendChild(downloadLink);
                downloadLink.click();
                downloadLink.remove();
            };

            const settleExport = (outcome) => {
                if (settled) return;

                settled = true;
                clearExportTimers();
                leaveExportChannel();

                if (outcome.type === 'ready') {
                    updatePrintProgress(100, outcome.label || 'Download ready!');
                    triggerDownload(outcome.downloadUrl);
                    $wire.writeAudit('downloaded', fileIndices, includeInformation, allSelected);
                    setTimeout(() => hidePrintProgress(), 1200);
                    return;
                }

                failPrintProgress('Error encountered.');
                Swal.fire({
                    title: 'Download Failed',
                    text: outcome.message || 'An error occurred while creating the ZIP archive.',
                    icon: 'error',
                    confirmButtonText: 'Close',
                });
            };

            const pollOnce = async () => {
                if (settled || pollInFlight) return;
                pollInFlight = true;

                try {
                    const status = await $wire.getExportStatus(exportId);
                    if (settled) return;

                    const state = status && typeof status === 'object' ? status : { status: 'missing' };

                    if (state.status === 'ready') {
                        if (!state.download_url) {
                            settleExport({ type: 'failed', message: 'Export finished but no download URL was returned.' });
                            return;
                        }
                        settleExport({ type: 'ready', downloadUrl: state.download_url, label: state.label });
                        return;
                    }

                    if (state.status === 'failed') {
                        settleExport({
                            type: 'failed',
                            message: state.error || state.label || 'Export Failed.',
                        });
                        return;
                    }

                    if (state.status === 'missing') {
                        missingPolls += 1;
                        if (missingPolls >= DRAWER_MAX_MISSING_STATUS_POLLS) {
                            settleExport({
                                type: 'failed',
                                message: 'Export status could not be found — the export may have failed to start.',
                            });
                        }
                        return;
                    }

                    missingPolls = 0;

                    if (typeof state.percent === 'number') {
                        const shownPercent = state.status === 'queued' ? Math.max(state.percent, 2) : state.percent;
                        updatePrintProgress(shownPercent, state.label || 'Compiling documents to download...');
                    }

                    if (state.status === 'processing') {
                        const now = Date.now();
                        if (processingStartedAt === null) {
                            processingStartedAt = now;
                        }
                        if (now - processingStartedAt >= DRAWER_EXPORT_TIMEOUT_MS) {
                            settleExport({
                                type: 'failed',
                                message: 'The export timed out while processing. Please try again.',
                            });
                        }
                    }
                } catch (error) {
                    // One failed poll is not fatal; the next tick will retry.
                    console.warn('[ScholarDrawer] Export status poll failed:', error);
                } finally {
                    pollInFlight = false;
                    if (!settled) {
                        pollTimer = setTimeout(pollOnce, DRAWER_STATUS_POLL_INTERVAL_MS);
                    }
                }
            };

            const beginPolling = () => {
                if (settled || pollTimer) return;

                if (silenceTimer) {
                    clearTimeout(silenceTimer);
                    silenceTimer = null;
                }

                pollTimer = setTimeout(pollOnce, 0);
            };

            const resetSilenceCountdown = () => {
                if (settled || pollTimer) return;

                if (silenceTimer) {
                    clearTimeout(silenceTimer);
                }

                silenceTimer = setTimeout(() => {
                    silenceTimer = null;
                    beginPolling();
                }, DRAWER_REALTIME_SILENCE_TIMEOUT_MS);
            };

            const subscribeToRealtime = () => {
                if (!echo) return false;

                try {
                    const channel = echo.private(channelName);
                    channel.listen('.export.progress', (state) => {
                        if (settled || !state) return;

                        resetSilenceCountdown();
                        updatePrintProgress(state.percent, state.label);

                        if (state.status === 'ready') {
                            if (state.download_url) {
                                settleExport({ type: 'ready', downloadUrl: state.download_url, label: state.label });
                            } else {
                                settleExport({ type: 'failed', message: 'Export finished but no download URL was returned.' });
                            }
                        } else if (state.status === 'failed') {
                            settleExport({
                                type: 'failed',
                                message: state.error || state.label || 'Export Failed.',
                            });
                        }
                    });

                    if (typeof channel.error === 'function') {
                        channel.error((error) => {
                            console.warn('[ScholarDrawer] Realtime channel unavailable; switching to status polling.', error);
                            beginPolling();
                        });
                    }

                    return true;
                } catch (error) {
                    console.warn('[ScholarDrawer] Could not subscribe to realtime channel; switching to status polling.', error);
                    return false;
                }
            };

            try {
                if (subscribeToRealtime()) {
                    resetSilenceCountdown();
                } else {
                    beginPolling();
                }

                // Last-resort ceiling even if every request stalls.
                overallTimer = setTimeout(() => {
                    settleExport({
                        type: 'failed',
                        message: 'The export timed out while waiting for the server. Please try again.',
                    });
                }, DRAWER_EXPORT_TIMEOUT_MS);

                const result = await $wire.downloadScholar(exportId, fileIndices, includeInformation, allSelected);

                // Echo or the status poll may have already delivered/failed it.
                if (settled) return;

                if (result?.error) {
                    settleExport({ type: 'failed', message: result.error });
                    return;
                }

                if (!result?.download_url) {
                    settleExport({ type: 'failed', message: 'Failed to generate a signed download URL.' });
                    return;
                }

                settleExport({ type: 'ready', downloadUrl: result.download_url, label: 'Download ready!' });
            } catch (error) {
                if (settled) return;
                console.error('[prepareUrl] ZIP download failed:', error);
                settleExport({
                    type: 'failed',
                    message: error?.message || 'An error occurred while creating the ZIP archive.',
                });
            } finally {
                setCompiledActionButtonsBusy(false);
            }
            return;
        }

        console.group(`[prepareUrl] Action: ${normalizedAction}`);
        console.log('Selection summary:', { allSelected, includeInformation, fileIndices });
        console.log('Requesting stream URLs from Livewire ($wire.getDownloadUrls)...');

        setCompiledActionButtonsBusy(true, normalizedAction);

        try {
            const urls = await $wire
                .getDownloadUrls(fileIndices, includeInformation, allSelected)
                .then((resolvedUrls) => {
                    console.log(`[prepareUrl] Received ${resolvedUrls.length} URL(s):`, resolvedUrls);
                    return resolvedUrls;
                });

            if (!urls || urls.length === 0) {
                hidePrintProgress();
                console.warn('[prepareUrl] Server returned 0 downloadable URLs.');
                Swal.fire({
                    title: 'Nothing to Export',
                    text: 'No streamable documents were found for the current selection.',
                    icon: 'warning',
                    confirmButtonText: 'Okay',
                });
                return;
            }

            updatePrintProgress(20, 'Merging files...');

            await mergeFiles(urls, (progressPercent, statusText) => {
                updatePrintProgress(progressPercent, statusText);
            });
            console.log('[prepareUrl] Completed PRINT pipeline successfully.');
            $wire.writeAudit('printed', fileIndices, allSelected, includeInformation);
            hidePrintProgress(5000);
        } catch (error) {
            failPrintProgress('Error encountered.');
            console.error('[prepareUrl] Pipeline failed:', error);
            Swal.fire({
                title: 'Export Failed',
                text: error.message || 'An error occurred while preparing the compiled PDF.',
                icon: 'error',
                confirmButtonText: 'Close',
            });
        } finally {
            setCompiledActionButtonsBusy(false);
            console.groupEnd();
        }
    }

    document.addEventListener('click', async (event) => {
        // Find if the clicked element (or anything inside it) matches our delete button selector
        const deleteButton = event.target.closest('#deleteScholar');

        if (deleteButton) {
            event.preventDefault(); // Stop default button actions
            handleDeleteScholar();
            return;
        }

        const printButton = event.target.closest('#printScholar');
        if (printButton) {
            event.preventDefault();
            handlePrintScholar();
            return;
        }

        const compiledDownloadBtn = event.target.closest('#drawerDownloadCompiledBtn');
        if (compiledDownloadBtn) {
            event.preventDefault();
            prepareUrl(DOWNLOAD_ACTION_ENUM.DOWNLOAD);
            return;
        }

        const compiledPrintBtn = event.target.closest('#drawerPrintCompiledBtn');
        if (compiledPrintBtn) {
            event.preventDefault();
            prepareUrl(DOWNLOAD_ACTION_ENUM.PRINT);
            return;
        }

        const docCard = event.target.closest('.scholar-drawer__download_scholars .download-doc-card');
        if (docCard && !event.target.closest('.download-doc-checkbox')) {
            const folderName = docCard.getAttribute('data-folder-name');
            const rawIndex = docCard.getAttribute('data-file-index');
            if (folderName !== null && rawIndex !== null) {
                toggleFileSelection(folderName, Number(rawIndex));
            }
            return;
        }
    });

    function getDownloadPanelAlpineData() {
        const panel = document.querySelector('.scholar-drawer__download_scholars');
        if (!panel || typeof window.Alpine === 'undefined') return null;
        try {
            return window.Alpine.$data(panel);
        } catch (e) {
            return null;
        }
    }

    function setDocCardState(docDiv, isSelected) {
        if (!docDiv) return;
        docDiv.classList.toggle('download-doc-card--selected', isSelected);
        const checkbox = docDiv.querySelector('.download-doc-checkbox');
        if (checkbox) {
            checkbox.checked = isSelected;
        }
    }

    function setTypeCardState(typeDiv, isSelected) {
        if (!typeDiv) return;
        typeDiv.classList.toggle('border-2', isSelected);
        typeDiv.classList.toggle('border-accent', isSelected);
        typeDiv.classList.toggle('download-type-card--selected', isSelected);
        const typeCheckbox = typeDiv.querySelector('.download-type-checkbox');
        if (typeCheckbox) {
            typeCheckbox.checked = isSelected;
        }
    }

    function syncSelectAllState() {
        const allFolder = document.getElementById('download-all-folder');
        const infoFolder = document.getElementById('download-information-folder');
        const docsFolder = document.getElementById('download-scholar-documents-folder');

        const infoSelected = infoFolder?.querySelector(':scope > label')?.classList.contains('year-folder-header--selected') ?? false;
        const docsSelected = docsFolder?.querySelector(':scope > .year-folder-header')?.classList.contains('year-folder-header--selected') ?? false;

        const allSelected = infoSelected && docsSelected;

        const allLabel = allFolder?.querySelector(':scope > label');
        const allCheckbox = document.getElementById('download-all-checkbox');
        if (allLabel) allLabel.classList.toggle('year-folder-header--selected', allSelected);
        if (allCheckbox) allCheckbox.checked = allSelected;

        const alpineData = getDownloadPanelAlpineData();
        if (alpineData) {
            alpineData.selectInfo = infoSelected;
            alpineData.selectDocs = docsSelected;
            alpineData.selectAll = allSelected;
        }
    }

    function syncScholarlyDocumentsState() {
        const docsFolder = document.getElementById('download-scholar-documents-folder');
        if (!docsFolder) return;

        const typeDivs = Array.from(docsFolder.querySelectorAll('.download-type-card'));
        const docDivs = Array.from(docsFolder.querySelectorAll('.download-doc-card'));

        const allTypesSelected = typeDivs.length > 0 && typeDivs.every(
            (typeDiv) => typeDiv.classList.contains('download-type-card--selected')
        );
        const allDocsSelected = docDivs.length > 0 && docDivs.every(
            (docDiv) => docDiv.classList.contains('download-doc-card--selected')
        );

        const docsSelected = typeDivs.length > 0 ? (allTypesSelected && allDocsSelected) : false;

        const docsHeader = docsFolder.querySelector(':scope > .year-folder-header');
        const docsCheckbox = document.getElementById('download-scholar-documents-checkbox');
        if (docsHeader) docsHeader.classList.toggle('year-folder-header--selected', docsSelected);
        if (docsCheckbox) docsCheckbox.checked = docsSelected;

        const alpineData = getDownloadPanelAlpineData();
        if (alpineData) {
            alpineData.selectDocs = docsSelected;
        }

        syncSelectAllState();
    }

    function syncTypeCardFromDocs(typeDiv) {
        if (!typeDiv) return;
        const docDivs = Array.from(typeDiv.querySelectorAll('.download-doc-card'));
        const allSelected = docDivs.length > 0 && docDivs.every(
            (doc) => doc.classList.contains('download-doc-card--selected')
        );

        setTypeCardState(typeDiv, allSelected);
        syncScholarlyDocumentsState();
    }

    function toggleFileSelection(folderName, fileIndex, explicitSelected = null) {
        const checkbox = document.getElementById(`file_checkbox_${folderName}_${fileIndex}`);
        const docDiv = checkbox
            ? checkbox.closest('.download-doc-card')
            : Array.from(document.querySelectorAll('.scholar-drawer__download_scholars .download-doc-card'))
                .find((el) => el.dataset.folderName === String(folderName) && Number(el.dataset.fileIndex) === Number(fileIndex));

        if (!docDiv) return;

        const shouldSelect = explicitSelected !== null
            ? Boolean(explicitSelected)
            : !docDiv.classList.contains('download-doc-card--selected');

        setDocCardState(docDiv, shouldSelect);

        const typeDiv = docDiv.closest('.download-type-card');
        syncTypeCardFromDocs(typeDiv);
    }

    function toggleFileTypeSelection(folderName, explicitSelected = null, shouldSyncParents = true) {
        const typeDiv = Array.from(document.querySelectorAll('.scholar-drawer__download_scholars .download-type-card'))
            .find((el) => el.dataset.folderName === String(folderName));

        if (!typeDiv) return;

        const shouldSelect = explicitSelected !== null
            ? Boolean(explicitSelected)
            : !typeDiv.classList.contains('download-type-card--selected');

        setTypeCardState(typeDiv, shouldSelect);

        const docDivs = typeDiv.querySelectorAll('.download-doc-card');
        docDivs.forEach((docDiv) => setDocCardState(docDiv, shouldSelect));

        if (shouldSyncParents) {
            syncScholarlyDocumentsState();
        }
    }

    function toggleScholarlyDocumentsSelection(isSelected) {
        const docsFolder = document.getElementById('download-scholar-documents-folder');
        if (!docsFolder) return;

        const shouldSelect = Boolean(isSelected);
        const docsHeader = docsFolder.querySelector(':scope > .year-folder-header');
        const docsCheckbox = document.getElementById('download-scholar-documents-checkbox');

        if (docsHeader) docsHeader.classList.toggle('year-folder-header--selected', shouldSelect);
        if (docsCheckbox) docsCheckbox.checked = shouldSelect;

        const typeDivs = docsFolder.querySelectorAll('.download-type-card');
        typeDivs.forEach((typeDiv) => {
            toggleFileTypeSelection(typeDiv.dataset.folderName, shouldSelect, false);
        });

        const alpineData = getDownloadPanelAlpineData();
        if (alpineData) {
            alpineData.selectDocs = shouldSelect;
        }

        syncSelectAllState();
    }

    function toggleInformationSelection(isSelected) {
        const infoFolder = document.getElementById('download-information-folder');
        if (!infoFolder) return;

        const shouldSelect = Boolean(isSelected);
        const infoLabel = infoFolder.querySelector(':scope > label');
        const infoCheckbox = document.getElementById('download-information-checkbox');

        if (infoLabel) infoLabel.classList.toggle('year-folder-header--selected', shouldSelect);
        if (infoCheckbox) infoCheckbox.checked = shouldSelect;

        const alpineData = getDownloadPanelAlpineData();
        if (alpineData) {
            alpineData.selectInfo = shouldSelect;
        }

        syncSelectAllState();
    }

    function toggleAllSelection(isSelected) {
        const shouldSelect = Boolean(isSelected);
        const allFolder = document.getElementById('download-all-folder');
        const allLabel = allFolder?.querySelector(':scope > label');
        const allCheckbox = document.getElementById('download-all-checkbox');

        if (allLabel) allLabel.classList.toggle('year-folder-header--selected', shouldSelect);
        if (allCheckbox) allCheckbox.checked = shouldSelect;

        toggleInformationSelection(shouldSelect);
        toggleScholarlyDocumentsSelection(shouldSelect);
    }

    window.toggleFileSelection = toggleFileSelection;
    window.toggleFileTypeSelection = toggleFileTypeSelection;
    window.toggleScholarlyDocumentsSelection = toggleScholarlyDocumentsSelection;
    window.toggleInformationSelection = toggleInformationSelection;
    window.toggleAllSelection = toggleAllSelection;

    async function handleDeleteScholar() {
        // 1. Fetch file count asynchronously from your Livewire backend
        let numOfFiles = await $wire.getNumberOfFilesLinkedToScholar();

        // 2. Trigger SweetAlert2
        Swal.fire({
            title: 'Are you sure to delete this scholar?',
            html: 'The scholar has <strong style="color: #e3342f; font-size: 1.2em; text-decoration: underline;">' + numOfFiles + ' files</strong> linked to them. By deleting this scholar, all associated files will also be deleted.',
            icon: 'warning',
            draggable: true,
            showCancelButton: true,
            confirmButtonText: 'Delete Scholar',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#d3342f',
            cancelButtonColor: '#3085d6',
        }).then((result) => {
            if (result.isConfirmed) {
                // 3. Trigger your backend Livewire deletion method
                $wire.deleteScholar();
            }
        });
    }

    async function handlePrintScholar() {
        let hasInfoSheet = await $wire.doesScholarHaveInfoSheet();

        if (!hasInfoSheet) {
            Swal.fire({
                title: 'Printing Scholar',
                html: 'The scholar does not have an Info Sheet. Please upload an Info Sheet before printing.',
                icon: 'warning',
                draggable: true,
                confirmButtonText: 'Okay'
            });
        } else {
            $wire.printScholar();
        }
    }

    // Listen for the success event dispatched from PHP
    window.addEventListener('swal:success', event => {
        // In Livewire v3, event data is passed inside event.detail
        const message = event.detail.message || 'Operation successful!';

        Swal.fire({
            title: 'Success!',
            text: message,
            icon: 'success',
            showConfirmButton: true,
            confirmButtonText: "Close"
        });
    });

    // Listen for the error event dispatched from PHP
    window.addEventListener('swal:error', event => {
        const message = event.detail.message || 'An error occurred!';

        Swal.fire({
            title: 'Error!',
            text: message,
            icon: 'error',
            showConfirmButton: true,
            confirmButtonText: "Close"
        });
    });

    window.addEventListener('open-scholar-drawer', (event) => {
        const scholarId = event.detail?.scholarId;
        if (!scholarId) return;

        const url = new URL(window.location.href);
        url.searchParams.set('open_scholar', scholarId);
        window.history.replaceState({}, '', url);
    });

    window.addEventListener('close-scholar-drawer', () => {
        const url = new URL(window.location.href);
        url.searchParams.delete('open_scholar');
        window.history.replaceState({}, '', url);
    });

    window.addEventListener('highlight-selected-card', (event) => {
        console.log(event);
        const { folderName, index } = event.detail[0];

        const docCard = document.getElementById(`${folderName}_${index}`);
        if (!docCard) return;
        docCard.classList.add('download-doc-card--selected');
    });

    window.addEventListener('document-viewer-closed', () => {
        const highlightedDocs = document.querySelectorAll('.download-doc-card--selected');
        highlightedDocs.forEach((doc) => doc.classList.remove('download-doc-card--selected'));
    })
</script>
@endscript