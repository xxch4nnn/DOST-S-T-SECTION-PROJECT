<!--
FOR THE DEVELOPER:

livewire/scholars/index.blade.php is the STATIC HTML shell for the Scholars
Directory page. It contains no logic: no Blade conditionals or loops and no
inline JavaScript that renders scholar cards. It only provides:

  - The containers and buttons the client-side JS binds to (search box,
    select-all button, batch toolbar, five filter selects, folder stack,
    loading bar, empty/error states). Each open folder gets its own tiny
    scroll sentinel rendered by render.js; no global sentinel lives here.
  - The static markup of the "Export Scholarly Documents" modal (ids are
    looked up by resources/js/scholars/batch-export.js).
  - The scholar drawer / document viewer Livewire components.
  - The CDN script tags (jsPDF, PDF.js) used by the client-side print
    pipeline.

Associated JS files (all loaded from resources/js/app.js):
- resources/js/scholars/index.js         : Page orchestrator (listeners, scrolling).
- resources/js/scholars/data.js          : Livewire requests + in-memory cache.
- resources/js/scholars/render.js        : Builds/updates every DOM element.
- resources/js/scholars/batch-export.js  : Print / download modal pipeline.

Associated PHP:
- app/Livewire/Scholars/Index.php        Server data endpoints.

The root .container carries data-user-id so batch-export.js can build the
private Echo channel name `scholar-exports.{userId}.{exportId}`.
-->

<x-slot name="header">
    <div class="d-flex justify-content-between align-items-center">
        <h2 class="h4 mb-0 fw-semibold">
            {{ __('Scholars Directory') }}
        </h2>
        <a href="{{ route('scholars.create') }}"
            class="btn btn-info text-white px-4 py-2 rounded-pill fw-semibold shadow-sm d-inline-flex align-items-center">
            <i class="ph ph-user-plus me-2 fs-5"></i> Add Scholar
        </a>
    </div>
</x-slot>

<div class="container py-4" data-user-id="{{ auth()->id() }}">
    <div id="scholarsPage" class="scholars-page">

        {{-- Main action bars --}}
        <div class="lockInPlace">
            {{-- Page Header --}}
            <div class="scholars-page__header d-flex justify-content-between align-items-center mb-4">
                <h1>{{ __('Scholars File List') }}</h1>
                <a href="{{ route('scholars.create') }}"
                    class="btn btn-info text-white px-4 py-2 rounded-pill fw-semibold shadow-sm d-inline-flex align-items-center">
                    <i class="ph ph-user-plus me-2 fs-5"></i> Add Scholar
                </a>
            </div>

            {{-- Search & Action Controls --}}
            <div class="scholars-search-row">
                <div class="scholars-search-input-group">
                    <i class="ph ph-magnifying-glass scholars-search-icon"></i>
                    <input id="scholarSearchInput" type="text" autocomplete="off" spellcheck="false"
                        class="scholars-search-input" placeholder="Search Scholar">
                </div>

                <button id="selectAllBtn" data-role="select-all" type="button" class="scholars-select-all-btn">
                    <i id="selectAllIcon" class="ph ph-square"></i>
                </button>
            </div>

            {{-- Batch Selection Toolbar --}}
            <div class="scholars-batch-bar" hidden>
                <button type="button" data-role="deselect-all" class="batch-deselect-btn" title="Deselect All">
                    <i class="ph ph-x"></i>
                </button>
                <span class="batch-count-label"></span>
                <div class="batch-action-icons">
                    <button type="button" data-role="print" class="batch-icon-btn" title="Print Scholar(s)"
                        id="printScholarsBtn"><i class="ph ph-printer"></i></button>
                    <button type="button" data-role="download" class="batch-icon-btn" title="Download Scholar(s)"
                        id="downloadScholarsBtn"><i class="ph ph-download-simple"></i></button>
                    <button type="button" data-role="move" class="batch-icon-btn" title="Move Scholar(s)"
                        id="moveScholarsBtn" hidden><i class="ph ph-file-arrow-up"></i></button>
                    <button type="button" data-role="delete" class="batch-icon-btn" title="Delete Scholar(s)"
                        id="deleteScholarsBtn"><i class="ph ph-trash"></i></button>
                </div>
            </div>

            <div class="scholar-filter-bar">
                <select class="form-select-custom" data-role="scholarship" id="scholarshipSelect"></select>
                <select class="form-select-custom" data-role="type" id="scholarshipTypeSelect"></select>
                <select class="form-select-custom" data-role="clearance" id="clearanceStatusSelect"></select>
                <select class="form-select-custom" data-role="region" id="regionSelect"></select>
                <select class="form-select-custom" data-role="province" id="provinceSelect"></select>
            </div>
        </div>

        {{-- Loading bar shown by render.js while the folder list is being fetched --}}
        <div id="scholarsFoldersLoading" class="scholars-folders-loading" hidden role="status"
            aria-label="Loading scholar folders">
            <div class="scholars-folders-loading__bar"></div>
        </div>

        <div id="yearFoldersStack" class="year-folders-stack" wire:ignore aria-live="polite">

        </div>

        <div id="scholarsEmptyState" class="scholars-empty-state" aria-hidden="true" hidden>

        </div>

        <div id="scholarsInitialError" class="alert alert-danger my-3" hidden role="alert">

        </div>

        {{-- Slide-over Drawer & Lightbox Viewer --}}
        <livewire:dashboard.scholar-drawer />
        <livewire:dashboard.document-viewer />

        {{-- Centered Group Print / Download Modal --}}
        <div id="batchExportModal" class="batch-export-modal" hidden wire:ignore role="dialog" aria-modal="true"
            aria-labelledby="batchExportTitle">
            <div id="batchExportBackdrop" class="batch-export-modal__backdrop"></div>

            <div class="batch-export-modal__card">
                <div class="download-panel__top justify-content-between">
                    <button type="button" id="batchExportBackBtn" class="download-back-btn">
                        <i class="ph ph-caret-left fs-5"></i>
                        <span>Back</span>
                    </button>
                    <button type="button" id="batchExportCloseBtn"
                        class="btn btn-link text-muted p-1 border-0 shadow-none text-decoration-none" title="Close">
                        <i class="ph ph-x fs-5"></i>
                    </button>
                </div>

                <hr class="my-3 text-secondary opacity-25">

                <div class="download-panel__heading mt-1">
                    <h2 class="download-panel__title" id="batchExportTitle">Export Scholarly Documents</h2>
                    <p class="download-panel__subtitle mb-0" id="batchExportSubtitle">0 scholars selected</p>
                </div>

                <div class="batch-export-modal__notice" role="note">
                    <i class="ph ph-warning-circle batch-export-modal__notice-icon"></i>
                    <p class="mb-0">
                        <strong>Disclaimer:</strong> Selected file types may not be available for every selected
                        scholar. If a file type is not available for a scholar, it will automatically be excluded from
                        the export. <br><br>

                        Thus, including the <strong>Information Sheet</strong>, a file present in every scholar, is
                        recommended as a precaution when a scholar's
                        personal and scholarship details are needed.
                    </p>
                </div>

                {{-- Folder-style selection stack (Select All -> Information Sheet -> Scholarly Documents -> File Types)
                --}}
                <div class="year-folders-stack download-folders-stack">
                    {{-- 1. Select All --}}
                    <div class="year-folder-item" id="batchExportAllFolder">
                        <label class="year-folder-header download-folder-header" id="batchExportAllHeader">
                            <div class="year-folder-tab">
                                <input type="checkbox" id="batchExportAllCheckbox" class="year-folder-checkbox">
                                <span class="year-folder-title download-folder-title">Select All Documents</span>
                            </div>
                        </label>
                    </div>

                    {{-- 2. Information Sheet --}}
                    <div class="year-folder-item" id="batchExportInfoFolder">
                        <label class="year-folder-header download-folder-header" id="batchExportInfoHeader">
                            <div class="year-folder-tab">
                                <input type="checkbox" id="batchExportInfoCheckbox" class="year-folder-checkbox">
                                <span class="year-folder-title download-folder-title">Information Sheet</span>
                            </div>
                        </label>
                    </div>

                    {{-- 3. Scholarly Documents (File Types Only) --}}
                    <div class="year-folder-item" id="batchExportDocsFolder">
                        <div class="year-folder-header download-folder-header year-folder-header--expanded"
                            id="batchExportDocsHeader">
                            <div class="year-folder-tab">
                                <input type="checkbox" id="batchExportDocsCheckbox" class="year-folder-checkbox">
                                <span class="year-folder-title download-folder-title">Scholarly Documents</span>
                            </div>
                            <i class="ph ph-caret-right download-folder-chevron download-folder-chevron--open"
                                id="batchExportDocsChevron"></i>
                        </div>

                        <div class="year-folder-body download-folder-body" id="batchExportDocsBody">
                            <div id="batchExportTypesLoading" class="text-center text-muted py-4" hidden>
                                <div class="spinner-border spinner-border-sm text-primary mb-2" role="status"></div>
                                <p class="mb-0 small">Loading available file types...</p>
                            </div>

                            <div id="batchExportTypesEmpty" class="text-center text-muted py-4" hidden>
                                <i class="ph ph-folder-open display-6 mb-2 text-secondary"></i>
                                <p class="mb-0 fs-6">No documents uploaded for the selected scholar(s) yet.</p>
                            </div>

                            <div class="scholars-grid download-types-grid" id="batchExportFileTypesGrid"></div>
                        </div>
                    </div>
                </div>

                <hr class="my-4 text-secondary opacity-25">

                {{-- Single Reactive Action Button (Label & Icon switch between Print and Download) --}}
                <div class="batch-export-modal__actions">
                    <button type="button" id="batchExportActionBtn"
                        class="btn-download-placeholder btn-download-placeholder--primary w-100">
                        <i class="ph ph-download-simple fs-5" id="batchExportActionIcon"></i>
                        <span id="batchExportActionLabel">Download</span>
                    </button>
                </div>

                {{-- Progress Bar UI --}}
                <div class="progressBar mt-3 mb-0" id="batchExportProgressContainer" hidden role="region"
                    aria-live="polite">
                    <div class="progressBar__header">
                        <span class="progressBar__label" id="batchExportProgressLabel">Preparing...</span>
                        <span class="progressBar__percent" id="batchExportProgressPercent">0%</span>
                    </div>
                    <div class="progressBar__track" id="batchExportProgressTrack" role="progressbar" aria-valuemin="0"
                        aria-valuemax="100" aria-valuenow="0">
                        <div class="progressBar__fill" id="batchExportProgressFill" style="width: 0%;"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@assets
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
@endassets