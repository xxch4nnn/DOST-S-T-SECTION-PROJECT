<!-- 
FOR THE DEVELOPER:

files/index.blade.php is a blade file that handles the display of scholar folders
(the folder displaying the year and is a toggable similar to a dropdown), together with 
scholar cards (mini cards that contain the scholars' basic information) nested within the 
scholar folders.

Functions of the file:

- Bladefile
    - HTML rendering of scholar cards

- Javascript
    - Selection of scholars (for batch downloading and moving)
    - Setting up the listeners of the scholars when their html is loaded

Associated files:
- Livewire/Scholars/Index.php: Contains the server logic of querying 
    the scholar information.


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

<div class="container py-4">
    <div class="scholars-page">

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
                    <input wire:model.live.debounce.250ms="search" type="text" class="scholars-search-input"
                        placeholder="Search Scholar">
                </div>

                <button type="button" class="scholars-select-all-btn">
                    <i id="selectAllIcon" class="ph ph-square"></i>
                </button>
            </div>

            {{-- Batch Selection Toolbar --}}
            <div class="scholars-batch-bar" hidden>
                <button type="button" class="batch-deselect-btn" title="Deselect All">
                    <i class="ph ph-x"></i>
                </button>
                <span class="batch-count-label"></span>
                <div class="batch-action-icons">
                    <button type="button" class="batch-icon-btn" title="Print Scholar(s)" id="printScholarsBtn"><i
                            class="ph ph-printer"></i></button>
                    <button type="button" class="batch-icon-btn" title="Download Scholar(s)" id="downloadScholarsBtn"><i
                            class="ph ph-download-simple"></i></button>
                    <button type="button" class="batch-icon-btn" title="Move Scholar(s)" id="moveScholarsBtn" hidden><i
                            class="ph ph-file-arrow-up"></i></button>
                    <button type="button" class="batch-icon-btn" title="Delete Scholar(s)" id="deleteScholarsBtn"><i
                            class="ph ph-trash"></i></button>
                </div>
            </div>

            <div class="scholar-filter-bar">
                <select class="form-select-custom" id="scholarshipSelect"></select>
                <select class="form-select-custom" id="scholarshipTypeSelect"></select>
                <select class="form-select-custom" id="clearanceStatusSelect"></select>
                <select class="form-select-custom" id="regionSelect"></select>
                <select class="form-select-custom" id="provinceSelect"></select>
            </div>
        </div>

        {{-- Year Folders Stack --}}
        <div class="year-folders-stack">
            @foreach($groupedScholars as $year => $scholarsInYear)
                <div class="year-folder-item" x-data="{ open: false }" wire:key="year-folder-{{ $year }}">
                    <div class="year-folder-header" @click="open = ! open" data-year-header="{{ $year }}">
                        <div class="year-folder-tab">
                            <span class="year-folder-title">{{ $year }}</span>
                        </div>

                        <input type="checkbox" class="year-folder-checkbox" data-year-checkbox="{{ $year }}" @click.stop>
                    </div>

                    <div x-show="open" x-cloak class="year-folder-body">
                        @if($scholarsInYear->isEmpty())
                            <div class="text-center text-muted py-4">
                                <i class="ph ph-folder-open display-6 mb-2 text-secondary"></i>
                                <p class="mb-0 fs-6">No scholars found for year {{ $year }}.</p>
                            </div>
                        @else
                            <div class="scholars-grid">
                                @foreach($scholarsInYear as $scholar)
                                    {{--
                                    data-scholar_selected: A boolean to determine if the scholar was selected (similar to how
                                    GDrives folders are selected by single clicking or right clicking on it). When it is true, it
                                    will display the batch action toolbar at the top of the page.

                                    openScholar: Calls on to the scholar-drawer.blade file's openDrawer() function to display the
                                    side panel of the scholar's information.
                                    --}}
                                    <div class="scholar-grid-card" x-data="{scholar_selected : false}"
                                        data-scholar_id={{ $scholar->id }} data-scholar_selected="false"
                                        wire:click="openScholar({{ $scholar->id }})">
                                        <div class="scholar-grid-card__header">
                                            <h3 class="scholar-name">
                                                {{ $scholar->last_name }}, {{ $scholar->first_name }}
                                                {{ $scholar->middle_name ? substr($scholar->middle_name, 0, 1) . '.' : '' }}
                                                {{ $scholar->generational_suffix }}
                                            </h3>
                                            <span
                                                class="badge {{ $scholar->clearance_status_id === 2 ? 'badge-status-cleared' : 'badge-status-not-cleared' }}">{{ $scholar->clearanceStatus?->name ?? 'Not found.' }}</span>
                                        </div>

                                        <div class="scholar-grid-card__spas">
                                            SPAS ID: {{ $scholar->spas_no ? $scholar->spas_no : "—"}}
                                        </div>

                                        <div class="scholar-grid-card__meta-grid">
                                            <div class="scholar-meta-sub">
                                                <label>Scholarship Program</label>
                                                <span>{{ $scholar->scholarship_program ?? 'Not found.' }}</span>
                                            </div>
                                            <div class="scholar-meta-sub">
                                                <label>Scholarship Program Type</label>
                                                <span>{{ $scholar->scholarship_program_type ?? 'Not found.' }}</span>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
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
                        <strong>Disclaimer:</strong> Selected file types may not be available for every selected scholar. If a file type is not available for a scholar, it will automatically be excluded from the export. <br><br>

                        Thus, including the <strong>Information Sheet</strong>, a file present in every scholar, is recommended as a precaution when a scholar's 
                        personal and scholarship details are needed.
                    </p>
                </div>

                {{-- Folder-style selection stack (Select All -> Information Sheet -> Scholarly Documents -> File Types) --}}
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

@script
<script>
    /**
     *  Data requested from the server:
     * return view('livewire.scholars.index', [
            'groupedScholars' => $groupedScholars,
        ])->layout('layouts.app');
     * */

    let hasEventListener = false;
    let groupedScholars = @js($groupedScholars);

    let totalScholarsLoaded = 0;
    let totalScholarsSelected = 0;
    let scholarCardsRendered = document.querySelectorAll('.scholar-grid-card').length;

    // Values that represent variables that are selected.
    let selectedScholars = {};

    // HELPER FUNCTIONS TO HANDLE THE SELECTION LOGIC
    // ==============================================
    function appendScholarId(year, scholarId, willCache = false, updateHTMLElements = true) {
        if (!selectedScholars[year].includes(parseInt(scholarId))) {
            selectedScholars[year].push(parseInt(scholarId));
            if (groupedScholars[year].length === selectedScholars[year].length)
                helpYearSelectedState(year, true);
            if (updateHTMLElements === true)
                updateScholarRelatedHTMLElements(willCache);
            return true;
        } else
            return false;
    }

    function removeScholarId(year, scholarId, willCache, updateHTMLElements) {
        if (selectedScholars[year].includes(parseInt(scholarId))) {
            selectedScholars[year].splice(selectedScholars[year].indexOf(parseInt(scholarId)), 1);
            helpYearSelectedState(year, false);
            updateScholarRelatedHTMLElements(true);
            return true;
        } else
            return false;
    }

    function handleFolderCheckbox(scholarYear) {
        const checkboxElement = document.querySelector(`.year-folder-checkbox[data-year-checkbox="${scholarYear}"]`);

        if (!checkboxElement) {
            console.error("Unable to find the checkbox element. Please refresh the page.", checkboxElement)
            return;
        }

        if (!checkboxElement.checked)
            removeScholarYear(scholarYear);
        else
            appendScholarYear(scholarYear);
    }

    /**
     * Appends all the scholars in the current scholar year.
     */
    function appendScholarYear(scholarYear, willCache = false, willUpdateHTMLElements = true) {
        if (selectedScholars[scholarYear]) {
            // console.log(groupedScholars[scholarYear]);
            for (const [year, scholar] of Object.entries(groupedScholars[scholarYear])) {
                // console.log('Appended another scholar:', scholar.id);
                appendScholarId(scholarYear, scholar.id, false, false);
            }

            // console.log(groupedScholars, `Scholars under the year ${scholarYear}: `, groupedScholars[scholarYear], groupedScholars[scholarYear][0].id);
            if (willUpdateHTMLElements === true)
                updateScholarRelatedHTMLElements(willCache);
            return true;
        } else
            return false;
    }

    /**
     * Removes all the scholars in the current scholar year.
     * Calls the removeScholarYear() helper function for each scholar year.
     */
    function removeScholarYear(scholarYear, willCache = false, willUpdateHTMLElements = true) {
        if (selectedScholars[scholarYear]) {
            selectedScholars[scholarYear] = [];

            if (willUpdateHTMLElements === true)
                updateScholarRelatedHTMLElements(willCache);

            return true;
        } else
            return false;
    }

    /**
     * Selects all the scholars in the current scholar year.
     * Calls the appendScholarYear() helper function for each scholar year.
     */
    function selectAll() {
        for (const [key, value] of Object.entries(groupedScholars))
            appendScholarYear(key, false, false);
        updateScholarRelatedHTMLElements(true);
    }

    function deselectAll() {
        for (const [key, value] of Object.entries(groupedScholars))
            removeScholarYear(key, false, false);
        updateScholarRelatedHTMLElements(true);
    }

    function handleSelectAllBtn() {
        console.log('handling select all button.', areAllScholarsSelected())
        if (areAllScholarsSelected())
            deselectAll();
        else
            selectAll();
    }

    // END OF HELPER FUNCTIONS TO HANDLE THE SELECTION LOGIC

    // ======================================
    //  FUNCTIONS TO UPDATE THE RELATED HTML ELEMENTS WITH SELECTING A SCHOLAR
    // ======================================

    /**
     * Helper function to set the folder to selected or not,
     * Called by the appendScholarId() and appendScholarYear() function to control the frontend look of a folder being selected.
     */
    function helpYearSelectedState(year, isChecked = null) {
        let folderHeader = document.querySelector(`.year-folder-header[data-year-header="${year}"]`);
        // console.log(folderHeader)
        let checkboxElement = folderHeader.querySelector(`.year-folder-checkbox[data-year-checkbox="${year}"]`);
        // console.log(checkboxElement)

        if (!folderHeader || !checkboxElement) {
            console.error('Unable to find the folder element or checkbox.', folderHeader, checkboxElement);
            return;
        }

        if (checkboxElement.checked === undefined || checkboxElement.checked === null)
            checkboxElement.checked = isChecked === true;
        else if (isChecked === null)
            isChecked = !checkboxElement.checked;

        if (isChecked === true) {
            folderHeader.classList.add("year-folder-header--selected");
            checkboxElement.checked = true;
        } else {
            folderHeader.classList.remove("year-folder-header--selected");
            checkboxElement.checked = false;
        }
    }

    function helpAllSelectedState() {
        const selectAllBtn = document.querySelector('.scholars-select-all-btn');
        const selectAllIcon = selectAllBtn.querySelector('#selectAllIcon');

        if (!selectAllBtn || !selectAllIcon) {
            console.error('Unable to find select all button or icon.', selectAllBtn, selectAllIcon);
            return;
        }

        console.log('The checkbox is currently ', areAllScholarsSelected());

        if (areAllScholarsSelected()) {
            selectAllBtn.classList.add('scholars-select-all-btn--checked');
            selectAllBtn.title = 'Deselect All Years';
            selectAllIcon.classList.remove('ph-square');
            selectAllIcon.classList.add('ph-check-square');
        } else {
            selectAllBtn.classList.remove('scholars-select-all-btn--checked');
            selectAllBtn.title = 'Select All Years';
            selectAllIcon.classList.remove('ph-check-square');
            selectAllIcon.classList.add('ph-square');
        }
    }

    function updateScholarBatchBar() {
        const batchBar = document.querySelector('.scholars-batch-bar');
        const batchCountLabel = batchBar.querySelector('.batch-count-label');

        if (!batchBar || !batchCountLabel) {
            console.error('Unable to find scholar batch bar or scholar batch label.', batchBar, batchCountLabel);
            return;
        }

        console.log('Preparing the batch bar.', totalScholarsSelected);

        if (totalScholarsSelected > 1) {
            batchBar.hidden = false;
            batchCountLabel.textContent = `${totalScholarsSelected} scholars selected.`;
        } else if (totalScholarsSelected === 1) {
            batchBar.hidden = false;
            batchCountLabel.textContent = '1 scholar selected.';
        } else if (totalScholarsSelected === 0) {
            batchBar.hidden = true;
            batchCountLabel.textContent = 'No scholars selected.';
        }
    }

    /**
     * Function that will (FINISH THIS)
     */
    function updateScholarRelatedHTMLElements(willCache = false) {
        if (willCache)
            localStorage.setItem('selectedScholars', JSON.stringify(selectedScholars));

        totalScholarsLoaded = totalScholarsSelected = 0;
        for (const [year, scholarIds] of Object.entries(selectedScholars)) {
            totalScholarsSelected += selectedScholars[year].length;
            totalScholarsLoaded += groupedScholars[year].length;

            if (scholarIds?.length === groupedScholars[year].length)
                helpYearSelectedState(year, true);
            else
                helpYearSelectedState(year, false);
        }

        helpAllSelectedState();
        updateScholarBatchBar();
        updateUIOfSelectedScholarCards();
    }

    // ==============================================
    // FUNCTIONS TO HANDLE THE SCHOLAR CARD & YEAR FOLDER
    // ==============================================

    let debounceTimer = null;

    if (!hasEventListener) {
        document.addEventListener('contextmenu', async function (event) {
            event.preventDefault(); // Stop the native browser right-click menu

            const scholar = event.target.closest('.scholar-grid-card');
            const yearFolder = event.target.closest('.year-folder-item');
            if (!scholar) return; // If it's not a scholar card, ignore

            // Gets the information linked to the scholar card selected.
            const scholarId = scholar.getAttribute('data-scholar_id');
            const scholarYear = String(yearFolder.querySelector('.year-folder-title').textContent);
            // console.log(scholarId, scholarYear);

            if (scholar.getAttribute('data-scholar_selected') === 'true') {
                result = removeScholarId(scholarYear, scholarId);
                if (result === false) {
                    console.error(`Unable to remove scholar ID ${scholarId} from the list of ${scholarYear} scholars.`);
                    return;
                }

                scholar.setAttribute('data-scholar_selected', 'false');
                scholar.classList.remove('border-2', 'border-accent');
            } else {
                result = appendScholarId(scholarYear, scholarId, true);
                if (result === false) {
                    console.error(`Error in appending the scholar ID ${scholarId} to the list of ${scholarYear} scholars.`);
                    return;
                }

                scholar.setAttribute('data-scholar_selected', 'true');
                scholar.classList.add('border-2', 'border-accent');
                console.log(selectedScholars);
            }
        });

        // document.addEventListener('onchange', function (event) {
        //     console.log('Test');
        //     updateUIOfSelectedScholarCards();
        // });

        hasEventListener = true;
    } else {
        console.log('Document event listener for the scholar selection already exists.');
    }

    function loadSelectedScholars() {
        // Instantiates the selectedScholarsKey
        for (const [key, value] of Object.entries(groupedScholars)) {
            selectedScholars[key] = [];
        }

        // const cachedSelectedScholars = JSON.parse(localStorage.getItem('selectedScholars'));
        const cachedSelectedScholars = null;

        // Checks if there is an existing cache of selected scholars
        if (cachedSelectedScholars && Object.keys(cachedSelectedScholars).length == Object.keys(groupedScholars).length) {
            for (const [year, scholarIds] of Object.entries(cachedSelectedScholars)) {
                for (const scholarId of scholarIds) {
                    appendScholarId(year, scholarId, false, false);
                }
            }
        } else {
            localStorage.setItem('selectedScholars', JSON.stringify(selectedScholars));
        }

        console.log('Loaded cache of the scholars successfully!');
        console.log("Cached Scholars: \n", localStorage.getItem('selectedScholars'));
    }

    function updateUIOfSelectedScholarCards() {
        // Resets the UI of all loaded scholar grid cards.
        for (const scholarGridCard of document.querySelectorAll(`.scholar-grid-card`)) {
            scholarGridCard.setAttribute('data-scholar_selected', 'false');
            scholarGridCard.classList.remove('border-2', 'border-accent');
        }

        for (const [year, scholarIds] of Object.entries(selectedScholars)) {
            // console.log(`Scholar IDs for the year ${year}: `, scholarIds);

            if (scholarIds.length === 0)
                continue;

            for (const scholarId of scholarIds) {
                const scholarCard = document.querySelector(`.scholar-grid-card[data-scholar_id="${scholarId}"]`);

                if (!scholarCard) {
                    // console.warn(`Unable to find the scholar card for scholar ID ${scholarId}.`);
                    continue;
                }

                scholarCard.setAttribute('data-scholar_selected', 'true');
                scholarCard.classList.add('border-2', 'border-accent');
            }
        }
    }

    /**
     * Initializes the HTML Document Object Model (DOM) event listeners for the scholar selection feature.
     */
    function initializeHTMLListeners() {
        const selectAllButton = document.querySelector('.scholars-select-all-btn');

        if (!selectAllButton)
            console.error('Unable to find the select all button.')
        else {
            selectAllButton.addEventListener('click', function (event) {
                handleSelectAllBtn();
            })
        }

        // Handles the deselect all button found in the batch bar.
        const deselectAllButton = document.querySelector('.batch-deselect-btn')
        if (!deselectAllButton)
            console.error('Unable to find the deselect all button.')
        else {
            deselectAllButton.addEventListener('click', function (event) {
                deselectAll();
            })
        }

        // Method to update the selected cards after opening a folder.
        for (const folderHeader of document.querySelectorAll('.scholars-page > .year-folders-stack .year-folder-header')) {
            folderHeader.addEventListener('click', function (event) {
                let scholarYear = folderHeader.getAttribute('data-year-header')

                // How to add a checker or wait logic that checks if the HTML code was rendered?

                updateScholarRelatedHTMLElements();
                // updateUIOfSelectedScholarCards();
            });
        }

        // Initialize event listeners for all scholar year folders.
        for (const folderCheckbox of document.querySelectorAll('.scholars-page > .year-folders-stack .year-folder-checkbox')) {
            folderCheckbox.addEventListener('click', function (event) {
                event.stopPropagation();
                console.log('Scholar Year Folder Checkbox pressed.')
                const scholarYear = this.getAttribute('data-year-checkbox');
                handleFolderCheckbox(scholarYear);
            })
        }

        const printScholarBtn = document.querySelector('.batch-icon-btn[title="Print Scholar(s)"]');
        if (!printScholarBtn)
            console.error('Unable to find the print button.', printScholarBtn);
        else {
            printScholarBtn.addEventListener('click', function (event) {
                openBatchExportModal(BATCH_EXPORT_MODE.PRINT);
            })
        }

        const downloadScholarBtn = document.querySelector('.batch-icon-btn[title="Download Scholar(s)"]');
        if (!downloadScholarBtn)
            console.error('Unable to find the download button.', downloadScholarBtn);
        else {
            downloadScholarBtn.addEventListener('click', function (event) {
                openBatchExportModal(BATCH_EXPORT_MODE.DOWNLOAD);
            })
        }

        const moveScholarBtn = document.querySelector('.batch-icon-btn[title="Move Scholar(s)"]');
        if (!moveScholarBtn)
            console.error('Unable to find the move button.', moveScholarBtn);
        else {
            moveScholarBtn.addEventListener('click', function (event) {
                $wire.moveScholars(getCompressedScholarsSelected());
            })
        }

        const deleteScholarBtn = document.querySelector('.batch-icon-btn[title="Delete Scholar(s)"]');
        if (!deleteScholarBtn)
            console.error('Unable to find the delete button.', deleteScholarBtn);
        else {
            deleteScholarBtn.addEventListener('click', async function (event) {
                console.log(getCompressedScholarsSelected());

                var scholarArray = getCompressedScholarsSelected();
                var numOfFiles = await $wire.getNumberOfFilesLinkedToScholars(scholarArray);

                // 2. Trigger SweetAlert2
                Swal.fire({
                    title: `Are you sure to delete ${scholarArray.length} ${(scholarArray.length > 1) ? "scholars" : "scholar"}?`,
                    html: 'The ' + ((scholarArray.length > 1) ? "scholars" : "scholar") + ' has <strong style="color: #e3342f; font-size: 1.2em; text-decoration: underline;">' + numOfFiles + ' files</strong> linked to them. By deleting ' + ((scholarArray.length > 1) ? "these scholars" : "this scholar") + ', all associated files will also be deleted.',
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
                        $wire.deleteScholars(getCompressedScholarsSelected());
                    }
                });
            })
        }
    }

    function instantiateElementsAndVariables() {
        initializeHTMLListeners();
        loadSelectedScholars();
        updateScholarRelatedHTMLElements(false);
    }

    document.addEventListener('livewire:init', instantiateElementsAndVariables);
    document.addEventListener('livewire:navigated', instantiateElementsAndVariables);

    // ==============================================
    // FUNCTIONS TO MANIPULATE THE SELECTED SCHOLAR ID GLOBAL ARRAY.
    // ==============================================

    function getCompressedScholarsSelected() {
        var compressedScholarIds = [];
        for (const [scholarYear, scholarIds] of Object.entries(selectedScholars)) {
            for (const scholarId of scholarIds)
                compressedScholarIds.push(scholarId);
        }

        return compressedScholarIds;
    }

    function areAllScholarsSelected() {
        for (const [year, scholars] of Object.entries(groupedScholars)) {
            for (const scholar of scholars) {
                if (!selectedScholars[year].includes(scholar.id))
                    return false;
            }
        }

        return true;
    }

    // ==============================================
    // GROUP PRINT / DOWNLOAD MODAL (UI + PROGRESS BAR)
    // ==============================================
    const BATCH_EXPORT_MODE = Object.freeze({
        PRINT: 'PRINT',
        DOWNLOAD: 'DOWNLOAD',
    });

    const batchExportState = {
        mode: BATCH_EXPORT_MODE.DOWNLOAD,
        scholarIds: [],
        availableTypes: [],
        docsOpen: true,
        isBusy: false,
        hideTimer: null,
        listenersInitialized: false,
    };

    function getBatchExportElements() {
        return {
            modal: document.getElementById('batchExportModal'),
            backdrop: document.getElementById('batchExportBackdrop'),
            backBtn: document.getElementById('batchExportBackBtn'),
            closeBtn: document.getElementById('batchExportCloseBtn'),
            title: document.getElementById('batchExportTitle'),
            subtitle: document.getElementById('batchExportSubtitle'),
            allHeader: document.getElementById('batchExportAllHeader'),
            allCheckbox: document.getElementById('batchExportAllCheckbox'),
            infoHeader: document.getElementById('batchExportInfoHeader'),
            infoCheckbox: document.getElementById('batchExportInfoCheckbox'),
            docsHeader: document.getElementById('batchExportDocsHeader'),
            docsCheckbox: document.getElementById('batchExportDocsCheckbox'),
            docsChevron: document.getElementById('batchExportDocsChevron'),
            docsBody: document.getElementById('batchExportDocsBody'),
            typesLoading: document.getElementById('batchExportTypesLoading'),
            typesEmpty: document.getElementById('batchExportTypesEmpty'),
            typesGrid: document.getElementById('batchExportFileTypesGrid'),
            actionBtn: document.getElementById('batchExportActionBtn'),
            progressContainer: document.getElementById('batchExportProgressContainer'),
            progressLabel: document.getElementById('batchExportProgressLabel'),
            progressPercent: document.getElementById('batchExportProgressPercent'),
            progressTrack: document.getElementById('batchExportProgressTrack'),
            progressFill: document.getElementById('batchExportProgressFill'),
        };
    }

    function updateBatchExportProgress(percent, label) {
        const {
            progressContainer,
            progressLabel,
            progressPercent,
            progressTrack,
            progressFill,
        } = getBatchExportElements();

        if (!progressContainer || !progressFill) return;

        const safePercent = Math.max(0, Math.min(100, Number(percent) || 0));
        const roundedPercent = Math.round(safePercent);

        if (progressLabel && typeof label === 'string') {
            progressLabel.textContent = label;
        }
        if (progressPercent) {
            progressPercent.textContent = `${roundedPercent}%`;
        }
        if (progressTrack) {
            progressTrack.setAttribute('aria-valuenow', String(roundedPercent));
        }
        progressFill.style.width = `${safePercent.toFixed(2)}%`;
    }

    function showBatchExportProgress(initialPercent = 0, initialLabel = 'Preparing...') {
        if (batchExportState.hideTimer) {
            clearTimeout(batchExportState.hideTimer);
            batchExportState.hideTimer = null;
        }

        const { progressContainer } = getBatchExportElements();
        if (!progressContainer) return;

        progressContainer.classList.remove('progressBar--error');
        progressContainer.hidden = false;
        updateBatchExportProgress(initialPercent, initialLabel);
        progressContainer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function failBatchExportProgress(label = 'Error encountered.') {
        if (batchExportState.hideTimer) {
            clearTimeout(batchExportState.hideTimer);
            batchExportState.hideTimer = null;
        }

        const { progressContainer, progressLabel } = getBatchExportElements();
        if (!progressContainer) return;

        progressContainer.hidden = false;
        progressContainer.classList.add('progressBar--error');

        if (progressLabel && typeof label === 'string') {
            progressLabel.textContent = label;
        }
    }

    function hideBatchExportProgress(delayMs = 0) {
        if (batchExportState.hideTimer) {
            clearTimeout(batchExportState.hideTimer);
            batchExportState.hideTimer = null;
        }

        const resetAndHide = () => {
            const { progressContainer } = getBatchExportElements();
            if (!progressContainer) return;
            progressContainer.hidden = true;
            progressContainer.classList.remove('progressBar--error');
            updateBatchExportProgress(0, 'Preparing...');
        };

        if (delayMs > 0) {
            batchExportState.hideTimer = setTimeout(() => {
                batchExportState.hideTimer = null;
                resetAndHide();
            }, delayMs);
            return;
        }

        resetAndHide();
    }

    function setBatchExportButtonBusy(isBusy) {
        batchExportState.isBusy = isBusy;
        const { actionBtn } = getBatchExportElements();
        if (!actionBtn) return;

        actionBtn.disabled = isBusy;
        actionBtn.style.opacity = isBusy ? '0.65' : '';
        actionBtn.style.pointerEvents = isBusy ? 'none' : '';

        if (isBusy) {
            const busyText = batchExportState.mode === BATCH_EXPORT_MODE.PRINT ? 'Preparing...' : 'Compiling...';
            actionBtn.innerHTML = `<i class="ph ph-spinner-gap ph-spin fs-5"></i><span>${busyText}</span>`;
            return;
        }

        if (batchExportState.mode === BATCH_EXPORT_MODE.PRINT) {
            actionBtn.innerHTML = '<i class="ph ph-printer fs-5"></i><span>Print</span>';
        } else {
            actionBtn.innerHTML = '<i class="ph ph-download-simple fs-5"></i><span>Download</span>';
        }
    }

    function setBatchExportDocsOpen(isOpen) {
        batchExportState.docsOpen = isOpen;
        const { docsHeader, docsChevron, docsBody } = getBatchExportElements();

        if (docsBody) docsBody.hidden = !isOpen;
        if (docsHeader) docsHeader.classList.toggle('year-folder-header--expanded', isOpen);
        if (docsChevron) docsChevron.classList.toggle('download-folder-chevron--open', isOpen);
    }

    function syncBatchExportParentCheckboxes() {
        const {
            allHeader,
            allCheckbox,
            infoHeader,
            infoCheckbox,
            docsHeader,
            docsCheckbox,
            typesGrid,
        } = getBatchExportElements();

        const infoSelected = infoCheckbox?.checked ?? false;
        if (infoHeader) infoHeader.classList.toggle('year-folder-header--selected', infoSelected);

        const typeCards = typesGrid ? Array.from(typesGrid.querySelectorAll('.download-type-card')) : [];
        const allTypesSelected = typeCards.length > 0 && typeCards.every(
            (card) => card.classList.contains('download-type-card--selected')
        );

        if (docsCheckbox) docsCheckbox.checked = allTypesSelected;
        if (docsHeader) docsHeader.classList.toggle('year-folder-header--selected', allTypesSelected);

        const allSelected = typeCards.length > 0
            ? (infoSelected && allTypesSelected)
            : infoSelected;

        if (allCheckbox) allCheckbox.checked = allSelected;
        if (allHeader) allHeader.classList.toggle('year-folder-header--selected', allSelected);
    }

    function setBatchExportInformation(shouldSelect) {
        const { infoCheckbox } = getBatchExportElements();
        if (infoCheckbox) infoCheckbox.checked = Boolean(shouldSelect);
        syncBatchExportParentCheckboxes();
    }

    function setBatchExportScholarlyDocs(shouldSelect) {
        const { typesGrid } = getBatchExportElements();
        const select = Boolean(shouldSelect);

        if (typesGrid) {
            typesGrid.querySelectorAll('.download-type-card').forEach((card) => {
                card.classList.toggle('download-type-card--selected', select);
                const checkbox = card.querySelector('.download-type-checkbox');
                if (checkbox) checkbox.checked = select;
            });
        }

        syncBatchExportParentCheckboxes();
    }

    function setBatchExportAll(shouldSelect) {
        const select = Boolean(shouldSelect);
        setBatchExportInformation(select);
        setBatchExportScholarlyDocs(select);
    }

    function renderBatchExportFileTypes(fileTypes) {
        const { typesGrid, typesEmpty } = getBatchExportElements();
        if (!typesGrid || !typesEmpty) return;

        typesGrid.innerHTML = '';
        batchExportState.availableTypes = Array.isArray(fileTypes) ? fileTypes : [];

        if (batchExportState.availableTypes.length === 0) {
            typesEmpty.hidden = false;
            syncBatchExportParentCheckboxes();
            return;
        }

        typesEmpty.hidden = true;

        batchExportState.availableTypes.forEach((typeName) => {
            const card = document.createElement('div');
            card.className = 'scholar-grid-card download-type-card batch-export-type-card';
            card.dataset.fileType = typeName;

            const header = document.createElement('div');
            header.className = 'download-type-card__header';

            const left = document.createElement('div');
            left.className = 'download-type-card__left';

            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.className = 'year-folder-checkbox download-type-checkbox';
            checkbox.dataset.fileType = typeName;
            checkbox.addEventListener('click', (event) => event.stopPropagation());
            checkbox.addEventListener('change', () => {
                card.classList.toggle('download-type-card--selected', checkbox.checked);
                syncBatchExportParentCheckboxes();
            });

            const titleSpan = document.createElement('span');
            titleSpan.className = 'download-type-card__title';
            titleSpan.textContent = typeName;

            left.appendChild(checkbox);
            left.appendChild(titleSpan);
            header.appendChild(left);
            card.appendChild(header);

            card.addEventListener('click', () => {
                const nextState = !card.classList.contains('download-type-card--selected');
                card.classList.toggle('download-type-card--selected', nextState);
                checkbox.checked = nextState;
                syncBatchExportParentCheckboxes();
            });

            typesGrid.appendChild(card);
        });

        syncBatchExportParentCheckboxes();
    }

    function getBatchExportSelectionPayload() {
        const { allCheckbox, infoCheckbox, typesGrid } = getBatchExportElements();
        const selectedFileTypes = typesGrid
            ? Array.from(typesGrid.querySelectorAll('.download-type-card--selected'))
                .map((card) => card.dataset.fileType)
                .filter(Boolean)
            : [];

        return {
            mode: batchExportState.mode,
            scholarIds: [...batchExportState.scholarIds],
            allSelected: allCheckbox?.checked ?? false,
            includeInformation: infoCheckbox?.checked ?? false,
            fileTypes: selectedFileTypes,
        };
    }

    function initBatchExportModalListeners() {
        if (batchExportState.listenersInitialized) return;
        const els = getBatchExportElements();
        if (!els.modal) return;

        els.backBtn?.addEventListener('click', closeBatchExportModal);
        els.closeBtn?.addEventListener('click', closeBatchExportModal);
        els.backdrop?.addEventListener('click', closeBatchExportModal);

        els.allCheckbox?.addEventListener('change', (event) => {
            setBatchExportAll(event.target.checked);
        });

        els.infoCheckbox?.addEventListener('change', (event) => {
            setBatchExportInformation(event.target.checked);
        });

        els.docsHeader?.addEventListener('click', () => {
            setBatchExportDocsOpen(!batchExportState.docsOpen);
        });

        els.docsCheckbox?.addEventListener('click', (event) => event.stopPropagation());
        els.docsCheckbox?.addEventListener('change', (event) => {
            setBatchExportScholarlyDocs(event.target.checked);
        });

        els.actionBtn?.addEventListener('click', handleBatchExportAction);

        document.addEventListener('keydown', (event) => {
            const { modal } = getBatchExportElements();
            if (event.key === 'Escape' && modal && !modal.hidden && !batchExportState.isBusy) {
                closeBatchExportModal();
            }
        });

        batchExportState.listenersInitialized = true;
    }

    async function openBatchExportModal(mode = BATCH_EXPORT_MODE.DOWNLOAD) {
        initBatchExportModalListeners();

        const scholarIds = getCompressedScholarsSelected();
        if (!scholarIds.length) {
            return;
        }

        const {
            modal,
            title,
            subtitle,
            typesLoading,
            typesEmpty,
            typesGrid,
        } = getBatchExportElements();

        if (!modal) return;

        batchExportState.mode = mode === BATCH_EXPORT_MODE.PRINT
            ? BATCH_EXPORT_MODE.PRINT
            : BATCH_EXPORT_MODE.DOWNLOAD;
        batchExportState.scholarIds = scholarIds;

        hideBatchExportProgress();
        setBatchExportButtonBusy(false);
        setBatchExportAll(false);
        setBatchExportDocsOpen(true);

        if (title) {
            title.textContent = batchExportState.mode === BATCH_EXPORT_MODE.PRINT
                ? 'Print Scholarly Documents'
                : 'Download Scholarly Documents';
        }
        if (subtitle) {
            subtitle.textContent = `${scholarIds.length} ${scholarIds.length === 1 ? 'scholar' : 'scholars'} selected`;
        }

        if (typesGrid) typesGrid.innerHTML = '';
        if (typesEmpty) typesEmpty.hidden = true;
        if (typesLoading) typesLoading.hidden = false;

        modal.hidden = false;

        try {
            const fileTypes = await $wire.getAvailableFileTypes(scholarIds);
            renderBatchExportFileTypes(fileTypes);
        } catch (error) {
            console.error('[BatchExport] Failed to load available file types:', error);
            renderBatchExportFileTypes([]);
        } finally {
            if (typesLoading) typesLoading.hidden = true;
        }
    }

    function closeBatchExportModal() {
        if (batchExportState.isBusy) return;
        const { modal } = getBatchExportElements();
        if (!modal) return;

        modal.hidden = true;
        hideBatchExportProgress();
    }

    function loadBatchCompiledImage(src) {
        return new Promise((resolve, reject) => {
            const img = new Image();
            img.onload = () => resolve(img);
            img.onerror = (err) => reject(err);
            img.src = src;
        });
    }

    function compressBatchCompiledImage(img, quality = 1, maxWidth = 2480) {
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

        return canvas.toDataURL('image/jpeg', quality);
    }

    async function appendBatchImagePageToPdf(doc, imgData, jsPDF) {
        const imgObj = await loadBatchCompiledImage(imgData);
        const compressedImgData = compressBatchCompiledImage(imgObj, 1);

        const isLandscape = imgObj.width > imgObj.height;
        const orientation = isLandscape ? 'landscape' : 'portrait';
        const pageWidth = isLandscape ? 297 : 210;
        const pageHeight = isLandscape ? 210 : 297;

        if (!doc) {
            doc = new jsPDF({
                orientation: orientation,
                unit: 'mm',
                format: 'a4',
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

    async function mergeBatchScholarFiles(scholar_files) {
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
        const perScholarPercent = MERGE_TOTAL_PERCENT / scholar_files.length;
        let currentPercent = MERGE_START_PERCENT;

        for (let scholarIdx = 0; scholarIdx < scholar_files.length; scholarIdx++) {
            const scholarEntry = scholar_files[scholarIdx];
            const scholarName = scholarEntry.scholar_name || `Scholar #${scholarEntry.scholar_id}`;
            const fileGroups = scholarEntry.file_groups || {};
            const groupEntries = Object.entries(fileGroups);

            const totalScholarFiles = groupEntries.reduce(
                (sum, [, files]) => sum + (Array.isArray(files) ? files.length : 0),
                0
            );

            if (totalScholarFiles === 0) {
                currentPercent += perScholarPercent;
                updateBatchExportProgress(Math.min(currentPercent, 100), `Skipped ${scholarName} (no files)`);
                continue;
            }

            const perFilePercent = perScholarPercent / totalScholarFiles;

            for (const [groupName, files] of groupEntries) {
                const groupFiles = Array.isArray(files) ? files : [];

                for (const file of groupFiles) {
                    const url = file?.secure_stream_url;
                    if (!url) continue;

                    const response = await fetch(url, { credentials: 'same-origin' });
                    if (!response.ok) {
                        throw new Error(`Failed to fetch file (${response.status}): ${url}`);
                    }

                    const contentType = (response.headers.get('Content-Type') || '').toLowerCase();
                    const arrayBuffer = await response.arrayBuffer();

                    if (contentType.startsWith('image/')) {
                        const imgBlob = new Blob([arrayBuffer], { type: contentType });
                        const imgObjectUrl = URL.createObjectURL(imgBlob);
                        try {
                            doc = await appendBatchImagePageToPdf(doc, imgObjectUrl, jsPDF);
                        } finally {
                            URL.revokeObjectURL(imgObjectUrl);
                        }
                        continue;
                    }

                    if (!window.pdfjsLib) {
                        throw new Error('The PDF.js library failed to load.');
                    }

                    const pdf = await window.pdfjsLib.getDocument({ data: arrayBuffer }).promise;
                    for (let pageNum = 1; pageNum <= pdf.numPages; pageNum++) {
                        const page = await pdf.getPage(pageNum);
                        const viewport = page.getViewport({ scale: 2.0 });

                        const canvas = document.createElement('canvas');
                        const context = canvas.getContext('2d');
                        canvas.height = viewport.height;
                        canvas.width = viewport.width;

                        await page.render({ canvasContext: context, viewport: viewport }).promise;
                        const imgData = canvas.toDataURL('image/jpeg', 0.90);

                        doc = await appendBatchImagePageToPdf(doc, imgData, jsPDF);
                    }
                }

                // Increment progress bar after completing each file group within the scholar
                currentPercent += perFilePercent * groupFiles.length;
                updateBatchExportProgress(
                    Math.min(currentPercent, 100),
                    `Compiled ${groupName} (${scholarName})`
                );
            }
        }

        if (!doc) {
            throw new Error('No pages could be compiled into the PDF.');
        }

        const mergedBlob = doc.output('blob');
        updateBatchExportProgress(100, 'Ready to print');

        const blobUrl = URL.createObjectURL(mergedBlob);
        let printIframe = document.getElementById('batchExportPrintIframe');
        if (!printIframe) {
            printIframe = document.createElement('iframe');
            printIframe.id = 'batchExportPrintIframe';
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
            }, 150);
        };
        printIframe.src = blobUrl;

        return mergedBlob;
    }

    async function handleBatchExportAction() {
        const payload = getBatchExportSelectionPayload();

        if ((!payload.allSelected) && (!payload.includeInformation) && (payload.fileTypes.length === 0)) {
            Swal.fire({
                title: 'No Files Selected',
                text: 'Please pick "Select All Documents", "Information Sheet", or at least one file type first.',
                icon: 'info',
                confirmButtonText: 'Okay',
            });
            return;
        }

        if (payload.mode !== BATCH_EXPORT_MODE.PRINT) {
            const scholarIds = [...payload.scholarIds]
                .map(Number)
                .filter((id) => !Number.isNaN(id) && id > 0);

            const exportId = crypto.randomUUID();
            const userId = @json(auth()->id());
            const channelName = `scholar-exports.${userId}.${exportId}`;

            let resolveFinished;
            let rejectFinished;
            const finished = new Promise((resolve, reject) => {
                resolveFinished = resolve;
                rejectFinished = reject;
            });

            setBatchExportButtonBusy(true);
            showBatchExportProgress(1, 'Queueing export...');

            try {
                // Subscribing to the broadcast channel before starting the zip compilation
                await new Promise((resolve, reject) => {
                    window.Echo.private(channelName)
                        .listen('.export.progress', (state) => {
                            updateBatchExportProgress(state.percent, state.label);

                            if (state.status === 'ready') {
                                window.Echo.leave(channelName);
                                resolveFinished(state);
                            } else if (state.status === 'failed') {
                                window.Echo.leave(channelName);
                                rejectFinished(new Error(
                                    state.error || state.label || "Export Failed."
                                ));
                            }
                        })
                        .subscribed(resolve)
                        .error((err) => reject(err));
                });

                // Start the queue by pinging the server to create a job in Laravel.
                const ack = await $wire.downloadScholars(
                    exportId,
                    scholarIds,
                    payload.fileTypes,
                    payload.includeInformation,
                    payload.allSelected
                );

                if (!ack?.queued) {
                    throw new Error(ack?.error || 'Export job cannot be queued.');
                }

                updateBatchExportProgress(2, "Queued - waiting for a worker.");

                await $wire.writeAudit(
                    'downloaded',
                    scholarIds,
                    payload.fileTypes,
                    payload.includeInformation,
                    payload.allSelected
                );

                const finalState = await finished;
                const downloadUrl = finalState.download_url;

                if (!downloadUrl){
                    throw new Error("Export finished but no download URL was returned.")
                }

                console.log(downloadUrl);

                // Trigger native browser download from the signed streaming route (avoids Livewire AJAX RAM bloat)
                const downloadLink = document.createElement('a');
                downloadLink.href = downloadUrl;
                downloadLink.download = 'Scholar_Information.zip';
                downloadLink.style.display = 'none';
                document.body.appendChild(downloadLink);
                downloadLink.click();
                downloadLink.remove();

                hideBatchExportProgress(1200);
            } catch (error) {
                console.error('[BatchExport] ZIP download failed:', error);
                failBatchExportProgress(error.message || 'Error encountered.');
                Swal.fire({
                    title: 'Download Failed',
                    text: error.message || 'An error occurred while creating the ZIP archive.',
                    icon: 'error',
                    confirmButtonText: 'Close',
                });
                window.Echo.leave(channelName);
            } finally {
                setBatchExportButtonBusy(false);
            }
            return;
        }

        const sortedScholarIds = [...payload.scholarIds]
            .map(Number)
            .filter((id) => !Number.isNaN(id) && id > 0)
            .sort((a, b) => b - a);

        setBatchExportButtonBusy(true);
        showBatchExportProgress(0, 'Querying selected scholar documents...');

        try {
            const scholar_files = await $wire.getBatchScholarFiles(
                sortedScholarIds,
                payload.fileTypes,
                payload.includeInformation,
                payload.allSelected
            );

            if (!Array.isArray(scholar_files) || scholar_files.length === 0) {
                hideBatchExportProgress();
                Swal.fire({
                    title: 'Nothing to Export',
                    text: 'No streamable documents were found for the selected scholars.',
                    icon: 'warning',
                    confirmButtonText: 'Okay',
                });
                return;
            }

            updateBatchExportProgress(20, 'Compiling PDF pages...');
            await mergeBatchScholarFiles(scholar_files);
            await $wire.writeAudit(
                'printed',
                sortedScholarIds,
                payload.fileTypes,
                payload.includeInformation,
                payload.allSelected
            );
            hideBatchExportProgress(2500);
        } catch (error) {
            failBatchExportProgress('Error encountered.');
            console.error('[BatchExport] Print pipeline failed:', error);
            Swal.fire({
                title: 'Export Failed',
                text: error.message || 'An error occurred while preparing the compiled PDF.',
                icon: 'error',
                confirmButtonText: 'Close',
            });
        } finally {
            setBatchExportButtonBusy(false);
        }
    }

    initBatchExportModalListeners();
</script>
@endscript