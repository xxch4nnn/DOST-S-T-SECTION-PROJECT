/**
 * ============================================================================
 * FILE: index.js  (Scholars Directory — page orchestrator)
 * ============================================================================
 *
 * WHAT THIS FILE IS
 *   The "manager" of the Scholars Directory page. It is the only file that
 *   coordinates the other modules:
 *
 *     - data.js         -> talks to the server and remembers answers
 *     - render.js       -> builds and updates DOM elements
 *     - batch-export.js -> handles the print/download modal
 *
 *   In short: data.js fetches, render.js draws, index.js decides WHEN and
 *   WHAT to fetch/draw based on user actions and scrolling.
 *
 * HOW THE PAGE STARTS
 *   resources/js/app.js (loaded by resources/views/layouts/app.blade.php)
 *   registers a Livewire `component.init` hook for the component named
 *   `scholars` (App\Livewire\Scholars\Index). When that component mounts,
 *   app.js creates one ScholarsPage instance
 *   and calls `page.boot()`. When the component is removed (SPA navigation),
 *   Livewire calls `page.destroy()` which removes every listener and
 *   disconnects the scroll observer.
 *
 * SCROLL / PAGINATION BEHAVIOUR (no endless infinite scroll, no haunted folders)
 *   - Opening a folder loads the first 21 cards (page 1 / "chunk 1").
 *   - Each open folder gets its own tiny scroll sentinel at the bottom of its
 *     body. The IntersectionObserver watches those per-folder sentinels ONLY.
 *   - The observer NEVER opens a closed folder or loads a folder the user did
 *     not open. It only loads the next 21 cards of the specific open folder
 *     whose sentinel scrolled into view, and only once per folder.
 *   - After that one auto-load the folder shows a "Load more" button (plus
 *     "Load all remaining") instead of auto-loading forever.
 *   - The number of auto-loads per year is kept in data.js's scrollState Map
 *     and is cleared by resetPaging().
 *   - With zero folders open the sentinel never triggers anything, so the
 *     page stays still until the user clicks a folder.
 *
 * FILTER BAR LAYOUT SWITCH
 *   - USE_EQUAL_WIDTH_FILTER_SELECTS controls the look of the five filter
 *     selects. `false` (default) = each select wraps its own text (design 2).
 *     `true` = all five selects share equal grid columns (design 1).
 *
 * EVENT LISTENERS
 *   Every listener is created as a named constant and stored in `this.listeners`
 *   through `registerListener()`. `destroy()` loops through that array and
 *   calls removeEventListener for each one, so no listener can leak.
 *
 * FILES THAT DEPEND ON THIS FILE
 *   - resources/js/app.js (imports ScholarsPage and boots it)
 *   Nothing in this file is imported by the Blade file directly; the blade
 *   only provides the static HTML containers/elements that this file binds to.
 *
 * @author Waks (@WakenMac) — implemented with OpenCode (AI pair programmer)
 * @created 2026-12-17
 * @updated 2026-12-17
 */

import ScholarsData from './data.js';
import RenderScholars from './render.js';
import BatchExportScholars from './batch-export.js';

/** Wait time after the last keystroke before searching (milliseconds). */
const SEARCH_DEBOUNCE_MS = 250;

/**
 * How many pages a folder's scroll sentinel may AUTO-load.
 * Page 1 is loaded when the folder is opened (not an auto-load).
 * 1 means: page 2 auto-loads once when THAT folder's sentinel is reached;
 * after that a "Load more" button appears so the user is never trapped in
 * endless auto-loading (and no other folder is touched).
 */
const MAX_AUTO_LOADS_PER_FOLDER = 1;

/** Margin before a folder's sentinel becomes visible so new cards arrive just in time. */
const SENTINEL_ROOT_MARGIN = '200px 0px';

/**
 * Developer design switch for the filter bar (Goal 3):
 *   - false (DEFAULT, current design / design 2): each filter select is only
 *     as wide as the text it currently shows; long text (regions/provinces)
 *     stops at 60% of the bar so 1/5 of the bar stays free on both sides.
 *   - true (old design / design 1): all five selects share equal-width grid
 *     columns.
 * Change this single boolean to flip the whole bar between both designs.
 */
const USE_EQUAL_WIDTH_FILTER_SELECTS = false;

/**
 * Maps each filter <select>'s `data-role` attribute to the filter key the
 * backend understands (see Index::normalizeFilters()).
 */
const FILTER_KEY_BY_SELECT_ROLE = Object.freeze({
    scholarship: 'scholarship',
    type: 'scholarship_type',
    clearance: 'clearance',
    region: 'region',
    province: 'province',
});

export class ScholarsPage {
    /**
     * @param {HTMLElement} el - The Livewire component root element (`component.el`).
     * @param {object} component - The Livewire JS component instance.
     */
    constructor(el, component) {
        this.el = el;
        this.component = component;

        /** @type {ScholarsData} Server requests + in-memory cache + selection. */
        this.data = new ScholarsData(component);

        /** @type {BatchExportScholars} Print/download modal controller. */
        this.batchExport = new BatchExportScholars(
            this.data,
            (downloadUrl, fileName) => this.triggerBrowserDownload(downloadUrl, fileName)
        );

        /** @type {Object<string, HTMLElement|null>} Static page elements collected in prepareElements(). */
        this.elements = {};

        /** @type {object} Filter option lists returned by getSelectFilterOptions(). */
        this.filterOptions = {
            scholarships: [],
            scholarshipTypes: [],
            clearanceStatuses: [],
            regions: [],
            provinces: [],
        };

        /**
         * Registry of every DOM listener attached by this file.
         * @type {Array<{target: EventTarget, type: string, handler: EventListener, options: object|undefined}>}
         */
        this.listeners = [];

        /** @type {IntersectionObserver|null} Watches per-folder scroll sentinels. */
        this.sentinelObserver = null;

        /** @type {Set<Element>} Per-folder sentinels currently observed. */
        this.observedFolderSentinels = new Set();

        /** @type {number|null} Pending search debounce timer. */
        this.searchDebounceTimer = null;

        /** @type {Set<string>} Years currently fetching a page (prevents duplicate pages). */
        this.loadingYearPages = new Set();

        /** @type {Set<string>} Years currently running loadAllChunks(). */
        this.bulkLoadingYears = new Set();
    }

    // ------------------------------------------------------------------
    // Boot / destroy
    // ------------------------------------------------------------------

    /**
     * Entry point called by resources/js/app.js right after the component mounts.
     * Prints a console message so the developer can confirm the connection:
     *     app.js -> index.js -> ScholarsPage instance for `scholars`.
     *
     * @returns {Promise<void>}
     */
    async boot() {
        // Goal-1 connection check. If you see this line in the browser console
        // (F12 -> Console), the app.js -> index.js -> blade wiring works.
        console.info(
            '[ScholarsPage] Connected: resources/js/app.js -> scholars/index.js -> component "scholars".'
        );
        this.el.dataset.scholarsBooted = 'true';

        await this.initializePage();
    }

    /**
     * Single place that orchestrates page start-up.
     * If you want to know the start-up order, read these five lines.
     *
     * @returns {Promise<void>}
     */
    async initializePage() {
        this.prepareElements();
        this.instantiateListeners();
        this.initializeSentinelObserver();
        this.applyFilterSelectLayout();
        this.syncSelectionUI();

        // Load the filter dropdown options and the folder list in parallel.
        await Promise.all([
            this.populateFilterSelects(),
            this.reloadFolders(),
        ]);
    }

    /**
     * Collects references to all static elements rendered by index.blade.php.
     * Cached once so we never re-query the DOM on every event.
     *
     * @returns {void}
     */
    prepareElements() {
        const root = this.el;
        const find = (selector) => root.querySelector(selector);

        const filterSelects = {
            scholarship: find('#scholarshipSelect'),
            type: find('#scholarshipTypeSelect'),
            clearance: find('#clearanceStatusSelect'),
            region: find('#regionSelect'),
            province: find('#provinceSelect'),
        };

        this.elements = {
            page: find('#scholarsPage') ?? root,
            folderStack: find('#yearFoldersStack'),
            emptyState: find('#scholarsEmptyState'),
            globalError: find('#scholarsInitialError'),
            foldersLoadingBar: find('#scholarsFoldersLoading'),
            searchInput: find('#scholarSearchInput'),
            selectAllBtn: find('#selectAllBtn'),
            selectAllIcon: find('#selectAllIcon'),
            batchBar: find('.scholars-batch-bar'),
            batchCountLabel: find('.batch-count-label'),
            filterBar: find('.scholar-filter-bar'),
            filterSelects,
        };

        // If the search backdrop is missing, search box would silently do nothing.
        if (!this.elements.folderStack) {
            console.error('[ScholarsPage] #yearFoldersStack was not found in the blade view.');
        }
        if (!this.elements.searchInput) {
            console.warn('[ScholarsPage] #scholarSearchInput was not found in the blade view.');
        }
    }

    /**
     * Removes everything this page created: all DOM listeners, the scroll
     * observer, the search debounce timer, and the batch export modal state.
     * Called by Livewire's cleanup hook on navigation away.
     *
     * @returns {void}
     */
    destroy() {
        this.removeAllListeners();

        if (this.sentinelObserver) {
            this.sentinelObserver.disconnect();
            this.sentinelObserver = null;
        }

        this.observedFolderSentinels.clear();

        if (this.searchDebounceTimer) {
            clearTimeout(this.searchDebounceTimer);
            this.searchDebounceTimer = null;
        }

        this.batchExport?.destroy();

        delete this.el.dataset.scholarsBooted;
    }

    // ------------------------------------------------------------------
    // Listener registry (every listener is named and removable)
    // ------------------------------------------------------------------

    /**
     * Attaches a listener and stores the exact reference needed to remove it.
     *
     * @param {EventTarget|null} target - Element (or document) to listen on.
     * @param {string} type - Event name, e.g. 'click'.
     * @param {EventListener} handler - The named handler constant.
     * @param {object} [options] - addEventListener options (e.g. `{ capture: true }`).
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
     * Detaches every listener stored in `this.listeners`.
     * @returns {void}
     */
    removeAllListeners() {
        for (const { target, type, handler, options } of this.listeners) {
            target.removeEventListener(type, handler, options);
        }
        this.listeners = [];
    }

    // ------------------------------------------------------------------
    // Wiring events
    // ------------------------------------------------------------------

    /**
     * Single entry point that wires every event listener for the page.
     * @returns {void}
     */
    instantiateListeners() {
        this.bindStaticListeners();
        this.bindDelegatedListeners();
    }

    /**
     * Binds listeners to elements that exist once and never get replaced:
     * the search box, select-all button, batch toolbar, and filter bar.
     *
     * Each handler is defined as a named constant before being registered.
     * @returns {void}
     */
    bindStaticListeners() {
        const { searchInput, selectAllBtn, batchBar, filterBar } = this.elements;

        // Typing in the search box -> debounced search.
        const onSearchInput = () => this.handleSearchInput();

        // Selecting/deselecting every scholar matching the current filters.
        const onSelectAllClick = () => this.handleSelectAllClick();

        // Batch toolbar buttons (deselect, print, download, move, delete).
        const onBatchBarClick = (event) => this.handleBatchBarClick(event);

        // Any of the five filter dropdowns changed.
        const onFilterBarChange = (event) => this.handleFilterChange(event);

        // Re-measure the content-width filter selects when the window resizes.
        const onWindowResize = () => this.refreshFilterSelectWidths();

        this.registerListener(searchInput, 'input', onSearchInput);
        this.registerListener(selectAllBtn, 'click', onSelectAllClick);
        this.registerListener(batchBar, 'click', onBatchBarClick);
        this.registerListener(filterBar, 'change', onFilterBarChange);
        this.registerListener(window, 'resize', onWindowResize);
    }

    /**
     * Binds delegated listeners on the folder stack. Delegation means one
     * listener per event type on the parent container, so cards/folders that
     * are injected later still work without re-binding.
     *
     * Handled events:
     *   - click        : card left-click (open drawer), folder header toggle,
     *                    "load more" / "load all" buttons
     *   - change       : folder select-all checkbox
     *   - contextmenu  : card right-click (toggle selection)
     *   - keydown      : keyboard accessibility (Enter/Space on cards/headers)
     *
     * @returns {void}
     */
    bindDelegatedListeners() {
        const { folderStack } = this.elements;

        const onStackClick = (event) => this.handleStackClick(event);
        const onStackChange = (event) => this.handleStackChange(event);
        const onStackContextMenu = (event) => this.handleStackContextMenu(event);
        const onStackKeydown = (event) => this.handleStackKeydown(event);

        this.registerListener(folderStack, 'click', onStackClick);
        this.registerListener(folderStack, 'change', onStackChange);
        this.registerListener(folderStack, 'contextmenu', onStackContextMenu);
        this.registerListener(folderStack, 'keydown', onStackKeydown);
    }

    /**
     * Creates the single IntersectionObserver that watches the 1px sentinel
     * placed at the bottom of each OPEN folder's body.
     *
     * The callback ONLY reacts to the sentinel's own folder:
     *   - it ignores anything that is not inside a folder,
     *   - it ignores folders that are closed,
     *   - it never opens closed folders on its own.
     * That way scrolling only pages the folder the user actually opened.
     *
     * @returns {void}
     */
    initializeSentinelObserver() {
        if (!('IntersectionObserver' in window)) {
            return;
        }

        this.sentinelObserver = new IntersectionObserver((entries) => {
            for (const entry of entries) {
                if (!entry.isIntersecting) {
                    continue;
                }

                const folderEl = entry.target.closest('.year-folder-item');
                if (!folderEl || !RenderScholars.isFolderOpen(folderEl)) {
                    continue;
                }

                // Fire-and-forget: each folder guards itself against duplicates.
                this.handleFolderSentinelVisible(folderEl);
            }
        }, {
            root: null,
            rootMargin: SENTINEL_ROOT_MARGIN,
            threshold: 0,
        });
    }

    /**
     * Starts watching one folder's sentinel (idempotent: observing the same
     * element twice is ignored).
     *
     * @param {HTMLElement} folderEl - `.year-folder-item`.
     * @returns {void}
     */
    observeFolderSentinel(folderEl) {
        if (!this.sentinelObserver || !folderEl) {
            return;
        }

        const sentinel = RenderScholars.showFolderSentinel(folderEl);
        if (!sentinel || this.observedFolderSentinels.has(sentinel)) {
            return;
        }

        this.sentinelObserver.observe(sentinel);
        this.observedFolderSentinels.add(sentinel);
    }

    /**
     * Stops watching one folder's sentinel (e.g. when the folder is closed).
     *
     * @param {HTMLElement|null} folderEl - `.year-folder-item`.
     * @returns {void}
     */
    unobserveFolderSentinel(folderEl) {
        if (!this.sentinelObserver || !folderEl) {
            return;
        }

        const sentinel = folderEl.querySelector('[data-role="folder-sentinel"]');
        if (!sentinel) {
            return;
        }

        this.sentinelObserver.unobserve(sentinel);
        this.observedFolderSentinels.delete(sentinel);
    }

    /**
     * Stops watching every known folder sentinel. Called before the folder
     * stack is rebuilt so removed DOM nodes are not kept alive.
     *
     * @returns {void}
     */
    unobserveAllFolderSentinels() {
        if (!this.sentinelObserver) {
            return;
        }

        for (const sentinel of this.observedFolderSentinels) {
            this.sentinelObserver.unobserve(sentinel);
        }
        this.observedFolderSentinels.clear();
    }

    /**
     * Runs when ONE open folder's sentinel scrolls into view.
     * It loads the next chunk of that same folder at most
     * MAX_AUTO_LOADS_PER_FOLDER times; afterwards it swaps the sentinel for
     * the manual "Load more" / "Load all remaining" buttons.
     *
     * @param {HTMLElement} folderEl - The open `.year-folder-item`.
     * @returns {Promise<void>}
     */
    async handleFolderSentinelVisible(folderEl) {
        const yearKey = String(folderEl.dataset.year);

        if (!RenderScholars.isFolderOpen(folderEl)) {
            this.unobserveFolderSentinel(folderEl);
            return;
        }

        if (this.loadingYearPages.has(yearKey) || this.bulkLoadingYears.has(yearKey)) {
            return;
        }

        // Safety net: an open folder that never fetched page 1 yet.
        if (!this.data.hasStartedYear(yearKey)) {
            await this.loadPageForYear(yearKey, 1);
            return;
        }

        const state = this.data.getYearState(yearKey);
        if (!state.hasMore) {
            this.unobserveFolderSentinel(folderEl);
            RenderScholars.hideFolderSentinel(folderEl);
            return;
        }

        const scrollState = this.data.getScrollState(yearKey);
        if (scrollState.autoLoads >= MAX_AUTO_LOADS_PER_FOLDER) {
            this.unobserveFolderSentinel(folderEl);
            RenderScholars.hideFolderSentinel(folderEl);
            RenderScholars.showLoadMore(folderEl, yearKey, Math.max(0, state.total - state.loaded));
            return;
        }

        scrollState.autoLoads += 1;
        await this.loadPageForYear(yearKey, state.nextPage);
    }

    // ------------------------------------------------------------------
    // Filter selects
    // ------------------------------------------------------------------

    /**
     * Applies the developer layout switch from USE_EQUAL_WIDTH_FILTER_SELECTS
     * to the filter bar (design 1 = equal-width grid, design 2 = content width).
     *
     * @returns {void}
     */
    applyFilterSelectLayout() {
        RenderScholars.setFilterSelectLayout(
            this.elements.filterBar,
            USE_EQUAL_WIDTH_FILTER_SELECTS
        );
    }

    /**
     * Sizes each filter select to the text it currently displays (design 2).
     * Does nothing when the equal-width design (design 1) is selected.
     *
     * @returns {void}
     */
    refreshFilterSelectWidths() {
        if (USE_EQUAL_WIDTH_FILTER_SELECTS) {
            return;
        }

        const { scholarship, type, clearance, region, province } = this.elements.filterSelects;
        RenderScholars.fitFilterSelectsToContent([
            scholarship,
            type,
            clearance,
            region,
            province,
        ]);
    }

    /**
     * Fetches the five filter option lists and populates the dropdowns.
     * @returns {Promise<void>}
     */
    async populateFilterSelects() {
        try {
            const options = await this.data.loadFilterOptions();
            if (!options) {
                return;
            }

            this.filterOptions = {
                scholarships: options.scholarships ?? [],
                scholarshipTypes: options.scholarshipTypes ?? [],
                clearanceStatuses: options.clearanceStatuses ?? [],
                regions: options.regions ?? [],
                provinces: options.provinces ?? [],
            };

            const { scholarship, type, clearance, region } = this.elements.filterSelects;

            RenderScholars.fillSelect(
                scholarship,
                this.filterOptions.scholarships,
                'Scholarship Programs'
            );
            RenderScholars.fillSelect(
                type,
                this.filterOptions.scholarshipTypes,
                'Program Types'
            );
            RenderScholars.fillSelect(
                clearance,
                this.filterOptions.clearanceStatuses,
                'Clearance Statuses'
            );
            RenderScholars.fillSelect(
                region,
                this.filterOptions.regions,
                'Regions',
                (option) => (option.abbreviation
                    ? option.abbreviation
                    : option.name)
            );

            this.populateProvinceSelect(this.data.filters.region);
            this.refreshFilterSelectWidths();
            RenderScholars.syncFilterSelectStates([
                scholarship,
                type,
                clearance,
                region,
                this.elements.filterSelects.province,
            ]);
        } catch (error) {
            console.error('[ScholarsPage] Failed to load filter options:', error);
        }
    }

    /**
     * Fills the province dropdown. When a region is chosen, only provinces that
     * belong to that region are shown; otherwise all provinces are listed.
     *
     * @param {string|number} regionId - Selected region ID, or '' for all regions.
     * @returns {void}
     */
    populateProvinceSelect(regionId) {
        const selectedProvince = this.data.filters.province || '';
        let provinces = this.filterOptions.provinces ?? [];

        if (regionId) {
            const regionKey = String(regionId);
            provinces = provinces.filter((province) => String(province.region_id) === regionKey);
        }

        const provinceSelect = this.elements.filterSelects.province;
        RenderScholars.fillSelect(provinceSelect, provinces, 'Provinces');
        RenderScholars.setSelectValue(provinceSelect, selectedProvince);
    }

    /**
     * Handles a change on any of the five filter dropdowns.
     * Changing the region also resets + refilters the province dropdown.
     *
     * @param {Event} event
     * @returns {Promise<void>}
     */
    async handleFilterChange(event) {
        const select = event.target.closest('select[data-role]');
        if (!select) {
            return;
        }

        const filterKey = FILTER_KEY_BY_SELECT_ROLE[select.dataset.role];
        if (!filterKey) {
            return;
        }

        const patch = { [filterKey]: select.value };

        if (filterKey === 'region') {
            // A province from a different region is no longer valid.
            patch.province = '';
        }

        this.data.setFilters(patch);

        if (filterKey === 'region') {
            this.populateProvinceSelect(select.value);
            RenderScholars.setSelectValue(this.elements.filterSelects.province, '');
        }

        RenderScholars.syncFilterSelectStates(Object.values(this.elements.filterSelects));
        this.refreshFilterSelectWidths();
        this.syncSelectionUI();
        await this.reloadFolders();
    }

    // ------------------------------------------------------------------
    // Search
    // ------------------------------------------------------------------

    /**
     * Debounces search input: waits until the user stops typing for
     * SEARCH_DEBOUNCE_MS before updating the filter and reloading folders.
     *
     * @returns {void}
     */
    handleSearchInput() {
        if (this.searchDebounceTimer) {
            clearTimeout(this.searchDebounceTimer);
        }

        this.searchDebounceTimer = setTimeout(async () => {
            this.searchDebounceTimer = null;

            const term = this.elements.searchInput?.value.trim() ?? '';
            if (term === this.data.filters.search) {
                return;
            }

            this.data.setFilter('search', term);
            this.syncSelectionUI();
            await this.reloadFolders();
        }, SEARCH_DEBOUNCE_MS);
    }

    // ------------------------------------------------------------------
    // Folders
    // ------------------------------------------------------------------

    /**
     * Fetches the folder list for the current filters and redraws the stack.
     * The old folders stay on screen until the new list arrives; if the
     * request was superseded it leaves the screen untouched.
     *
     * @returns {Promise<void>}
     */
    async reloadFolders() {
        RenderScholars.setFoldersLoading(true);

        try {
            const payload = await this.data.loadYearFolders();
            if (payload === null) {
                return; // A newer query superseded this request.
            }

            RenderScholars.hideGlobalError();
            this.unobserveAllFolderSentinels();
            RenderScholars.clearFolders(this.elements.folderStack);

            const folders = payload.years ?? [];
            RenderScholars.appendYearFolders(this.elements.folderStack, folders);

            if (folders.length === 0) {
                const search = this.data.filters.search;
                RenderScholars.showEmptyState(
                    search ? `No scholars matched "${search}".` : 'No scholars found.'
                );
            } else {
                RenderScholars.hideEmptyState();
            }

            this.syncSelectionUI();
        } catch (error) {
            console.error('[ScholarsPage] Failed to load year folders:', error);
            RenderScholars.showGlobalError(
                'Unable to load the scholar folders. Please refresh the page or try again.'
            );
        } finally {
            RenderScholars.setFoldersLoading(false);
        }
    }

    /**
     * Returns all `.year-folder-item` elements currently inside the stack.
     * @returns {HTMLElement[]}
     */
    getRenderedFolders() {
        const stack = this.elements.folderStack;
        if (!stack) {
            return [];
        }

        return Array.from(stack.children).filter(
            (child) => child.classList.contains('year-folder-item')
        );
    }

    /**
     * Finds the rendered folder element for a year.
     * @param {number|string} year
     * @returns {HTMLElement|null}
     */
    findFolderElement(year) {
        const yearKey = String(year);
        return this.getRenderedFolders().find((folderEl) => folderEl.dataset.year === yearKey) ?? null;
    }

    /**
     * Handles a delegated click inside the folder stack.
     *
     * @param {MouseEvent} event
     * @returns {Promise<void>}
     */
    async handleStackClick(event) {
        const loadMoreButton = event.target.closest('[data-role="load-more"]');
        if (loadMoreButton) {
            await this.handleLoadMoreClick(loadMoreButton.dataset.year);
            return;
        }

        const loadAllButton = event.target.closest('[data-role="load-all"]');
        if (loadAllButton) {
            await this.loadAllChunks(loadAllButton.dataset.year);
            return;
        }

        // The checkbox is handled by the delegated 'change' event instead.
        if (event.target.closest('.year-folder-checkbox')) {
            return;
        }

        // Left-click on a scholar card -> open the drawer (browser event, no server call).
        const card = event.target.closest('.scholar-grid-card[data-scholar-id]');
        if (card) {
            this.openScholarDrawer(Number(card.dataset.scholarId));
            return;
        }

        // Click on a folder header -> open/close the folder.
        const header = event.target.closest('.year-folder-header');
        if (header) {
            await this.toggleFolder(header.closest('.year-folder-item'));
        }
    }

    /**
     * Handles keyboard activation on cards and folder headers.
     * @param {KeyboardEvent} event
     * @returns {void}
     */
    handleStackKeydown(event) {
        if (event.key !== 'Enter' && event.key !== ' ') {
            return;
        }

        const card = event.target.closest('.scholar-grid-card[data-scholar-id]');
        if (card && event.target === card) {
            event.preventDefault();
            this.openScholarDrawer(Number(card.dataset.scholarId));
            return;
        }

        const header = event.target.closest('.year-folder-header');
        if (header && event.target === header) {
            event.preventDefault();
            this.toggleFolder(header.closest('.year-folder-item'));
        }
    }

    /**
     * Opens/closes one folder. Opening a folder for the first time also loads
     * its first page (21 cards).
     *
     * @param {HTMLElement|null} folderEl - `.year-folder-item`.
     * @returns {Promise<void>}
     */
    async toggleFolder(folderEl) {
        if (!folderEl) {
            return;
        }

        const year = folderEl.dataset.year;
        const willOpen = !RenderScholars.isFolderOpen(folderEl);

        RenderScholars.setFolderOpen(folderEl, willOpen);

        if (!willOpen) {
            // Closed folders are never watched and never auto-loaded.
            this.unobserveFolderSentinel(folderEl);
            RenderScholars.hideLoadMore(folderEl);
            RenderScholars.hideFolderSentinel(folderEl);
            return;
        }

        if (!this.data.hasStartedYear(year)) {
            await this.loadPageForYear(year, 1);
        } else {
            // Re-opened folder: rebuild its footer/sentinel from cached state.
            this.refreshFolderPaginationFooter(year);
        }
    }

    /**
     * Opens the scholar drawer by dispatching the browser-level Livewire event
     * that dashboard/scholar-drawer.blade.php listens to (`#[On('open-scholar-drawer')]`).
     * No HTTP round-trip is needed from this page to start it.
     *
     * @param {number} scholarId
     * @returns {void}
     */
    openScholarDrawer(scholarId) {
        if (!Number.isFinite(scholarId) || scholarId <= 0) {
            return;
        }

        if (typeof window.Livewire?.dispatch === 'function') {
            window.Livewire.dispatch('open-scholar-drawer', { scholarId });
        } else {
            console.error('[ScholarsPage] Livewire.dispatch is not available.');
        }
    }

    // ------------------------------------------------------------------
    // Selection
    // ------------------------------------------------------------------

    /**
     * Handles right-click on a scholar card: toggles its selection and
     * suppresses the browser context menu. Right-clicking elsewhere keeps the
     * normal browser menu.
     *
     * @param {MouseEvent} event
     * @returns {void}
     */
    handleStackContextMenu(event) {
        const card = event.target.closest('.scholar-grid-card[data-scholar-id]');
        if (!card) {
            return;
        }

        event.preventDefault();

        const scholarId = Number(card.dataset.scholarId);
        const isNowSelected = this.data.toggleSelection(scholarId);

        RenderScholars.markCardSelected(card, isNowSelected);
        this.syncSelectionUI();
    }

    /**
     * Handles a folder select-all checkbox change.
     * @param {Event} event
     * @returns {Promise<void>}
     */
    async handleStackChange(event) {
        const checkbox = event.target.closest('.year-folder-checkbox[data-year-checkbox]');
        if (!checkbox) {
            return;
        }

        await this.handleFolderCheckbox(checkbox);
    }

    /**
     * Selects or deselects EVERY scholar in one year. The IDs come from the
     * server (getAllScholarIds) because the browser may only have loaded the
     * first 21 cards of that folder.
     *
     * @param {HTMLInputElement} checkbox
     * @returns {Promise<void>}
     */
    async handleFolderCheckbox(checkbox) {
        const year = checkbox.dataset.yearCheckbox;
        const wantsSelected = checkbox.checked;

        checkbox.disabled = true;

        try {
            const ids = await this.data.loadYearIds(year);
            if (ids === null) {
                checkbox.checked = !wantsSelected;
                return;
            }

            if (wantsSelected) {
                this.data.selectIds(ids);
            } else {
                this.data.deselectIds(ids);
            }

            this.syncSelectionUI();
        } catch (error) {
            checkbox.checked = !wantsSelected;
            console.error(`[ScholarsPage] Failed to select scholars for year ${year}:`, error);
            RenderScholars.showGlobalError(`Unable to select the scholars for year ${year}.`);
        } finally {
            checkbox.disabled = false;
        }
    }

    /**
     * Select-all button handler. When everything is already selected it clears
     * the selection; otherwise it selects every scholar matching the filters.
     *
     * @returns {Promise<void>}
     */
    async handleSelectAllClick() {
        if (this.data.isAllSelected()) {
            this.data.clearSelection();
            this.syncSelectionUI();
            return;
        }

        const button = this.elements.selectAllBtn;
        if (button) {
            button.disabled = true;
        }

        try {
            const ids = await this.data.loadAllIds();
            if (ids === null) {
                return;
            }

            this.data.selectIds(ids);
            this.syncSelectionUI();
        } catch (error) {
            console.error('[ScholarsPage] Failed to select all scholars:', error);
            RenderScholars.showGlobalError('Unable to select all scholars. Please try again.');
        } finally {
            if (button) {
                button.disabled = false;
            }
        }
    }

    /**
     * Repaints every selection-related piece of UI:
     *   1. Folder checkboxes (only for folders whose ID list is cached;
     *      when everything is selected, all rendered folders are checked).
     *   2. Visible scholar cards.
     *   3. The batch bar / filter bar XOR swap + counters + select-all icon.
     *
     * @returns {void}
     */
    syncSelectionUI() {
        const selectedCount = this.data.selectedCount;
        const allSelected = this.data.isAllSelected();

        RenderScholars.syncSelectionChrome({
            batchBar: this.elements.batchBar,
            batchCountLabel: this.elements.batchCountLabel,
            filterBar: this.elements.filterBar,
            selectAllBtn: this.elements.selectAllBtn,
            selectAllIcon: this.elements.selectAllIcon,
        }, selectedCount, allSelected);

        for (const folderEl of this.getRenderedFolders()) {
            const year = folderEl.dataset.year;
            const cachedIds = this.data.cachedYearIds(year);

            if (!cachedIds) {
                if (allSelected) {
                    RenderScholars.setFolderSelection(folderEl, true, false);
                    continue;
                }
            }

            let selectedInYear = 0;
            for (const id of cachedIds ?? []) {
                if (this.data.isSelected(id)) {
                    selectedInYear += 1;
                }
            }

            const isFull = (cachedIds ? cachedIds.length : 0) > 0 && selectedInYear === (cachedIds ? cachedIds.length : 0);
            const isPartial = selectedInYear > 0 && !isFull;

            RenderScholars.setFolderSelection(folderEl, isFull, isPartial);
        }

        RenderScholars.syncVisibleCardSelection(this.elements.folderStack, this.data.selection);
    }

    // ------------------------------------------------------------------
    // Batch toolbar actions
    // ------------------------------------------------------------------

    /**
     * Handles clicks on the batch toolbar buttons (identified by data-role).
     * @param {MouseEvent} event
     * @returns {Promise<void>}
     */
    async handleBatchBarClick(event) {
        const button = event.target.closest('button[data-role]');
        if (!button || !this.elements.batchBar?.contains(button)) {
            return;
        }

        switch (button.dataset.role) {
            case 'deselect-all':
                this.data.clearSelection();
                this.syncSelectionUI();
                break;
            case 'print':
                await this.batchExport.open('PRINT', this.data.getSelectedIds());
                break;
            case 'download':
                await this.batchExport.open('DOWNLOAD', this.data.getSelectedIds());
                break;
            case 'move':
                await this.handleMoveScholars();
                break;
            case 'delete':
                await this.handleDeleteScholars();
                break;
            default:
                break;
        }
    }

    /**
     * Calls the backend move stub for the selected scholars.
     * @returns {Promise<void>}
     */
    async handleMoveScholars() {
        const ids = this.data.getSelectedIds();
        if (ids.length === 0) {
            return;
        }

        try {
            await this.data.moveScholars(ids);
        } catch (error) {
            console.error('[ScholarsPage] Move scholars failed:', error);
            RenderScholars.showGlobalError('Unable to move the selected scholars.');
        }
    }

    /**
     * Delete flow:
     *   1. Count linked files so the warning can show them.
     *   2. Show a SweetAlert2 confirmation.
     *   3. Call deleteScholars().
     *   4. Reset caches/selection and reload the folder list with fresh counts.
     *
     * @returns {Promise<void>}
     */
    async handleDeleteScholars() {
        const ids = this.data.getSelectedIds();
        if (ids.length === 0) {
            return;
        }

        let linkedFiles = 0;
        try {
            linkedFiles = await this.data.getNumberOfFilesLinkedToScholars(ids);
        } catch (error) {
            console.error('[ScholarsPage] Could not count linked files:', error);
        }

        const isPlural = ids.length > 1;
        const scholarWord = isPlural ? 'scholars' : 'scholar';
        const pronoun = isPlural ? 'these scholars' : 'this scholar';

        let confirmed = false;

        if (window.Swal) {
            const result = await window.Swal.fire({
                title: `Are you sure to delete ${ids.length} ${scholarWord}?`,
                html: `The ${scholarWord} has <strong style="color: #e3342f; font-size: 1.2em; text-decoration: underline;">${linkedFiles} files</strong> linked to them. By deleting ${pronoun}, all associated files will also be deleted.`,
                icon: 'warning',
                draggable: true,
                showCancelButton: true,
                confirmButtonText: 'Delete Scholar',
                cancelButtonText: 'Cancel',
                confirmButtonColor: '#d3342f',
                cancelButtonColor: '#3085d6',
            });
            confirmed = result.isConfirmed;
        } else {
            confirmed = window.confirm(`Delete ${ids.length} ${scholarWord}? This cannot be undone.`);
        }

        if (!confirmed) {
            return;
        }

        try {
            const response = await this.data.deleteScholars(ids);
            const deletedIds = Array.isArray(response?.deleted) ? response.deleted : [];

            if (deletedIds.length === 0) {
                RenderScholars.showGlobalError(
                    'The selected scholars could not be deleted. Please try again.'
                );
                return;
            }

            // Counts changed and deleted cards may be on screen: reset everything
            // (this also clears the selection) and fetch fresh folders.
            this.data.resetPaging();
            this.syncSelectionUI();
            await this.reloadFolders();

            window.Swal?.fire({
                title: 'Deleted',
                text: `${deletedIds.length} ${deletedIds.length === 1 ? 'scholar was' : 'scholars were'} deleted.`,
                icon: 'success',
                timer: 1600,
                showConfirmButton: false,
            });
        } catch (error) {
            console.error('[ScholarsPage] Failed to delete scholars:', error);
            RenderScholars.showGlobalError('Unable to delete the selected scholars.');
        }
    }

    // ------------------------------------------------------------------
    // Pagination (open folder -> 21 cards -> per-folder sentinel loads next 21 once -> button)
    // ------------------------------------------------------------------

    /**
     * Loads one page of one folder, shows skeleton cards while waiting, then
     * appends the cards and updates that folder's "load more" footer.
     *
     * @param {number|string} year
     * @param {number} page - 1-based page number.
     * @returns {Promise<object|null>} The page payload, or null if skipped/stale.
     */
    async loadPageForYear(year, page) {
        const yearKey = String(year);
        const folderEl = this.findFolderElement(yearKey);

        if (!folderEl || this.loadingYearPages.has(yearKey)) {
            return null;
        }

        this.loadingYearPages.add(yearKey);
        RenderScholars.setFolderLoading(folderEl, true);
        RenderScholars.setLoadMoreBusy(folderEl, true);

        // First page: show a full grid of placeholders. Extra pages: just 3 placeholders.
        const skeletonCount = this.data.hasStartedYear(yearKey) ? 3 : this.data.perPage;
        RenderScholars.appendSkeletons(folderEl, skeletonCount);

        try {
            const payload = await this.data.loadPage(yearKey, page);

            // Superseded by a newer filter/search -> discard silently.
            if (payload === null) {
                return null;
            }

            RenderScholars.removeSkeletons(folderEl);
            RenderScholars.appendScholarCards(folderEl, payload.scholars ?? [], yearKey);
            RenderScholars.setFolderCount(folderEl, payload.total ?? 0);

            if ((payload.total ?? 0) === 0) {
                RenderScholars.showFolderEmptyState(folderEl, yearKey);
            } else {
                RenderScholars.hideFolderEmptyState(folderEl);
            }

            this.refreshFolderPaginationFooter(yearKey);
            this.syncSelectionUI();

            return payload;
        } catch (error) {
            console.error(`[ScholarsPage] Failed to load page ${page} for year ${yearKey}:`, error);
            RenderScholars.showGlobalError('Unable to load scholars. Please try again.');
            return null;
        } finally {
            // Always clean up placeholders + busy flags, even when superseded.
            RenderScholars.removeSkeletons(folderEl);
            RenderScholars.setFolderLoading(folderEl, false);
            RenderScholars.setLoadMoreBusy(folderEl, false);
            this.loadingYearPages.delete(yearKey);
        }
    }

    /**
     * Decides what a folder's footer shows after a page finishes loading:
     *   - no more pages / not started -> hide footer + sentinel
     *   - auto-load budget left and folder is OPEN -> show the per-folder
     *     sentinel and watch it (it will auto-load only this folder once)
     *   - auto-load budget left but folder is CLOSED -> watch nothing
     *   - auto-load budget used -> hide sentinel, show "Load more" buttons
     *     (only when the folder is open)
     *
     * @param {number|string} year
     * @returns {void}
     */
    refreshFolderPaginationFooter(year) {
        const yearKey = String(year);
        const folderEl = this.findFolderElement(yearKey);
        if (!folderEl) {
            return;
        }

        const state = this.data.getYearState(yearKey);
        const isOpen = RenderScholars.isFolderOpen(folderEl);

        if (!state.started || !state.hasMore) {
            RenderScholars.hideLoadMore(folderEl);
            RenderScholars.hideFolderSentinel(folderEl);
            this.unobserveFolderSentinel(folderEl);
            return;
        }

        const scrollState = this.data.getScrollState(yearKey);
        const remaining = Math.max(0, state.total - state.loaded);

        if (scrollState.autoLoads < MAX_AUTO_LOADS_PER_FOLDER) {
            RenderScholars.hideLoadMore(folderEl);

            if (isOpen) {
                this.observeFolderSentinel(folderEl);
            } else {
                RenderScholars.hideFolderSentinel(folderEl);
                this.unobserveFolderSentinel(folderEl);
            }
            return;
        }

        RenderScholars.hideFolderSentinel(folderEl);
        this.unobserveFolderSentinel(folderEl);

        if (isOpen) {
            RenderScholars.showLoadMore(folderEl, yearKey, remaining);
        } else {
            RenderScholars.hideLoadMore(folderEl);
        }
    }

    /**
     * Handles a click on the "Load more" button of a folder.
     * @param {number|string} year
     * @returns {Promise<void>}
     */
    async handleLoadMoreClick(year) {
        const yearKey = String(year);
        const folderEl = this.findFolderElement(yearKey);
        if (!folderEl) {
            return;
        }

        const state = this.data.getYearState(yearKey);

        if (!state.hasMore) {
            RenderScholars.hideLoadMore(folderEl);
            return;
        }

        await this.loadPageForYear(yearKey, state.nextPage);
    }

    /**
     * Loads ALL remaining pages of one folder (the "Load all remaining" button).
     * Each page is requested asynchronously one after another; every page is
     * rendered immediately when its response arrives, so the user sees cards
     * appear batch by batch instead of waiting for everything.
     *
     * @param {number|string} year
     * @returns {Promise<void>}
     */
    async loadAllChunks(year) {
        const yearKey = String(year);
        const folderEl = this.findFolderElement(yearKey);

        if (!folderEl || this.bulkLoadingYears.has(yearKey)) {
            return;
        }

        this.bulkLoadingYears.add(yearKey);

        try {
            let state = this.data.getYearState(yearKey);

            while (state.hasMore) {
                const payload = await this.loadPageForYear(yearKey, state.nextPage);

                if (payload === null) {
                    break; // Superseded or request failed.
                }

                state = this.data.getYearState(yearKey);
            }

            RenderScholars.hideLoadMore(folderEl);
        } finally {
            this.bulkLoadingYears.delete(yearKey);
        }
    }

    // ------------------------------------------------------------------
    // Browser download (called by batch-export when the ZIP URL is ready)
    // ------------------------------------------------------------------

    /**
     * Creates the `<a>` tag through render.js, appends it, clicks it, and
     * removes it so the browser starts downloading the signed ZIP URL.
     *
     * @param {string} downloadUrl - Signed stream URL returned by the export job.
     * @param {string} fileName - Suggested file name.
     * @returns {void}
     */
    triggerBrowserDownload(downloadUrl, fileName = 'Scholar_Information.zip') {
        if (!downloadUrl) {
            return;
        }

        const link = RenderScholars.createDownloadLink(downloadUrl, fileName);
        document.body.appendChild(link);
        link.click();
        link.remove();
    }
}

