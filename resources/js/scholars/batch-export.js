/**
 * ============================================================================
 * FILE: batch-export.js
 * ============================================================================
 *
 * WHAT THIS FILE IS
 *   Handles everything that happens after the user clicks the batch
 *   "Print" or "Download" button in the scholars batch toolbar:
 *
 *     1. Opens the centered export modal (choose Information Sheet and/or
 *        document file types that exist for the selected scholars).
 *     2. PRINT  -> asks the server for stream URLs, fetches every PDF/image
 *                  in the browser, merges them into one PDF with PDF.js +
 *                  jsPDF, and sends the merged PDF to a hidden print iframe.
 *     3. DOWNLOAD -> subscribes to the private Echo channel
 *                  `scholar-exports.{userId}.{exportId}`, asks the server to
 *                  queue a ZIP export job, listens for progress, and when the
 *                  server says "ready" hands the signed download URL back to
 *                  index.js (which renders the <a> tag via render.js and
 *                  clicks it).
 *
 * FILES THAT DEPEND ON THIS FILE
 *   - resources/js/scholars/index.js  (creates one instance and passes in the
 *                                      ScholarsData instance + a callback that
 *                                      receives the finished download URL)
 *   - resources/js/scholars/data.js   (all server requests go through it)
 *   - resources/js/scholars/render.js (index.js uses RenderScholars.createDownloadLink)
 *   - resources/views/livewire/scholars/index.blade.php  (the modal markup)
 *
 * This file does NOT depend on index.blade.php's JavaScript because the blade
 * now only renders static HTML.
 *
 * @author Waks (@WakenMac) — implemented with OpenCode (AI pair programmer)
 * @created 2026-12-17
 * @updated 2026-12-17
 */

/** The two things the export modal can do. */
const BATCH_EXPORT_MODE = Object.freeze({
    PRINT: 'PRINT',
    DOWNLOAD: 'DOWNLOAD',
});

/** How long the "Download ready!" progress state stays before hiding (ms). */
const HIDE_PROGRESS_DELAY_MS = 1200;

/** Default file name offered by the browser when the ZIP is ready. */
const ZIP_FILE_NAME = 'Scholar_Information.zip';

/** How long without a realtime progress event before polling starts (ms). */
const REALTIME_SILENCE_TIMEOUT_MS = 5000;

/** Delay between status polls once Reverb goes quiet (ms). */
const STATUS_POLL_INTERVAL_MS = 2500;

/** Consecutive "missing" status responses tolerated before giving up. */
const MAX_MISSING_STATUS_POLLS = 3;

/** How long an export may stay queued without a worker starting it (ms). */
const QUEUE_STALL_TIMEOUT_MS = 60000;

/** Hard ceiling for a processing export (job timeout 900s + grace). */
const EXPORT_PROCESSING_TIMEOUT_MS = 16 * 60 * 1000;

export default class BatchExportScholars {
    /**
     * @param {import('./data.js').default} data - The page's ScholarsData instance.
     * @param {(downloadUrl: string, fileName: string) => void} [onDownloadReady] - Called when the ZIP URL is ready.
     */
    constructor(data, onDownloadReady = null) {
        this.data = data;
        this.onDownloadReady = typeof onDownloadReady === 'function' ? onDownloadReady : null;

        /**
         * Registry of every event listener this class attaches.
         * `destroy()` loops through it and removes each one.
         * @type {Array<{target: EventTarget, type: string, handler: EventListener, options: object|undefined}>}
         */
        this.listeners = [];

        /** @type {string|null} Echo channel we are currently subscribed to (to leave it in destroy()). */
        this.activeChannelName = null;

        /** @type {object} Mutable modal state (not cached server data). */
        this.state = {
            mode: BATCH_EXPORT_MODE.DOWNLOAD,
            scholarIds: [],
            availableTypes: [],
            docsOpen: true,
            isBusy: false,
            hideTimer: null,
            pollTimer: null,
            silenceTimer: null,
            abortDownload: null,
        };

        this.elements = this.collectElements();
        this.instantiateListeners();
    }

    // ------------------------------------------------------------------
    // Setup + teardown
    // ------------------------------------------------------------------

    /**
     * Caches references to every static element inside the export modal.
     * The modal is marked `wire:ignore` in the blade, so these nodes never get
     * replaced by Livewire and stay valid for the lifetime of this instance.
     *
     * @returns {Object<string, HTMLElement|null>}
     */
    collectElements() {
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

    /**
     * Stores a listener in the registry after attaching it.
     * @param {EventTarget|null} target
     * @param {string} type - Event name, e.g. 'click'.
     * @param {EventListener} handler - Named handler function.
     * @param {object} [options] - addEventListener options.
     * @returns {void}
     */
    registerListener(target, type, handler, options) {
        if (!target) {
            return;
        }

        target.addEventListener(type, handler, options);
        this.listeners.push({ target, type, handler, options });
    }

    /**
     * Attaches all modal listeners once.
     * Every handler is created as a named constant and registered so that
     * destroy() can remove every single one of them.
     *
     * Dynamic file-type cards are handled with event delegation on the grid
     * so newly rendered cards never need individual listeners.
     *
     * @returns {void}
     */
    instantiateListeners() {
        const {
            modal,
            backdrop,
            backBtn,
            closeBtn,
            allCheckbox,
            infoCheckbox,
            docsHeader,
            docsCheckbox,
            typesGrid,
            actionBtn,
        } = this.elements;

        const onBackClick = () => this.close();
        const onCloseClick = () => this.close();
        const onBackdropClick = () => this.close();

        const onAllChange = (event) => this.setAll(Boolean(event.target.checked));
        const onInfoChange = (event) => this.setInformation(Boolean(event.target.checked));

        const onDocsHeaderClick = () => this.setDocsOpen(!this.state.docsOpen);
        const onDocsCheckboxClick = (event) => event.stopPropagation();
        const onDocsCheckboxChange = (event) => this.setScholarlyDocs(Boolean(event.target.checked));

        const onActionClick = () => this.handleAction();

        const onModalKeydown = (event) => {
            if (event.key !== 'Escape') {
                return;
            }
            if (modal && !modal.hidden && !this.state.isBusy) {
                this.close();
            }
        };

        // Delegated click: toggling a file-type card when the checkbox itself
        // was not the direct click target (the checkbox uses its own change event).
        const onTypesGridClick = (event) => {
            if (event.target.closest('.download-type-checkbox')) {
                return;
            }

            const card = event.target.closest('.download-type-card');
            if (!card || !typesGrid?.contains(card)) {
                return;
            }

            const checkbox = card.querySelector('.download-type-checkbox');
            const nextState = !card.classList.contains('download-type-card--selected');

            card.classList.toggle('download-type-card--selected', nextState);
            if (checkbox) {
                checkbox.checked = nextState;
            }
            this.syncParentCheckboxes();
        };

        // Delegated change: the checkbox inside a file-type card was toggled.
        const onTypesGridChange = (event) => {
            const checkbox = event.target.closest('.download-type-checkbox');
            if (!checkbox) {
                return;
            }

            const card = checkbox.closest('.download-type-card');
            if (card) {
                card.classList.toggle('download-type-card--selected', checkbox.checked);
            }
            this.syncParentCheckboxes();
        };

        this.registerListener(backBtn, 'click', onBackClick);
        this.registerListener(closeBtn, 'click', onCloseClick);
        this.registerListener(backdrop, 'click', onBackdropClick);
        this.registerListener(allCheckbox, 'change', onAllChange);
        this.registerListener(infoCheckbox, 'change', onInfoChange);
        this.registerListener(docsHeader, 'click', onDocsHeaderClick);
        this.registerListener(docsCheckbox, 'click', onDocsCheckboxClick);
        this.registerListener(docsCheckbox, 'change', onDocsCheckboxChange);
        this.registerListener(actionBtn, 'click', onActionClick);
        this.registerListener(document, 'keydown', onModalKeydown);
        this.registerListener(typesGrid, 'click', onTypesGridClick);
        this.registerListener(typesGrid, 'change', onTypesGridChange);
    }

    /**
     * Removes every listener attached by this class, clears timers, and leaves
     * any open Echo channel. Called from ScholarsPage.destroy().
     * @returns {void}
     */
    destroy() {
        for (const { target, type, handler, options } of this.listeners) {
            target.removeEventListener(type, handler, options);
        }
        this.listeners = [];

        if (this.state.hideTimer) {
            clearTimeout(this.state.hideTimer);
            this.state.hideTimer = null;
        }

        if (typeof this.state.abortDownload === 'function') {
            const abortDownload = this.state.abortDownload;
            this.state.abortDownload = null;
            abortDownload();
        }

        if (this.state.pollTimer) {
            clearTimeout(this.state.pollTimer);
            this.state.pollTimer = null;
        }
        if (this.state.silenceTimer) {
            clearTimeout(this.state.silenceTimer);
            this.state.silenceTimer = null;
        }

        if (this.activeChannelName && window.Echo) {
            try {
                window.Echo.leave(this.activeChannelName);
            } catch (error) {
                console.warn('[BatchExport] Failed to leave Echo channel on destroy:', error);
            }
            this.activeChannelName = null;
        }
    }

    // ------------------------------------------------------------------
    // Progress bar + modal state
    // ------------------------------------------------------------------

    /**
     * Paints the progress bar and its label/percent/aria values.
     *
     * @param {number} percent - 0..100 (clamped).
     * @param {string} [label] - Text shown above the bar.
     * @returns {void}
     */
    updateProgress(percent, label) {
        const {
            progressContainer,
            progressLabel,
            progressPercent,
            progressTrack,
            progressFill,
        } = this.elements;

        if (!progressContainer || !progressFill) {
            return;
        }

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

    /**
     * Makes the progress bar visible and resets it to an initial value.
     *
     * @param {number} [initialPercent=0]
     * @param {string} [initialLabel='Preparing...']
     * @returns {void}
     */
    showProgress(initialPercent = 0, initialLabel = 'Preparing...') {
        if (this.state.hideTimer) {
            clearTimeout(this.state.hideTimer);
            this.state.hideTimer = null;
        }

        const { progressContainer } = this.elements;
        if (!progressContainer) {
            return;
        }

        progressContainer.classList.remove('progressBar--error');
        progressContainer.hidden = false;
        this.updateProgress(initialPercent, initialLabel);
        progressContainer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    /**
     * Freezes the progress bar in its error style and shows an error label.
     * @param {string} [label='Error encountered.']
     * @returns {void}
     */
    failProgress(label = 'Error encountered.') {
        if (this.state.hideTimer) {
            clearTimeout(this.state.hideTimer);
            this.state.hideTimer = null;
        }

        const { progressContainer, progressLabel } = this.elements;
        if (!progressContainer) {
            return;
        }

        progressContainer.hidden = false;
        progressContainer.classList.add('progressBar--error');

        if (progressLabel && typeof label === 'string') {
            progressLabel.textContent = label;
        }
    }

    /**
     * Hides and resets the progress bar, optionally after a delay.
     * @param {number} [delayMs=0]
     * @returns {void}
     */
    hideProgress(delayMs = 0) {
        if (this.state.hideTimer) {
            clearTimeout(this.state.hideTimer);
            this.state.hideTimer = null;
        }

        const resetAndHide = () => {
            const { progressContainer } = this.elements;
            if (!progressContainer) {
                return;
            }
            progressContainer.hidden = true;
            progressContainer.classList.remove('progressBar--error');
            this.updateProgress(0, 'Preparing...');
        };

        if (delayMs > 0) {
            this.state.hideTimer = setTimeout(() => {
                this.state.hideTimer = null;
                resetAndHide();
            }, delayMs);
            return;
        }

        resetAndHide();
    }

    /**
     * Disables/enables the main modal button and shows a spinner label while
     * an export is running.
     *
     * @param {boolean} isBusy
     * @returns {void}
     */
    setBusy(isBusy) {
        this.state.isBusy = Boolean(isBusy);
        const { actionBtn } = this.elements;
        if (!actionBtn) {
            return;
        }

        actionBtn.disabled = this.state.isBusy;
        actionBtn.style.opacity = this.state.isBusy ? '0.65' : '';
        actionBtn.style.pointerEvents = this.state.isBusy ? 'none' : '';

        if (this.state.isBusy) {
            const busyText = this.state.mode === BATCH_EXPORT_MODE.PRINT
                ? 'Preparing...'
                : 'Compiling...';
            actionBtn.innerHTML = `<i class="ph ph-spinner-gap ph-spin fs-5"></i><span>${busyText}</span>`;
            return;
        }

        if (this.state.mode === BATCH_EXPORT_MODE.PRINT) {
            actionBtn.innerHTML = '<i class="ph ph-printer fs-5"></i><span>Print</span>';
        } else {
            actionBtn.innerHTML = '<i class="ph ph-download-simple fs-5"></i><span>Download</span>';
        }
    }

    /**
     * Opens or closes the "Scholarly Documents" folder section inside the modal.
     * @param {boolean} isOpen
     * @returns {void}
     */
    setDocsOpen(isOpen) {
        this.state.docsOpen = Boolean(isOpen);
        const { docsHeader, docsChevron, docsBody } = this.elements;

        if (docsBody) {
            docsBody.hidden = !this.state.docsOpen;
        }
        if (docsHeader) {
            docsHeader.classList.toggle('year-folder-header--expanded', this.state.docsOpen);
        }
        if (docsChevron) {
            docsChevron.classList.toggle('download-folder-chevron--open', this.state.docsOpen);
        }
    }

    // ------------------------------------------------------------------
    // File-type checkboxes / parent checkbox sync
    // ------------------------------------------------------------------

    /**
     * Recalculates the "Scholarly Documents", "Information Sheet" and
     * "Select All Documents" parent checkboxes from the child checkbox states.
     * @returns {void}
     */
    syncParentCheckboxes() {
        const {
            allHeader,
            allCheckbox,
            infoHeader,
            infoCheckbox,
            docsHeader,
            docsCheckbox,
            typesGrid,
        } = this.elements;

        const infoSelected = infoCheckbox?.checked ?? false;
        if (infoHeader) {
            infoHeader.classList.toggle('year-folder-header--selected', infoSelected);
        }

        const typeCards = typesGrid
            ? Array.from(typesGrid.querySelectorAll('.download-type-card'))
            : [];
        const allTypesSelected = typeCards.length > 0
            && typeCards.every((card) => card.classList.contains('download-type-card--selected'));

        if (docsCheckbox) {
            docsCheckbox.checked = allTypesSelected;
        }
        if (docsHeader) {
            docsHeader.classList.toggle('year-folder-header--selected', allTypesSelected);
        }

        const allSelected = typeCards.length > 0
            ? (infoSelected && allTypesSelected)
            : infoSelected;

        if (allCheckbox) {
            allCheckbox.checked = allSelected;
        }
        if (allHeader) {
            allHeader.classList.toggle('year-folder-header--selected', allSelected);
        }
    }

    /**
     * Checks/unchecks the Information Sheet option.
     * @param {boolean} shouldSelect
     * @returns {void}
     */
    setInformation(shouldSelect) {
        const { infoCheckbox } = this.elements;
        if (infoCheckbox) {
            infoCheckbox.checked = Boolean(shouldSelect);
        }
        this.syncParentCheckboxes();
    }

    /**
     * Checks/unchecks every file-type card under "Scholarly Documents".
     * @param {boolean} shouldSelect
     * @returns {void}
     */
    setScholarlyDocs(shouldSelect) {
        const { typesGrid } = this.elements;
        const select = Boolean(shouldSelect);

        if (typesGrid) {
            typesGrid.querySelectorAll('.download-type-card').forEach((card) => {
                card.classList.toggle('download-type-card--selected', select);
                const checkbox = card.querySelector('.download-type-checkbox');
                if (checkbox) {
                    checkbox.checked = select;
                }
            });
        }

        this.syncParentCheckboxes();
    }

    /**
     * Checks/unchecks everything (Select All Documents).
     * @param {boolean} shouldSelect
     * @returns {void}
     */
    setAll(shouldSelect) {
        const select = Boolean(shouldSelect);
        this.setInformation(select);
        this.setScholarlyDocs(select);
    }

    /**
     * Builds and displays one card per available file type inside the modal.
     * @param {string[]} fileTypes
     * @returns {void}
     */
    renderFileTypes(fileTypes) {
        const { typesGrid, typesEmpty } = this.elements;
        if (!typesGrid || !typesEmpty) {
            return;
        }

        typesGrid.replaceChildren();
        this.state.availableTypes = Array.isArray(fileTypes) ? fileTypes : [];

        if (this.state.availableTypes.length === 0) {
            typesEmpty.hidden = false;
            this.syncParentCheckboxes();
            return;
        }

        typesEmpty.hidden = true;

        for (const typeName of this.state.availableTypes) {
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

            const titleSpan = document.createElement('span');
            titleSpan.className = 'download-type-card__title';
            titleSpan.textContent = typeName;

            left.appendChild(checkbox);
            left.appendChild(titleSpan);
            header.appendChild(left);
            card.appendChild(header);

            typesGrid.appendChild(card);
        }

        this.syncParentCheckboxes();
    }

    /**
     * Reads the current modal choices into the payload the server expects.
     *
     * @returns {{mode: string, scholarIds: number[], allSelected: boolean, includeInformation: boolean, fileTypes: string[]}}
     */
    getSelectionPayload() {
        const { allCheckbox, infoCheckbox, typesGrid } = this.elements;
        const selectedFileTypes = typesGrid
            ? Array.from(typesGrid.querySelectorAll('.download-type-card--selected'))
                .map((card) => card.dataset.fileType)
                .filter(Boolean)
            : [];

        return {
            mode: this.state.mode,
            scholarIds: [...this.state.scholarIds],
            allSelected: allCheckbox?.checked ?? false,
            includeInformation: infoCheckbox?.checked ?? false,
            fileTypes: selectedFileTypes,
        };
    }

    // ------------------------------------------------------------------
    // Open / close
    // ------------------------------------------------------------------

    /**
     * Opens the modal for the given mode and selected scholar IDs, and loads
     * the file types that exist for those scholars.
     *
     * @param {string} [mode='DOWNLOAD'] - BATCH_EXPORT_MODE.PRINT or BATCH_EXPORT_MODE.DOWNLOAD.
     * @param {number[]} [scholarIds=[]]
     * @returns {Promise<void>}
     */
    async open(mode = BATCH_EXPORT_MODE.DOWNLOAD, scholarIds = []) {
        const ids = Array.isArray(scholarIds)
            ? scholarIds.map(Number).filter((id) => Number.isFinite(id) && id > 0)
            : [];

        if (ids.length === 0) {
            return;
        }

        const {
            modal,
            title,
            subtitle,
            typesLoading,
            typesEmpty,
            typesGrid,
        } = this.elements;

        if (!modal) {
            return;
        }

        this.state.mode = mode === BATCH_EXPORT_MODE.PRINT
            ? BATCH_EXPORT_MODE.PRINT
            : BATCH_EXPORT_MODE.DOWNLOAD;
        this.state.scholarIds = ids;

        this.hideProgress();
        this.setBusy(false);
        this.setAll(false);
        this.setDocsOpen(true);

        if (title) {
            title.textContent = this.state.mode === BATCH_EXPORT_MODE.PRINT
                ? 'Print Scholarly Documents'
                : 'Download Scholarly Documents';
        }
        if (subtitle) {
            subtitle.textContent = `${ids.length} ${ids.length === 1 ? 'scholar' : 'scholars'} selected`;
        }

        if (typesGrid) {
            typesGrid.replaceChildren();
        }
        if (typesEmpty) {
            typesEmpty.hidden = true;
        }
        if (typesLoading) {
            typesLoading.hidden = false;
        }

        modal.hidden = false;

        try {
            const fileTypes = await this.data.getAvailableFileTypes(ids);
            this.renderFileTypes(fileTypes);
        } catch (error) {
            console.error('[BatchExport] Failed to load available file types:', error);
            this.renderFileTypes([]);
        } finally {
            if (typesLoading) {
                typesLoading.hidden = true;
            }
        }
    }

    /**
     * Closes the modal (blocked while an export is running).
     * @returns {void}
     */
    close() {
        if (this.state.isBusy) {
            return;
        }

        const { modal } = this.elements;
        if (!modal) {
            return;
        }

        modal.hidden = true;
        this.hideProgress();
    }

    // ------------------------------------------------------------------
    // PDF compilation helpers (PRINT mode)
    // ------------------------------------------------------------------

    /**
     * Loads an image source (URL or data URL) into an Image element.
     * @param {string} src
     * @returns {Promise<HTMLImageElement>}
     */
    loadCompiledImage(src) {
        return new Promise((resolve, reject) => {
            const img = new Image();
            img.onload = () => resolve(img);
            img.onerror = (err) => reject(err);
            img.src = src;
        });
    }

    /**
     * Draws an image onto a white canvas and returns a JPEG data URL.
     * Keeps pages below 2480px wide so the PDF stays a reasonable size.
     *
     * @param {HTMLImageElement} img
     * @param {number} [quality=1]
     * @param {number} [maxWidth=2480]
     * @returns {string} JPEG data URL.
     */
    compressCompiledImage(img, quality = 1, maxWidth = 2480) {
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

    /**
     * Adds one image as a new A4 page (portrait or landscape) to a jsPDF doc.
     *
     * @param {object|null} doc - Existing jsPDF document, or null to create one.
     * @param {string} imgData - Image URL or data URL.
     * @param {object} jsPDF - The jsPDF constructor from window.jspdf.
     * @returns {Promise<object>} The jsPDF document.
     */
    async appendImagePageToPdf(doc, imgData, jsPDF) {
        const imgObj = await this.loadCompiledImage(imgData);
        const compressedImgData = this.compressCompiledImage(imgObj, 1);

        const isLandscape = imgObj.width > imgObj.height;
        const orientation = isLandscape ? 'landscape' : 'portrait';
        const pageWidth = isLandscape ? 297 : 210;
        const pageHeight = isLandscape ? 210 : 297;

        if (!doc) {
            doc = new jsPDF({
                orientation,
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

    /**
     * Adds an already-encoded JPEG page straight to a jsPDF doc without a
     * second decode/re-encode round trip.
     *
     * @param {object|null} doc
     * @param {string} imgData - JPEG data URL.
     * @param {number} width - Source pixel width (used for orientation/ratio).
     * @param {number} height - Source pixel height.
     * @param {object} jsPDF
     * @returns {object} The jsPDF document.
     */
    appendJpegPageToPdf(doc, imgData, width, height, jsPDF) {
        const isLandscape = width > height;
        const orientation = isLandscape ? 'landscape' : 'portrait';
        const pageWidth = isLandscape ? 297 : 210;
        const pageHeight = isLandscape ? 210 : 297;

        if (!doc) {
            doc = new jsPDF({
                orientation,
                unit: 'mm',
                format: 'a4',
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

    /**
     * Downloads every streamed file for every scholar, converts images and
     * PDF pages into JPEG pages, merges them into one jsPDF document, then
     * prints it through a hidden iframe.
     *
     * Progress: 20% -> 100% is spread across all scholars/files.
     *
     * @param {Array<{scholar_id: number, scholar_name: string, file_groups: Object}>} scholarFiles
     * @returns {Promise<Blob>} The merged PDF blob.
     */
    async mergeScholarFiles(scholarFiles) {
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
        const perScholarPercent = MERGE_TOTAL_PERCENT / scholarFiles.length;
        let currentPercent = MERGE_START_PERCENT;

        for (let scholarIdx = 0; scholarIdx < scholarFiles.length; scholarIdx += 1) {
            const scholarEntry = scholarFiles[scholarIdx];
            const scholarName = scholarEntry.scholar_name || `Scholar #${scholarEntry.scholar_id}`;
            const fileGroups = scholarEntry.file_groups || {};
            const groupEntries = Object.entries(fileGroups);

            const totalScholarFiles = groupEntries.reduce(
                (sum, [, files]) => sum + (Array.isArray(files) ? files.length : 0),
                0
            );

            if (totalScholarFiles === 0) {
                currentPercent += perScholarPercent;
                this.updateProgress(
                    Math.min(currentPercent, 100),
                    `Skipped ${scholarName} (no files)`
                );
                continue;
            }

            const perFilePercent = perScholarPercent / totalScholarFiles;

            for (const [groupName, files] of groupEntries) {
                const groupFiles = Array.isArray(files) ? files : [];

                for (const file of groupFiles) {
                    const url = file?.secure_stream_url;
                    if (!url) {
                        continue;
                    }

                    const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store' });
                    if (!response.ok) {
                        throw new Error(`Failed to fetch file (${response.status}): ${url}`);
                    }

                    const contentType = (response.headers.get('Content-Type') || '').toLowerCase();
                    const arrayBuffer = await response.arrayBuffer();

                    if (contentType.startsWith('image/')) {
                        const imgBlob = new Blob([arrayBuffer], { type: contentType });
                        const imgObjectUrl = URL.createObjectURL(imgBlob);
                        try {
                            doc = await this.appendImagePageToPdf(doc, imgObjectUrl, jsPDF);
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
                        for (let pageNum = 1; pageNum <= pdf.numPages; pageNum += 1) {
                            const page = await pdf.getPage(pageNum);
                            const viewport = page.getViewport({ scale: 2.0 });

                            const canvas = document.createElement('canvas');
                            const context = canvas.getContext('2d');
                            canvas.height = viewport.height;
                            canvas.width = viewport.width;

                            await page.render({ canvasContext: context, viewport }).promise;
                            const imgData = canvas.toDataURL('image/jpeg', 0.90);
                            canvas.width = 0;
                            canvas.height = 0;
                            if (typeof page.cleanup === 'function') {
                                page.cleanup();
                            }

                            doc = this.appendJpegPageToPdf(doc, imgData, viewport.width, viewport.height, jsPDF);
                        }
                    } finally {
                        if (typeof pdf.destroy === 'function') {
                            await pdf.destroy();
                        }
                    }
                }

                // Increment progress bar after completing each file group.
                currentPercent += perFilePercent * groupFiles.length;
                this.updateProgress(
                    Math.min(currentPercent, 100),
                    `Compiled ${groupName} (${scholarName})`
                );
            }
        }

        if (!doc) {
            throw new Error('No pages could be compiled into the PDF.');
        }

        const mergedBlob = doc.output('blob');
        doc = null;
        this.updateProgress(100, 'Ready to print');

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

    // ------------------------------------------------------------------
    // Main action: PRINT or DOWNLOAD
    // ------------------------------------------------------------------

    /**
     * Runs when the modal's main "Print"/"Download" button is clicked.
     * Validates the selection, then dispatches to the right pipeline.
     * @returns {Promise<void>}
     */
    async handleAction() {
        if (this.state.isBusy) {
            return;
        }

        const payload = this.getSelectionPayload();

        if (!payload.allSelected && !payload.includeInformation && payload.fileTypes.length === 0) {
            window.Swal?.fire({
                title: 'No Files Selected',
                text: 'Please pick "Select All Documents", "Information Sheet", or at least one file type first.',
                icon: 'info',
                confirmButtonText: 'Okay',
            });
            return;
        }

        if (payload.mode === BATCH_EXPORT_MODE.PRINT) {
            await this.handlePrint(payload);
        } else {
            await this.handleDownload(payload);
        }
    }

    /**
     * Generates a unique export ID (used in the Echo channel name and ZIP name).
     * @returns {string}
     */
    generateExportId() {
        if (window.crypto?.randomUUID) {
            return window.crypto.randomUUID();
        }
        return `export-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
    }

    /**
     * DOWNLOAD pipeline:
     *   1. Subscribe to the private Echo channel when available (never blocks queueing).
     *   2. Queue the ZIP job via downloadScholars().
     *   3. Write the audit log entry.
     *   4. Race the realtime channel against a "quiet watchdog": when no Echo
     *      event arrives for a few seconds, poll getExportStatus() instead.
     *      Whichever reports ready/failed first wins.
     *   5. Hand the signed download URL back to index.js through onDownloadReady.
     *
     * @param {object} payload - Result of getSelectionPayload().
     * @returns {Promise<void>}
     */
    async handleDownload(payload) {
        const scholarIds = [...payload.scholarIds]
            .map(Number)
            .filter((id) => !Number.isNaN(id) && id > 0);

        const exportId = this.generateExportId();
        const userId = this.data.userId;
        const channelName = `scholar-exports.${userId}.${exportId}`;
        const echo = window.Echo;

        let resolveFinished;
        let rejectFinished;
        const finished = new Promise((resolve, reject) => {
            resolveFinished = resolve;
            rejectFinished = reject;
        });
        // The watchdog may settle before this function reaches `await finished`.
        finished.catch(() => {});

        let settled = false;
        let aborted = false;
        let pollTimer = null;
        let silenceTimer = null;
        let overallTimer = null;
        let pollInFlight = false;
        let queueAcknowledged = false;
        let missingPolls = 0;
        let queuedAt = Date.now();
        let processingStartedAt = null;

        const clearDownloadTimers = () => {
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
            this.state.pollTimer = null;
            this.state.silenceTimer = null;
        };

        const leaveChannel = () => {
            if (this.activeChannelName && echo) {
                try {
                    echo.leave(this.activeChannelName);
                } catch (error) {
                    console.warn('[BatchExport] Failed to leave Echo channel:', error);
                }
            }
            this.activeChannelName = null;
        };

        const settle = (outcome) => {
            if (settled) {
                return;
            }

            settled = true;
            clearDownloadTimers();
            leaveChannel();

            if (outcome.type === 'ready') {
                resolveFinished(outcome.state);
            } else {
                rejectFinished(new Error(outcome.message || 'Export Failed.'));
            }
        };

        const pollOnce = async () => {
            if (settled || pollInFlight) {
                return;
            }
            pollInFlight = true;

            try {
                const status = await this.data.getExportStatus(exportId);
                if (settled) {
                    return;
                }

                const state = status && typeof status === 'object' ? status : { status: 'missing' };

                if (state.status === 'ready') {
                    if (!state.download_url) {
                        settle({ type: 'failed', message: 'Export finished but no download URL was returned.' });
                        return;
                    }
                    this.updateProgress(100, state.label || 'Download ready!');
                    settle({ type: 'ready', state });
                    return;
                }

                if (state.status === 'failed') {
                    settle({
                        type: 'failed',
                        message: state.error || state.label || 'Export Failed.',
                    });
                    return;
                }

                if (state.status === 'missing') {
                    // Before the server has acknowledged the queue request a missing
                    // record is normal, not a failure.
                    if (!queueAcknowledged) {
                        return;
                    }

                    missingPolls += 1;
                    if (missingPolls >= MAX_MISSING_STATUS_POLLS) {
                        settle({
                            type: 'failed',
                            message: 'Export status could not be found — the export may have failed to start.',
                        });
                    }
                    return;
                }

                missingPolls = 0;

                if (typeof state.percent === 'number') {
                    const shownPercent = state.status === 'queued' ? Math.max(state.percent, 2) : state.percent;
                    this.updateProgress(shownPercent, state.label || 'Processing export...');
                }

                const now = Date.now();

                if (state.status === 'queued') {
                    if (!state.started_at && now - queuedAt >= QUEUE_STALL_TIMEOUT_MS) {
                        settle({
                            type: 'failed',
                            message: 'The export is still queued — the queue worker may not be running. Please try again later.',
                        });
                    }
                } else if (state.status === 'processing') {
                    if (processingStartedAt === null) {
                        processingStartedAt = now;
                    }
                    if (now - processingStartedAt >= EXPORT_PROCESSING_TIMEOUT_MS) {
                        settle({
                            type: 'failed',
                            message: 'The export timed out while processing. Please try again.',
                        });
                    }
                }
            } catch (error) {
                // One failed poll is not fatal; the next tick will retry.
                console.warn('[BatchExport] Export status poll failed:', error);
            } finally {
                pollInFlight = false;
                if (!settled) {
                    pollTimer = setTimeout(pollOnce, STATUS_POLL_INTERVAL_MS);
                    this.state.pollTimer = pollTimer;
                }
            }
        };

        const beginPolling = () => {
            if (settled || pollTimer) {
                return;
            }

            if (silenceTimer) {
                clearTimeout(silenceTimer);
                silenceTimer = null;
                this.state.silenceTimer = null;
            }

            pollTimer = setTimeout(pollOnce, 0);
            this.state.pollTimer = pollTimer;
        };

        const resetSilenceCountdown = () => {
            if (settled || pollTimer) {
                return;
            }

            if (silenceTimer) {
                clearTimeout(silenceTimer);
            }

            silenceTimer = setTimeout(() => {
                silenceTimer = null;
                this.state.silenceTimer = null;
                beginPolling();
            }, REALTIME_SILENCE_TIMEOUT_MS);
            this.state.silenceTimer = silenceTimer;
        };

        const handleRealtimeState = (state) => {
            if (settled || !state) {
                return;
            }

            resetSilenceCountdown();
            this.updateProgress(state.percent, state.label);

            if (state.status === 'ready') {
                settle({ type: 'ready', state });
            } else if (state.status === 'failed') {
                settle({
                    type: 'failed',
                    message: state.error || state.label || 'Export Failed.',
                });
            }
        };

        const subscribeToRealtime = () => {
            if (!echo) {
                return false;
            }

            try {
                const channel = echo.private(channelName);
                channel.listen('.export.progress', handleRealtimeState);

                if (typeof channel.error === 'function') {
                    channel.error((error) => {
                        console.warn('[BatchExport] Realtime channel unavailable; switching to status polling.', error);
                        beginPolling();
                    });
                }

                return true;
            } catch (error) {
                console.warn('[BatchExport] Could not subscribe to realtime channel; switching to status polling.', error);
                return false;
            }
        };

        this.setBusy(true);
        this.showProgress(1, 'Queueing export...');
        this.activeChannelName = channelName;
        this.state.abortDownload = () => {
            aborted = true;
            settled = true;
            clearDownloadTimers();
            leaveChannel();
            rejectFinished(new Error('Export aborted.'));
        };

        try {
            if (subscribeToRealtime()) {
                resetSilenceCountdown();
            } else {
                beginPolling();
            }

            // Ask Laravel to create the queue job.
            const ack = await this.data.downloadScholars(exportId, scholarIds, payload);

            if (!ack?.queued) {
                throw new Error(ack?.error || 'Export job cannot be queued.');
            }

            queueAcknowledged = true;
            queuedAt = Date.now();
            this.updateProgress(2, 'Queued - waiting for a worker.');

            // Last-resort ceiling even if every status poll keeps failing.
            overallTimer = setTimeout(() => {
                settle({
                    type: 'failed',
                    message: 'The export timed out while waiting for the server. Please try again.',
                });
            }, EXPORT_PROCESSING_TIMEOUT_MS);

            await this.data.writeAudit('downloaded', scholarIds, payload);

            const finalState = await finished;
            const downloadUrl = finalState.download_url;

            if (!downloadUrl) {
                throw new Error('Export finished but no download URL was returned.');
            }

            this.updateProgress(100, 'Download ready!');

            // Hand the link back to index.js -> render.js creates the <a> -> index.js clicks it.
            if (this.onDownloadReady) {
                this.onDownloadReady(downloadUrl, ZIP_FILE_NAME);
            }

            this.hideProgress(HIDE_PROGRESS_DELAY_MS);
        } catch (error) {
            if (aborted) {
                return;
            }

            console.error('[BatchExport] ZIP download failed:', error);
            settled = true;
            clearDownloadTimers();
            leaveChannel();
            this.failProgress(error.message || 'Error encountered.');
            window.Swal?.fire({
                title: 'Download Failed',
                text: error.message || 'An error occurred while creating the ZIP archive.',
                icon: 'error',
                confirmButtonText: 'Close',
            });
        } finally {
            this.state.abortDownload = null;
            if (!aborted) {
                this.setBusy(false);
            }
        }
    }

    /**
     * PRINT pipeline:
     *   1. Ask the server for stream URLs of the selected documents.
     *   2. Merge all documents client-side into one PDF.
     *   3. Send the merged PDF to the hidden iframe to print.
     *   4. Write the audit log entry.
     *
     * @param {object} payload - Result of getSelectionPayload().
     * @returns {Promise<void>}
     */
    async handlePrint(payload) {
        // Print order: newest scholar first (highest ID first).
        const sortedScholarIds = [...payload.scholarIds]
            .map(Number)
            .filter((id) => !Number.isNaN(id) && id > 0)
            .sort((a, b) => b - a);

        this.setBusy(true);
        this.showProgress(0, 'Querying selected scholar documents...');

        try {
            const scholarFiles = await this.data.getBatchScholarFiles(sortedScholarIds, payload);

            if (!Array.isArray(scholarFiles) || scholarFiles.length === 0) {
                this.hideProgress();
                window.Swal?.fire({
                    title: 'Nothing to Export',
                    text: 'No streamable documents were found for the selected scholars.',
                    icon: 'warning',
                    confirmButtonText: 'Okay',
                });
                return;
            }

            this.updateProgress(20, 'Compiling PDF pages...');
            await this.mergeScholarFiles(scholarFiles);

            await this.data.writeAudit('printed', sortedScholarIds, payload);

            this.hideProgress(2500);
        } catch (error) {
            this.failProgress('Error encountered.');
            console.error('[BatchExport] Print pipeline failed:', error);
            window.Swal?.fire({
                title: 'Export Failed',
                text: error.message || 'An error occurred while preparing the compiled PDF.',
                icon: 'error',
                confirmButtonText: 'Close',
            });
        } finally {
            this.setBusy(false);
        }
    }
}
