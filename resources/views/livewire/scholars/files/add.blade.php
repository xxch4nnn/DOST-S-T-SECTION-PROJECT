<div>
    <div class="container-fluid p-4">
        <!-- Success Message -->
        @if (session('success'))
            <div class="alert alert-success alert-dismissible fade show mb-4 border-0 shadow-sm" role="alert"
                style="border-radius: 12px; background-color: #d1e7dd; color: #0f5132;">
                <i class="ph ph-check-circle me-2"></i>
                {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="file-editor-card">
                    <div class="file-editor-header">
                        <a href="{{ $return_url . "?open_scholar=" . $scholar->id }}" class="back-btn"
                            title="Back to previous page" wire:navigate>
                            <i class="ph ph-arrow-left fs-5"></i>
                        </a>
                        <h3>Add Scholar File</h3>
                    </div>

                    <form id="file_upload_form">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group-custom">
                                    <label for="file_type">Document Type <span class="text-danger">*</span></label>
                                    <select wire:model="file_type_id" id="file_type" class="form-select" required>
                                        <option value="-1" disabled selected>Select Document Type</option>
                                        @foreach ($this->fileTypes as $fileType)
                                            <option value="{{ $fileType->id }}">
                                                {{ $fileType->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('file_type_id') <span class="text-danger small">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group-custom">
                                    <label for="file_name">File Name</label>
                                    <input type="text" wire:model="file_name" id="file_name" class="form-control"
                                        placeholder="File.pdf">
                                    @error('file_name') <span class="text-danger small">{{ $message }}</span> @enderror
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group-custom">
                                    <label for="date_issued">Date Issued</label>
                                    <input type="date" wire:model="date_issued" id="date_issued" class="form-control">
                                    @error('date_issued') <span class="text-danger small">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group-custom">
                                    <label for="date_received">Date Received</label>
                                    <input type="date" wire:model="date_received" id="date_received"
                                        class="form-control">
                                    @error('date_received') <span class="text-danger small">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <!-- Error boundary for JS compilation -->
                        @error('compiledPdf')
                            <div class="alert alert-danger p-2 small mt-2">{{ $message }}</div>
                        @enderror

                        <input type="file" id="uploaded_files" multiple accept=".pdf, .jpg, .jpeg, .png"
                            style="display: none;">

                        <!-- Dynamic Metadata (Placeholder for JS generation) -->
                        <div id="dynamic_metadata_container" class="row mb-3" wire:ignore></div>

                        <!-- Drag and Drop Zone -->
                        <div class="file-upload-dropzone position-relative" id="dropzone_files"
                            onclick="document.getElementById('uploaded_files').click()"
                            ondragover="event.preventDefault(); this.style.borderColor='var(--dost-main-blue)';"
                            ondragleave="this.style.borderColor='';" ondrop="__handleDrop(event)">
                            <i class="ph ph-cloud-arrow-up upload-icon"></i>
                            <div class="upload-text">Click or drag files to add more</div>
                            <div class="upload-hint">Supports PDF, JPG, PNG</div>
                        </div>

                        <!-- Added Files List -->
                        <div id="added_files_container" style="display: none;" wire:ignore>
                            <label
                                style="font-weight: 600; font-size: 0.85rem; color: #495057; margin-bottom: 0.5rem; display: block;">Source
                                Files</label>
                            <div id="added_files_list" class="added-files-list"></div>
                        </div>

                        <!-- Preview Grid -->
                        <div class="preview-grid-wrapper" id="preview-grid-wrapper" style="display: none;" wire:ignore>
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div class="preview-grid-title m-0">Document Pages & Sort Order</div>
                                <small class="text-muted"><i class="ph ph-info me-1"></i>Drag to reorder pages. 
                                    Right-Click to zoom</small>
                            </div>
                            <div id="image_preview_container" class="preview-container" wire:ignore></div>
                        </div>

                        <div class="editor-actions">
                            <a href="{{ $return_url . "?open_scholar=" . $scholar->id }}" class="btn-cancel"
                                wire:navigate>Cancel</a>
                            <button type="submit" id="submit_btn" class="btn-compile" disabled wire:ignore>
                                <i class="ph ph-files"></i>
                                <span>Save Edits & Compile PDF</span>
                            </button>
                        </div>
                    </form>

                    <div class="progressBar" id="uploadProgressContainer" hidden wire:ignore role="region"
                        aria-live="polite">
                        <div class="progressBar__header">
                            <span class="progressBar__label" id="uploadProgressLabel">Extracting selected
                                cards...</span>
                            <span class="progressBar__percent" id="uploadProgressPercent">0%</span>
                        </div>
                        <div class="progressBar__track" id="uploadProgressTrack" role="progressbar" aria-valuemin="0"
                            aria-valuemax="100" aria-valuenow="0">
                            <div class="progressBar__fill" id="uploadProgressFill" style="width: 0%;"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Client-Side Single-Page Quick Preview Modal (Right-click on preview-media-container) --}}
    <div id="quickPreviewModal" class="quick-preview-modal" hidden wire:ignore role="dialog" aria-modal="true"
        aria-label="Document Page Preview">
        <div id="quickPreviewBackdrop" class="quick-preview-backdrop"></div>

        <button type="button" id="quickPreviewCloseBtn" class="quick-preview-close-btn" title="Close Preview">
            <i class="ph ph-x fs-2"></i>
        </button>

        {{-- Top Centered Toolbar --}}
        <div class="quick-preview-toolbar">
            <span id="quickPreviewPageDisplay" class="small fw-semibold text-secondary me-1">Page 1 / 1</span>
            <div class="quick-preview-toolbar__divider"></div>

            <div class="quick-preview-toolbar__group">
                <button type="button" id="quickPreviewZoomOutBtn"
                    class="btn btn-link text-dark p-0 border-0 shadow-none me-2" title="Zoom Out (-25%)">
                    <i class="ph ph-minus fs-6"></i>
                </button>
                <span id="quickPreviewZoomDisplay" class="small fw-semibold me-2">100%</span>
                <button type="button" id="quickPreviewZoomInBtn" class="btn btn-link text-dark p-0 border-0 shadow-none"
                    title="Zoom In (+25%)">
                    <i class="ph ph-plus fs-6"></i>
                </button>
            </div>

            <div class="quick-preview-toolbar__divider"></div>

            <button type="button" id="quickPreviewToolbarPrevBtn"
                class="btn btn-link text-dark p-1 border-0 shadow-none" title="Previous Page">
                <i class="ph ph-caret-left fs-5"></i>
            </button>
            <button type="button" id="quickPreviewToolbarNextBtn"
                class="btn btn-link text-dark p-1 border-0 shadow-none" title="Next Page">
                <i class="ph ph-caret-right fs-5"></i>
            </button>
        </div>

        {{-- Far-Left & Far-Right Google Drive Style Chevrons --}}
        <button type="button" id="quickPreviewLeftChevron" class="quick-preview-chevron quick-preview-chevron--left"
            title="Previous Page" hidden>
            <i class="ph ph-caret-left fs-4"></i>
        </button>
        <button type="button" id="quickPreviewRightChevron" class="quick-preview-chevron quick-preview-chevron--right"
            title="Next Page" hidden>
            <i class="ph ph-caret-right fs-4"></i>
        </button>

        {{-- Centered Scrollable Single-Page Image Stage (Scrollbars Hidden) --}}
        <div id="quickPreviewStage" class="quick-preview-stage">
            <div id="quickPreviewPaper" class="quick-preview-paper">
                <img id="quickPreviewImage" src="" alt="Page Preview" draggable="false">
            </div>
        </div>
    </div>

    {{-- Prepares the packages used to split and create of PDFs --}}
    @assets
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.6/Sortable.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    @endassets

    @script
    <script>
        // Use Livewire's script scope to prevent globals leaking
        const fileTypeSelect = document.getElementById('file_type');
        const fileInput = document.getElementById("uploaded_files");
        const metadataContainer = document.getElementById('dynamic_metadata_container');
        const previewContainer = document.getElementById('image_preview_container');
        const previewWrapper = document.getElementById('preview-grid-wrapper');
        const form = document.getElementById('file_upload_form');
        const dropzone = document.getElementById('dropzone_files');
        const submitBtn = document.getElementById('submit_btn');

        let isCompiling = false;

        function initPreviewSortable(attempt = 0) {
            if (!previewContainer) return;

            if (typeof window.Sortable === 'undefined') {
                if (attempt < 20) {
                    setTimeout(() => initPreviewSortable(attempt + 1), 100);
                } else {
                    console.error('SortableJS failed to load.');
                }
                return;
            }

            if (previewContainer._sortableInstance) {
                previewContainer._sortableInstance.destroy();
            }

            previewContainer._sortableInstance = new window.Sortable(previewContainer, {
                draggable: '.preview-card-item',
                filter: '.btn-remove-page',
                preventOnFilter: false,
                animation: 250,
                easing: 'cubic-bezier(0.25, 1, 0.5, 1)',
                ghostClass: 'sortable-ghost',
                chosenClass: 'sortable-chosen',
                forceFallback: true,
                fallbackClass: 'sortable-fallback',
                swapThreshold: 0.65,
                onEnd: updatePreviewNumbers
            });
        }

        initPreviewSortable();

        // if (!dropzone) {
        //     console.error('Dropzone element not found!');
        //     return;
        // } else {
        //     dropzone.addEventListener('ondrop', function (event) {
        //         handleDrop(event);
        //     });
        //     console.log("Dropzone event listener is added!")
        // }


        // Insert the metadata logic
        /**
         * Add a new div for the new metadata fields
         * Get the pre-existing div and prepare to append children to them
         * Load the necessary data following the art style and logic of the edit.blade.php
         * 
         * addEventListener('change', getMetadataFields);
         */
        async function getMetadataFields(selectedTypeId = null) {
            if (!metadataContainer) return;
            metadataContainer.innerHTML = '';

            const fileTypes = @js($this->fileTypes);
            const currentId = selectedTypeId ?? (fileTypeSelect ? fileTypeSelect.value : @js($file_type_id));
            const fileType = fileTypes.find(ft => ft.id == currentId);

            if (!fileType || !fileType['metadata_template']) {
                updateSubmitButtonState();
                return;
            }

            let metadata = fileType['metadata_template'];
            if (typeof metadata === 'string') {
                try { metadata = JSON.parse(metadata); } catch (e) { metadata = []; }
            }

            if (!Array.isArray(metadata)) return;

            const existingMetadata = @js($metadata) || {};

            for (let i = 0; i < metadata.length; i++) {
                const field = metadata[i];
                if (!field || !field.field_name) continue;

                const prefill_data = existingMetadata[field.field_name];

                const wrapper = document.createElement('div');
                wrapper.className = 'col-md-6 form-group-custom';

                const label = document.createElement('label');
                label.htmlFor = 'meta_' + field.field_name;
                label.textContent = field.label || field.field_name;
                if (field.required !== false) {
                    const reqSpan = document.createElement('span');
                    reqSpan.className = 'text-danger ms-1';
                    reqSpan.textContent = '*';
                    label.appendChild(reqSpan);
                }
                wrapper.appendChild(label);

                const inputName = `metadata[${field.field_name}]`;

                if (field.datatype === 'enum' && Array.isArray(field.values)) {
                    const select = document.createElement('select');
                    select.name = inputName;
                    select.id = 'meta_' + field.field_name;
                    select.className = 'form-select';
                    if (field.required !== false) select.required = true;

                    const defaultOpt = document.createElement('option');
                    defaultOpt.value = '';
                    defaultOpt.disabled = true;
                    if (prefill_data == null || prefill_data === '') {
                        defaultOpt.selected = true;
                    }
                    defaultOpt.textContent = `Select ${field.label || 'option'}`;
                    select.appendChild(defaultOpt);

                    field.values.forEach(val => {
                        const opt = document.createElement('option');
                        opt.value = val;
                        opt.textContent = val;
                        if (prefill_data != null && String(val) === String(prefill_data)) {
                            opt.selected = true;
                        }
                        select.appendChild(opt);
                    });
                    wrapper.appendChild(select);
                } else if (field.foreign_key) {
                    const select = document.createElement('select');
                    select.name = inputName;
                    select.id = 'meta_' + field.field_name;
                    select.className = 'form-select';
                    if (field.required !== false) select.required = true;

                    const loadingOpt = document.createElement('option');
                    loadingOpt.value = "";
                    loadingOpt.textContent = `Loading ${field.label}...`;
                    select.appendChild(loadingOpt);
                    wrapper.appendChild(select);

                    fetch(`/api/metadata-options/${field.foreign_key}`)
                        .then(response => {
                            if (!response.ok) throw new Error('Network response was not ok');
                            return response.json();
                        })
                        .then(data => {
                            select.innerHTML = '';
                            const defaultOpt = document.createElement('option');
                            defaultOpt.value = '';
                            defaultOpt.disabled = true;
                            if (prefill_data == null || prefill_data === '') {
                                defaultOpt.selected = true;
                            }
                            defaultOpt.textContent = `Select ${field.label || 'option'}`;
                            select.appendChild(defaultOpt);

                            data.forEach(item => {
                                const opt = document.createElement('option');
                                opt.value = item.id;
                                opt.textContent = item.name || `ID: ${item.id}`;
                                if (prefill_data != null && item.id == prefill_data) {
                                    opt.selected = true;
                                }
                                select.appendChild(opt);
                            });
                            updateSubmitButtonState();
                        })
                        .catch(error => {
                            console.error('Error fetching foreign key data:', error);
                            select.innerHTML = '<option value="" disabled>Error loading options</option>';
                            updateSubmitButtonState();
                        });
                } else {
                    const input = document.createElement('input');
                    input.name = inputName;
                    input.id = 'meta_' + field.field_name;
                    input.className = 'form-control';
                    if (field.required !== false) input.required = true;
                    input.placeholder = `Enter ${field.label || field.field_name}`;

                    if (field.datatype === 'int' || field.datatype === 'integer' || field.datatype === 'number') {
                        input.type = 'number';
                    } else if (field.datatype === 'date') {
                        input.type = 'date';
                    } else {
                        input.type = 'text';
                    }
                    input.value = prefill_data ?? '';
                    wrapper.appendChild(input);
                }

                metadataContainer.appendChild(wrapper);
            }

            updateSubmitButtonState();
        }

        function updateSubmitButtonState() {
            if (!submitBtn || isCompiling) return;

            const hasValidDocumentType = Boolean(
                fileTypeSelect &&
                fileTypeSelect.value !== '' &&
                String(fileTypeSelect.value) !== '-1'
            );

            const hasUploadedFile = Boolean(
                previewContainer &&
                previewContainer.querySelectorAll('.preview-card-item').length > 0
            );

            const requiredMetaControls = metadataContainer
                ? Array.from(metadataContainer.querySelectorAll('input[required], select[required], textarea[required]'))
                : [];

            const hasValidMetadata = requiredMetaControls.every((control) => {
                if (control.disabled) return false;
                const val = String(control.value ?? '').trim();
                return val !== '' && control.checkValidity();
            });

            submitBtn.disabled = !(hasValidDocumentType && hasUploadedFile && hasValidMetadata);
        }

        // Initial render
        getMetadataFields(@js($file_type_id));
        updateSubmitButtonState();

        // Listen for DOM select change
        if (fileTypeSelect) {
            fileTypeSelect.addEventListener('change', function (e) {
                getMetadataFields(e.target.value);
                updateSubmitButtonState();
            });
        }

        // Re-validate whenever dynamic metadata inputs/selects change
        if (metadataContainer) {
            metadataContainer.addEventListener('input', updateSubmitButtonState);
            metadataContainer.addEventListener('change', updateSubmitButtonState);
        }

        // Listen for Livewire property changes
        if (typeof $wire !== 'undefined') {
            $wire.watch('file_type_id', (newVal) => {
                getMetadataFields(newVal);
                updateSubmitButtonState();
            });
        }

        // Prevent default browser behavior on file drop
        window.addEventListener('dragover', function (e) {
            e.preventDefault();
        }, false);

        window.addEventListener('drop', function (e) {
            e.preventDefault();
        }, false);

        // Handling the file and drop box logic
        function handleDrop(event) {
            event.preventDefault();
            event.stopPropagation();

            const dropzone = document.getElementById('dropzone_files');
            if (dropzone) {
                dropzone.style.borderColor = '';
            }

            /**
             * DT: A form of object that stores files
             * dt.files A list of files containing the data, size, modified date, and data type 
             */
            const dt = event.dataTransfer;
            if (!dt || !dt.files || dt.files.length === 0) return;

            processFiles(Array.from(dt.files));
        }
        window.__handleDrop = handleDrop

        // Reads files and renders each page of a PDF or an image to the paper container
        function processFiles(files) {
            if (files.length === 0) return;

            previewWrapper.style.display = 'block';

            files.forEach(file => {
                const fileId = 'file_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
                addFileToListUI(file.name, fileId);

                const reader = new FileReader();
                reader.onerror = function (event) {
                    console.error(`Error reading the uploaded file. File ID: ${fileId}. Error: ${reader.error}`)
                }
                if (file.type.startsWith('image/')) {
                    reader.onload = function (event) {
                        createImageCard(event.target.result, fileId);
                    };
                    reader.readAsDataURL(file);
                } else if (file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf')) {
                    reader.onload = function (event) {
                        segmentAndPreviewPDF(event.target.result, fileId);
                    };
                    reader.readAsArrayBuffer(file);
                }
            });
        }

        fileInput.addEventListener('change', function (e) {
            processFiles(Array.from(e.target.files));
            fileInput.value = ''; // Reset to allow re-upload
        });

        // Adds the file to the added_files_list (div with class) with all its properties to 
        // the source files
        function addFileToListUI(fileName, fileId) {
            const container = document.getElementById('added_files_container');
            const list = document.getElementById('added_files_list');
            container.style.display = 'block';

            const item = document.createElement('div');
            item.className = 'added-file-item';
            item.dataset.fileId = fileId;

            const infoDiv = document.createElement('div');
            infoDiv.className = 'file-info';

            const icon = document.createElement('i');
            icon.className = fileName.endsWith('.pdf') ? 'ph ph-file-pdf' : 'ph ph-image';

            const nameSpan = document.createElement('span');
            nameSpan.textContent = fileName;

            infoDiv.appendChild(icon);
            infoDiv.appendChild(nameSpan);

            const deleteBtn = document.createElement('button');
            deleteBtn.className = 'btn-remove-file';
            deleteBtn.type = 'button';
            deleteBtn.title = 'Remove File';
            deleteBtn.innerHTML = '<i class="ph ph-trash"></i>';

            /**
             * Queries all cards under the same File ID and removes them from the paper container.
             * 
             * This function also serves as a feature to remove files that we're accidentally 
             * uploaded to the website.  
             */
            deleteBtn.onclick = function () {
                item.remove();
                const cards = previewContainer.querySelectorAll(`.preview-card-item[data-file-id="${fileId}"]`);
                cards.forEach(card => card.remove());
                updatePreviewNumbers();
            };

            item.appendChild(infoDiv);
            item.appendChild(deleteBtn);
            list.appendChild(item);
        }

        // Function to generate the card for images in the paper container
        function createImageCard(dataUrl, fileId) {
            const card = document.createElement('div');
            card.className = 'preview-card-item';
            card.dataset.imageSrc = dataUrl;
            card.dataset.fileId = fileId;

            const mediaContainer = document.createElement('div');
            mediaContainer.className = 'preview-media-container';

            const deleteBtn = document.createElement('button');
            deleteBtn.className = 'btn-remove-page';
            deleteBtn.innerHTML = '<i class="ph ph-x"></i>';
            deleteBtn.type = 'button';

            /**
             * Deletes the image from the paper container. Moreover, it tracks the file name present in the
             * current added files list and removes said file from the list if no file of the same file ID
             * is present.
             */
            deleteBtn.onclick = function () {
                card.remove();
                const remaining = previewContainer.querySelectorAll(`.preview-card-item[data-file-id="${fileId}"]`);
                if (remaining.length === 0) {
                    const item = document.querySelector(`.added-file-item[data-file-id="${fileId}"]`);
                    if (item) item.remove();
                }
                updatePreviewNumbers();
            };

            const img = document.createElement('img');
            img.src = dataUrl;
            img.draggable = false;

            mediaContainer.appendChild(deleteBtn);
            mediaContainer.appendChild(img);

            const meta = document.createElement('div');
            meta.className = 'preview-meta';
            const badge = document.createElement('span');
            badge.className = 'page-badge';

            meta.appendChild(badge);

            card.appendChild(mediaContainer);
            card.appendChild(meta);

            previewContainer.appendChild(card);
            updatePreviewNumbers();
        }

        // Function to generate the card for PDFs in the paper container
        async function segmentAndPreviewPDF(pdfArrayBuffer, fileId) {
            if (typeof window.pdfjsLib !== 'undefined') {
                window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
            }

            const pdf = await pdfjsLib.getDocument({ data: pdfArrayBuffer }).promise;
            console.log(pdf);
            previewWrapper.style.display = 'block';

            for (let pageNum = 1; pageNum <= pdf.numPages; pageNum++) {
                const page = await pdf.getPage(pageNum);
                const viewport = page.getViewport({ scale: 2.0 });

                const canvas = document.createElement('canvas');
                const context = canvas.getContext('2d');
                canvas.height = viewport.height;
                canvas.width = viewport.width;

                await page.render({ canvasContext: context, viewport: viewport }).promise;

                const card = document.createElement('div');
                card.className = 'preview-card-item';
                card.dataset.fileId = fileId;

                const mediaContainer = document.createElement('div');
                mediaContainer.className = 'preview-media-container';

                const deleteBtn = document.createElement('button');
                deleteBtn.className = 'btn-remove-page';
                deleteBtn.innerHTML = '<i class="ph ph-x"></i>';
                deleteBtn.type = 'button';

                /**
                 * Deletes the image from the paper container. Moreover, it tracks the file name present in the
                 * current added files list and removes said file from the list if no file of the same file ID
                 * is present.
                 */
                deleteBtn.onclick = function () {
                    card.remove();
                    const remaining = previewContainer.querySelectorAll(`.preview-card-item[data-file-id="${fileId}"]`);
                    if (remaining.length === 0) {
                        const item = document.querySelector(`.added-file-item[data-file-id="${fileId}"]`);
                        if (item) item.remove();
                    }
                    updatePreviewNumbers();
                };

                const img = document.createElement('img');
                img.src = canvas.toDataURL('image/png');
                img.draggable = false;

                mediaContainer.appendChild(deleteBtn);
                mediaContainer.appendChild(img);

                const meta = document.createElement('div');
                meta.className = 'preview-meta';
                const badge = document.createElement('span');
                badge.className = 'page-badge';
                meta.appendChild(badge);

                card.appendChild(mediaContainer);
                card.appendChild(meta);

                previewContainer.appendChild(card);
            }
            updatePreviewNumbers();
        }

        // Updates the page numbers in the paper container and the file list in the side bar
        function updatePreviewNumbers() {
            const cards = previewContainer.querySelectorAll('.preview-card-item');
            const perFileCounts = new Map();

            cards.forEach((card, index) => {
                const fileId = card.dataset.fileId || `__page_${index}`;
                const filePageNum = (perFileCounts.get(fileId) || 0) + 1;
                perFileCounts.set(fileId, filePageNum);
                card.dataset.pageNumber = String(filePageNum);

                const badge = card.querySelector('.page-badge');
                if (badge) {
                    badge.textContent = `Page ${index + 1}`;
                }
            });

            const list = document.getElementById('added_files_list');
            const container = document.getElementById('added_files_container');

            if (list.children.length === 0) {
                container.style.display = 'none';
            }

            if (cards.length === 0) {
                previewWrapper.style.display = 'none';
            } else {
                previewWrapper.style.display = 'block';
            }

            // Sync file name if we have 1 file and the wire:model file_name is empty
            const fileItems = list.querySelectorAll('.added-file-item');
            if (fileItems.length === 1) {
                const nameSpan = fileItems[0].querySelector('span');
                if (nameSpan) {
                    const rawName = nameSpan.textContent;
                    const defaultName = rawName.substring(0, rawName.lastIndexOf('.')) || rawName;
                    const fileNameInput = document.getElementById("file_name");
                    if (fileNameInput && !fileNameInput.value) {
                        $wire.set('file_name', defaultName);
                    }
                }
            }

            updateSubmitButtonState();
        }

        function loadImage(src) {
            return new Promise((resolve, reject) => {
                const img = new Image();
                img.onload = () => resolve(img);
                img.onerror = (err) => reject(err);
                img.src = src;
            });
        }

        function compressImage(img, quality = 0.95, maxWidth = 2480) {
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

        // Client-side Quick Preview Modal state & helpers
        const quickPreviewState = {
            fileId: null,
            currentPage: 1,
            totalPages: 1,
            zoom: 100,
        };

        function getQuickPreviewElements() {
            return {
                modal: document.getElementById('quickPreviewModal'),
                stage: document.getElementById('quickPreviewStage'),
                paper: document.getElementById('quickPreviewPaper'),
                image: document.getElementById('quickPreviewImage'),
                pageDisplay: document.getElementById('quickPreviewPageDisplay'),
                zoomDisplay: document.getElementById('quickPreviewZoomDisplay'),
                zoomOutBtn: document.getElementById('quickPreviewZoomOutBtn'),
                zoomInBtn: document.getElementById('quickPreviewZoomInBtn'),
                toolbarPrevBtn: document.getElementById('quickPreviewToolbarPrevBtn'),
                toolbarNextBtn: document.getElementById('quickPreviewToolbarNextBtn'),
                leftChevron: document.getElementById('quickPreviewLeftChevron'),
                rightChevron: document.getElementById('quickPreviewRightChevron'),
                closeBtn: document.getElementById('quickPreviewCloseBtn'),
                backdrop: document.getElementById('quickPreviewBackdrop'),
            };
        }

        function applyQuickPreviewZoom() {
            const { image, zoomDisplay, zoomOutBtn, zoomInBtn } = getQuickPreviewElements();
            if (image && image.naturalWidth && image.naturalHeight) {
                const availW = Math.max(240, window.innerWidth - 192);
                const availH = Math.max(240, window.innerHeight - 120);
                const fitScale = Math.min(availW / image.naturalWidth, availH / image.naturalHeight);
                const zoomScale = quickPreviewState.zoom / 100;

                image.style.width = `${Math.round(image.naturalWidth * fitScale * zoomScale)}px`;
                image.style.height = `${Math.round(image.naturalHeight * fitScale * zoomScale)}px`;
            }
            if (zoomDisplay) {
                zoomDisplay.textContent = `${quickPreviewState.zoom}%`;
            }
            if (zoomOutBtn) {
                zoomOutBtn.disabled = quickPreviewState.zoom <= 50;
            }
            if (zoomInBtn) {
                zoomInBtn.disabled = quickPreviewState.zoom >= 300;
            }
        }

        function renderQuickPreviewPage(fileId, pageNumber) {
            if (!previewContainer || !fileId) return false;

            const fileCards = previewContainer.querySelectorAll(`.preview-card-item[data-file-id="${fileId}"]`);
            if (!fileCards.length) return false;

            const totalPages = fileCards.length;
            const targetPage = Math.max(1, Math.min(totalPages, Number(pageNumber) || 1));
            const targetCard = previewContainer.querySelector(
                `.preview-card-item[data-file-id="${fileId}"][data-page-number="${targetPage}"]`
            ) || fileCards[targetPage - 1];

            if (!targetCard) return false;

            const cardImg = targetCard.querySelector('img');
            const cardCanvas = targetCard.querySelector('canvas');
            const pageSrc = cardImg?.src || targetCard.dataset.imageSrc || (cardCanvas ? cardCanvas.toDataURL('image/png') : '');
            if (!pageSrc) return false;

            quickPreviewState.fileId = fileId;
            quickPreviewState.currentPage = targetPage;
            quickPreviewState.totalPages = totalPages;

            const {
                stage,
                image,
                pageDisplay,
                toolbarPrevBtn,
                toolbarNextBtn,
                leftChevron,
                rightChevron,
            } = getQuickPreviewElements();

            if (image) {
                image.onload = () => {
                    applyQuickPreviewZoom();
                    if (stage) {
                        stage.scrollTop = 0;
                        stage.scrollLeft = 0;
                    }
                };
                image.src = pageSrc;
                image.alt = `Page ${targetPage} of ${totalPages}`;
                if (image.complete && image.naturalWidth) {
                    applyQuickPreviewZoom();
                }
            }
            if (pageDisplay) {
                pageDisplay.textContent = `Page ${targetPage} / ${totalPages}`;
            }

            const hasMultiplePages = totalPages > 1;
            const isFirst = targetPage <= 1;
            const isLast = targetPage >= totalPages;

            if (toolbarPrevBtn) toolbarPrevBtn.disabled = isFirst;
            if (toolbarNextBtn) toolbarNextBtn.disabled = isLast;

            if (leftChevron) {
                leftChevron.hidden = !hasMultiplePages;
                leftChevron.disabled = isFirst;
            }
            if (rightChevron) {
                rightChevron.hidden = !hasMultiplePages;
                rightChevron.disabled = isLast;
            }

            applyQuickPreviewZoom();
            return true;
        }

        function openQuickPreview(fileId, pageNumber = 1) {
            const { modal } = getQuickPreviewElements();
            if (!modal) return;

            quickPreviewState.zoom = 100;
            if (!renderQuickPreviewPage(fileId, pageNumber)) return;

            modal.hidden = false;
        }

        function closeQuickPreview() {
            const { modal, image } = getQuickPreviewElements();
            if (!modal) return;

            modal.hidden = true;
            quickPreviewState.fileId = null;
            if (image) {
                image.src = '';
                image.style.width = '';
                image.style.height = '';
            }
        }

        function goToQuickPreviewPage(delta) {
            if (!quickPreviewState.fileId) return;
            renderQuickPreviewPage(quickPreviewState.fileId, quickPreviewState.currentPage + delta);
        }

        function changeQuickPreviewZoom(delta) {
            const nextZoom = Math.max(50, Math.min(300, quickPreviewState.zoom + delta));
            if (nextZoom === quickPreviewState.zoom) return;
            quickPreviewState.zoom = nextZoom;
            applyQuickPreviewZoom();
        }

        if (previewContainer) {
            previewContainer.addEventListener('contextmenu', function (event) {
                const mediaContainer = event.target.closest('.preview-media-container');
                if (!mediaContainer || event.target.closest('.btn-remove-page')) return;

                event.preventDefault();

                const card = mediaContainer.closest('.preview-card-item');
                if (!card) return;

                const fileId = card.dataset.fileId;
                const pageNumber = Number(card.dataset.pageNumber) || 1;
                openQuickPreview(fileId, pageNumber);
            });
        }

        const qpElements = getQuickPreviewElements();
        qpElements.closeBtn?.addEventListener('click', closeQuickPreview);
        qpElements.backdrop?.addEventListener('click', closeQuickPreview);
        qpElements.stage?.addEventListener('click', function (event) {
            if (event.target === qpElements.stage || event.target === qpElements.paper) {
                closeQuickPreview();
            }
        });
        qpElements.zoomInBtn?.addEventListener('click', () => changeQuickPreviewZoom(25));
        qpElements.zoomOutBtn?.addEventListener('click', () => changeQuickPreviewZoom(-25));
        qpElements.toolbarPrevBtn?.addEventListener('click', () => goToQuickPreviewPage(-1));
        qpElements.toolbarNextBtn?.addEventListener('click', () => goToQuickPreviewPage(1));
        qpElements.leftChevron?.addEventListener('click', () => goToQuickPreviewPage(-1));
        qpElements.rightChevron?.addEventListener('click', () => goToQuickPreviewPage(1));

        window.addEventListener('resize', () => {
            const { modal } = getQuickPreviewElements();
            if (modal && !modal.hidden) {
                applyQuickPreviewZoom();
            }
        });

        document.addEventListener('keydown', function (event) {
            const { modal } = getQuickPreviewElements();
            if (!modal || modal.hidden) return;

            if (event.key === 'Escape') {
                closeQuickPreview();
            } else if (event.key === 'ArrowLeft') {
                goToQuickPreviewPage(-1);
            } else if (event.key === 'ArrowRight') {
                goToQuickPreviewPage(1);
            }
        });

        function updateUploadProgress(percent, label) {
            const container = document.getElementById('uploadProgressContainer');
            const labelEl = document.getElementById('uploadProgressLabel');
            const percentEl = document.getElementById('uploadProgressPercent');
            const trackEl = document.getElementById('uploadProgressTrack');
            const fillEl = document.getElementById('uploadProgressFill');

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

        function showUploadProgress(initialPercent = 0, initialLabel = 'Extracting selected cards...') {
            const container = document.getElementById('uploadProgressContainer');
            if (!container) return;

            container.classList.remove('progressBar--error');
            container.hidden = false;
            updateUploadProgress(initialPercent, initialLabel);
            container.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }

        function failUploadProgress(label = 'Error encountered.') {
            const container = document.getElementById('uploadProgressContainer');
            const labelEl = document.getElementById('uploadProgressLabel');
            if (!container) return;

            container.hidden = false;
            container.classList.add('progressBar--error');

            if (labelEl && typeof label === 'string') {
                labelEl.textContent = label;
            }
        }

        function hideUploadProgress() {
            const container = document.getElementById('uploadProgressContainer');
            if (!container) return;

            container.hidden = true;
            container.classList.remove('progressBar--error');
            updateUploadProgress(0, 'Extracting selected cards...');
        }

        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            if (isCompiling) return;

            showUploadProgress(0, 'Extracting selected cards...');

            const cards = previewContainer.querySelectorAll('.preview-card-item');

            // Function to gather metadata inputs from DOM
            const getMetadataFromDOM = () => {
                const metadataObj = {};
                if (metadataContainer) {
                    const metaInputs = metadataContainer.querySelectorAll('[name^="metadata["]');
                    metaInputs.forEach(input => {
                        const match = input.name.match(/^metadata\[(.+)\]$/);
                        if (match && match[1]) {
                            metadataObj[match[1]] = input.value;
                        }
                    });
                }
                return metadataObj;
            };

            if (cards.length === 0) {
                hideUploadProgress();
                alert("A document must contain at least one page or file. Please add a file before saving.");
                return;
            }

            // Group selected page cards by source file so 90% is split across files, then pages per file
            const filePageCounts = new Map();
            cards.forEach((card, idx) => {
                const fileId = card.dataset.fileId || `__page_${idx}`;
                filePageCounts.set(fileId, (filePageCounts.get(fileId) || 0) + 1);
            });

            const totalFiles = Math.max(filePageCounts.size, 1);
            const perFilePercent = 90 / totalFiles;
            const fileSeenCounts = new Map();
            let currentPercent = 10;

            updateUploadProgress(currentPercent, 'Merging files...');

            isCompiling = true;
            const originalBtnHtml = submitBtn.innerHTML;
            submitBtn.innerHTML = '<i class="ph ph-spinner-gap ph-spin"></i><span>Processing...</span>';
            submitBtn.disabled = true;

            try {
                // PDF Compilation
                const { jsPDF } = window.jspdf;
                if (!jsPDF) throw new Error("The jsPDF library failed to load.");

                let doc = null;

                for (let i = 0; i < cards.length; i++) {
                    const card = cards[i];
                    const fileId = card.dataset.fileId || `__page_${i}`;
                    const totalPagesForFile = filePageCounts.get(fileId) || 1;
                    const pageInFile = (fileSeenCounts.get(fileId) || 0) + 1;
                    fileSeenCounts.set(fileId, pageInFile);
                    const perPagePercent = perFilePercent / totalPagesForFile;

                    const fileListItem = document.querySelector(`.added-file-item[data-file-id="${fileId}"] span`);
                    const fileLabel = fileListItem ? fileListItem.textContent : `file`;

                    let imgData = '';

                    const canvas = card.querySelector('canvas');
                    const img = card.querySelector('img');

                    if (canvas) { // PDF
                        imgData = canvas.toDataURL('image/jpeg', .90);
                    } else if (img) { //Image
                        imgData = img.src;
                    } else if (card.dataset.imageSrc) { // Accessing an image card just in case it cannot be read via the img.src
                        imgData = card.dataset.imageSrc;
                    }

                    if (!imgData) {
                        currentPercent += perPagePercent;
                        updateUploadProgress(currentPercent, `Merging ${fileLabel} (Page ${pageInFile}/${totalPagesForFile})...`);
                        continue;
                    }

                    const imgObj = await loadImage(imgData);
                    const compressedImgData = compressImage(imgObj, 1);

                    // Image: 99:70 aspect ratio
                    const isLandscape = imgObj.width > imgObj.height;
                    const orientation = isLandscape ? "landscape" : "portrait";
                    const pageWidth = isLandscape ? 297 : 210;
                    const pageHeight = isLandscape ? 210 : 297;

                    if (i === 0) {
                        doc = new jsPDF({
                            orientation: orientation,
                            unit: "mm",
                            format: "a4"
                        });
                    } else {
                        doc.addPage("a4", orientation);
                    }

                    const imgWidth = pageWidth;
                    let imgHeight = (imgObj.height * imgWidth) / imgObj.width;

                    if (imgHeight > pageHeight) {
                        imgHeight = pageHeight;
                    }

                    const x = (pageWidth - imgWidth) / 2;
                    const y = (pageHeight - imgHeight) / 2;

                    doc.addImage(compressedImgData, "JPEG", x, y, imgWidth, imgHeight, undefined, 'NONE');

                    currentPercent += perPagePercent;
                    updateUploadProgress(
                        currentPercent,
                        `Merging ${fileLabel} (Page ${pageInFile}/${totalPagesForFile})...`
                    );
                }

                if (!doc) throw new Error("No pages could be compiled into the PDF.");

                const pdfBlob = doc.output('blob');
                updateUploadProgress(99, 'Uploading & saving PDF to the database...');

                // Creates a destined URL to view the file, debugging whether the PDF is being compiled properly
                // const blobUrl = URL.createObjectURL(pdfBlob);

                // Open compiled PDF blob preview in a new browser tab for inspection
                // window.open(blobUrl, '_blank');

                // Prepares the information linked to the PDF File
                let customName = $wire.get('file_name');
                if (!customName || customName.trim() === '') customName = 'compiled_document';
                const finalName = customName.endsWith('.pdf') ? customName : `${customName}.pdf`;
                $wire.metadata = getMetadataFromDOM();
                $wire.file_name = finalName;

                const pdfFile = new File([pdfBlob], finalName, {
                    type: 'application/pdf',
                    lastModified: Date.now()
                });

                console.log(pdfFile);

                await new Promise((resolve, reject) => {
                    $wire.upload(
                        'compiledPdf',
                        pdfFile,
                        async () => {
                            try {
                                await $wire.saveCompiledPdf(finalName);
                                updateUploadProgress(100, 'Upload complete!');
                                resolve();
                            } catch (err) {
                                reject(err);
                            }
                        },
                        (error) => {
                            reject(error);
                        }
                    );
                });
            } catch (error) {
                console.error(error);
                failUploadProgress('Error encountered.');
                alert('Error compiling PDF: ' + error.message);
                submitBtn.innerHTML = originalBtnHtml;
                isCompiling = false;
                updateSubmitButtonState();
            }
        });
    </script>
    @endscript
</div>