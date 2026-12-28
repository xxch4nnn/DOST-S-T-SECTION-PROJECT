/**
 * ============================================================================
 * FILE: index.js  (Dashboard file search — orchestrator)
 * ============================================================================
 *
 * WHAT THIS FILE IS
 *   The "manager" of the dashboard search bar. It is the only file that
 *   coordinates the other modules:
 *
 *     - data.js   -> sends the cleaned search string to the Livewire component
 *     - render.js -> builds and updates the DOM rows
 *
 *   In short: data.js fetches, render.js draws, index.js decides WHEN and WHAT
 *   to fetch/draw based on the user's typing, keyboard and clicks.
 *
 * WHY THE INPUT HAS NO `wire:model`
 *   The search term lives entirely in this file. Typing only updates a local
 *   variable and a debounce timer, so the browser never contacts Laravel on
 *   every keystroke — one request is made after the user stops typing
 *   (SEARCH_DEBOUNCE_MS). This replaces the old
 *   `wire:model.live.debounce.400ms="query"` binding.
 *
 * HOW THE PAGE STARTS
 *   resources/js/app.js registers a Livewire `component.init` hook. When the
 *   `dashboard.file-search` component mounts, app.js lazily imports this module,
 *   creates one FileSearch instance and calls `boot()`. On navigation away,
 *   Livewire's cleanup callback calls `destroy()`, which removes every listener
 *   and the pending debounce timer.
 *
 * SCHOLAR VS ADMIN FILES
 *   The dashboard has two category tabs (Scholarship Files / Administrative
 *   Files). `syncActiveSourceFromTab()` reads the tab that is active on load and
 *   `handleCategoryChanged()` follows the Livewire `category-changed` browser
 *   event, so the same input queries the right endpoint. data.js records the
 *   source in its FileSearchSource enum and render.js stamps it on every row as
 *   `data-result-type`, which is what `handleResultsClick()` uses to open either
 *   the scholar drawer or the administrative file drawer.
 *
 * EVENT LISTENERS
 *   Every listener is created as a named constant and stored in `this.listeners`
 *   through `registerListener()`. `destroy()` loops through that array and calls
 *   removeEventListener for each one, so no listener can leak.
 *
 * FILES THAT DEPEND ON THIS FILE
 *   - resources/js/app.js (lazy-imports and boots it)
 *   Nothing here is imported by the Blade file directly; the blade only provides
 *   the static shell this file binds to.
 *
 * @author Waks (@WakenMac) — implemented with OpenCode (AI pair programmer)
 * @created 2026-12-18
 * @updated 2026-12-18
 */

import FileSearchData, { FileSearchSource } from './data.js';
import RenderFileSearch from './render.js';

/** Wait time after the last keystroke before searching (milliseconds). */
const SEARCH_DEBOUNCE_MS = 400;

/**
 * Maps the dashboard category tab slug to the search source.
 * `category-tabs.blade.php` dispatches `category-changed` with these slugs.
 */
const CATEGORY_TO_SOURCE = Object.freeze({
    scholarship: FileSearchSource.SCHOLARS,
    administrative: FileSearchSource.ADMIN,
});

export class FileSearch {
    /**
     * @param {HTMLElement} el - The Livewire component root element (`component.el`).
     * @param {object} component - The Livewire JS component instance.
     */
    constructor(el, component) {
        this.el = el;
        this.component = component;

        /** @type {FileSearchData} Livewire requests + stale-response guard. */
        this.data = new FileSearchData(component);

        /** @type {Object<string, HTMLElement|null>} Static shell elements collected in prepareElements(). */
        this.elements = {};

        /**
         * Registry of every DOM listener attached by this file.
         * @type {Array<{target: EventTarget, type: string, handler: EventListener, options: object|undefined}>}
         */
        this.listeners = [];

        /** @type {number|null} Pending search debounce timer. */
        this.searchDebounceTimer = null;

        /** @type {string} The search term currently rendered/requested. */
        this.currentTerm = '';

        /** @type {string} Endpoint the search bar is currently pointed at. */
        this.activeSource = FileSearchSource.SCHOLARS;

        /** @type {HTMLElement|null} Row highlighted by the arrow keys. */
        this.activeItem = null;
    }

    // ------------------------------------------------------------------
    // Boot / destroy
    // ------------------------------------------------------------------

    /**
     * Entry point called by resources/js/app.js right after the component mounts.
     *
     * @returns {void}
     */
    boot() {
        // Connection check: if you see this line in the browser console
        // (F12 -> Console), the app.js -> index.js -> blade wiring works.
        console.info(
            '[FileSearch] Connected: resources/js/app.js -> file-search/index.js -> component "dashboard.file-search".'
        );
        this.el.dataset.fileSearchBooted = 'true';

        this.initializePage();
    }

    /**
     * Single place that orchestrates start-up.
     *
     * @returns {void}
     */
    initializePage() {
        this.prepareElements();
        this.instantiateListeners();
        this.syncActiveSourceFromTab();
    }

    /**
     * Collects references to the static shell rendered by file-search.blade.php.
     *
     * @returns {void}
     */
    prepareElements() {
        this.elements = RenderFileSearch.prepareElements(this.el);

        if (!this.elements.list) {
            console.error('[FileSearch] [data-role="search-results"] was not found in the blade view.');
        }
        if (!this.elements.input) {
            console.error('[FileSearch] [data-role="file-search-input"] was not found in the blade view.');
        }
    }

    /**
     * Removes everything this page created: listeners, the debounce timer and the
     * keyboard highlight. Called by Livewire's cleanup hook on navigation away.
     *
     * @returns {void}
     */
    destroy() {
        this.removeAllListeners();

        if (this.searchDebounceTimer) {
            clearTimeout(this.searchDebounceTimer);
            this.searchDebounceTimer = null;
        }

        this.activeItem = null;
        delete this.el.dataset.fileSearchBooted;
    }

    // ------------------------------------------------------------------
    // Listener registry (every listener is named and removable)
    // ------------------------------------------------------------------

    /**
     * Attaches a listener and stores the exact reference needed to remove it.
     *
     * @param {EventTarget|null} target - Element (or document/window) to listen on.
     * @param {string} type - Event name, e.g. 'input'.
     * @param {EventListener} handler - The named handler constant.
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
     * Single entry point that wires every event listener for the search bar.
     * @returns {void}
     */
    instantiateListeners() {
        const { input, list, clearHistoryBtn } = this.elements;

        // Typing in the search box -> debounced query (no Livewire round-trip).
        const onSearchInput = () => this.handleSearchInput();

        // Native "clear" affordance of <input type="search"> (future-proof).
        const onSearchEvent = () => this.handleSearchInput();

        // Focus/blur only change the icon state; closing is click-away driven so
        // clicking a result row never hides the list before the click lands.
        const onFocus = () => this.handleFocus();
        const onBlur = () => RenderFileSearch.setFocused(this.elements, false);

        // Arrow keys / Escape / Enter inside the search box.
        const onInputKeydown = (event) => this.handleInputKeydown(event);

        // Delegated handlers for rows injected later by render.js.
        const onResultsClick = (event) => this.handleResultsClick(event);
        const onResultsKeydown = (event) => this.handleResultsKeydown(event);

        // Click outside the search bar closes the dropdown.
        const onDocumentClick = (event) => this.handleDocumentClick(event);

        // The dashboard category tabs tell us which endpoint to query.
        const onCategoryChanged = (event) => this.handleCategoryChanged(event);

        // Legacy recent-search affordance (#85).
        const onClearHistoryClick = () => this.handleClearHistory();

        this.registerListener(input, 'input', onSearchInput);
        this.registerListener(input, 'search', onSearchEvent);
        this.registerListener(input, 'focus', onFocus);
        this.registerListener(input, 'blur', onBlur);
        this.registerListener(input, 'keydown', onInputKeydown);
        this.registerListener(list, 'click', onResultsClick);
        this.registerListener(list, 'keydown', onResultsKeydown);
        this.registerListener(document, 'click', onDocumentClick);
        this.registerListener(window, 'category-changed', onCategoryChanged);
        this.registerListener(clearHistoryBtn, 'click', onClearHistoryClick);
    }

    // ------------------------------------------------------------------
    // Category routing (scholar files vs administrative files)
    // ------------------------------------------------------------------

    /**
     * Reads the dashboard tab that is active on page load so the first query
     * already targets the right endpoint. Falls back to scholars, which is the
     * default tab (`activeCategory = 'scholarship'`).
     *
     * @returns {void}
     */
    syncActiveSourceFromTab() {
        const activeTab = document.querySelector('.category-tab--active');

        if (!activeTab) {
            return;
        }

        const rawCategory = String(activeTab.dataset.category ?? activeTab.textContent ?? '')
            .trim()
            .toLowerCase();

        if (CATEGORY_TO_SOURCE[rawCategory]) {
            this.activeSource = CATEGORY_TO_SOURCE[rawCategory];
            return;
        }

        if (rawCategory.includes('administrat')) {
            this.activeSource = FileSearchSource.ADMIN;
        }
    }

    /**
     * Follows the Livewire `category-changed` event dispatched by
     * dashboard/category-tabs.blade.php and re-runs the current term against the
     * newly selected category.
     *
     * @param {CustomEvent} event - `event.detail.category` is 'scholarship' | 'administrative'.
     * @returns {void}
     */
    handleCategoryChanged(event) {
        const detail = Array.isArray(event.detail) ? event.detail[0] : event.detail;
        const source = CATEGORY_TO_SOURCE[String(detail?.category ?? '').toLowerCase()];

        if (!source || source === this.activeSource) {
            return;
        }

        this.activeSource = source;

        if (this.currentTerm !== '') {
            this.runSearch(this.currentTerm);
        }
    }

    // ------------------------------------------------------------------
    // Search
    // ------------------------------------------------------------------

    /**
     * Debounces search input: waits until the user stops typing for
     * SEARCH_DEBOUNCE_MS before asking the server.
     *
     * @returns {void}
     */
    handleSearchInput() {
        if (this.searchDebounceTimer) {
            clearTimeout(this.searchDebounceTimer);
        }

        this.searchDebounceTimer = setTimeout(() => {
            this.searchDebounceTimer = null;

            const term = this.elements.input?.value.trim() ?? '';
            this.runSearch(term);
        }, SEARCH_DEBOUNCE_MS);
    }

    /**
     * Sends one search to the endpoint that matches the active category and
     * renders whatever comes back — unless a newer term superseded it.
     *
     * @param {string} term - Raw search text.
     * @returns {Promise<void>}
     */
    async runSearch(term) {
        const normalized = String(term ?? '').trim();

        this.currentTerm = normalized;
        this.clearActiveItem();

        if (normalized === '') {
            RenderFileSearch.clearResults(this.elements.list);
            this.closeDropdown();
            return;
        }

        RenderFileSearch.showLoading(this.elements.list);
        this.openDropdown();

        try {
            const payload = this.activeSource === FileSearchSource.ADMIN
                ? await this.data.searchAdminFiles(normalized)
                : await this.data.searchScholars(normalized);

            // Superseded by a newer query -> discard silently.
            if (payload === null) {
                return;
            }

            // The user kept typing while this answer was travelling.
            if (this.currentTerm !== normalized) {
                return;
            }

            RenderFileSearch.clearResults(this.elements.list);

            if (payload.results.length === 0) {
                RenderFileSearch.showEmptyState(this.elements.list);
            } else {
                RenderFileSearch.appendSearchResults(this.elements.list, payload.results, payload.source);
            }

            this.openDropdown();
        } catch (error) {
            console.error('[FileSearch] Search failed:', error);
            RenderFileSearch.clearResults(this.elements.list);
            RenderFileSearch.showEmptyState(
                this.elements.list,
                'Search is unavailable right now. Please try again.'
            );
            this.openDropdown();
        }
    }

    /**
     * @returns {void}
     */
    openDropdown() {
        RenderFileSearch.setDropdownOpen(this.elements, true);
    }

    /**
     * @returns {void}
     */
    closeDropdown() {
        RenderFileSearch.setDropdownOpen(this.elements, false);
        this.clearActiveItem();
    }

    /**
     * Focus only re-opens the list when there is already something to show.
     *
     * @returns {void}
     */
    handleFocus() {
        RenderFileSearch.setFocused(this.elements, true);

        const hasResults = (this.elements.list?.childElementCount ?? 0) > 0;

        if (hasResults && this.currentTerm !== '') {
            this.openDropdown();
        }
    }

    // ------------------------------------------------------------------
    // Result interaction
    // ------------------------------------------------------------------

    /**
     * Delegated click on the results list.
     *
     * `event.target.closest('[data-result-type]')` is what makes this work for
     * rows created after the listener was attached, and `data-result-type`
     * decides which drawer opens.
     *
     * @param {MouseEvent} event
     * @returns {void}
     */
    handleResultsClick(event) {
        // Legacy recent-search removal (#85) takes precedence over opening.
        const clearButton = event.target.closest('[data-role="clear-recent-search"]');

        if (clearButton) {
            event.stopPropagation();
            this.handleClearRecentSearch(clearButton);
            return;
        }

        const item = event.target.closest('[data-result-type]');

        if (!item) {
            return;
        }

        this.activateResultItem(item);
    }

    /**
     * Keyboard activation for rows (they are tabbable).
     *
     * @param {KeyboardEvent} event
     * @returns {void}
     */
    handleResultsKeydown(event) {
        if (event.key !== 'Enter' && event.key !== ' ') {
            return;
        }

        const item = event.target.closest('[data-result-type]');

        if (!item || event.target !== item) {
            return;
        }

        event.preventDefault();
        this.activateResultItem(item);
    }

    /**
     * Routes one row to the drawer that matches its `data-result-type`.
     *
     * @param {HTMLElement} item
     * @returns {void}
     */
    activateResultItem(item) {
        if (!item) {
            return;
        }

        // The chosen drawer takes over the screen; keep the term in the input
        // so focusing it again re-opens the same list.
        this.closeDropdown();

        if (item.dataset.resultType === FileSearchSource.ADMIN) {
            this.openAdminFileDrawer(String(item.dataset.recordId ?? '').trim());
            return;
        }

        this.openScholarDrawer(Number(item.dataset.scholarId ?? 0));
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
            console.error('[FileSearch] Livewire.dispatch is not available.');
        }
    }

    /**
     * Opens the administrative file drawer (`#[On('open-admin-file-drawer')]`).
     *
     * @param {string|number} recordId
     * @returns {void}
     */
    openAdminFileDrawer(recordId) {
        const id = String(recordId ?? '').trim();

        if (id === '') {
            return;
        }

        if (typeof window.Livewire?.dispatch === 'function') {
            window.Livewire.dispatch('open-admin-file-drawer', { recordId: id });
        } else {
            console.error('[FileSearch] Livewire.dispatch is not available.');
        }
    }

    /**
     * Arrow keys move a highlight through the rows, Enter opens the highlighted
     * one and Escape closes the list. Everything stays inside the input, so the
     * keyboard flow never needs to leave the search bar.
     *
     * @param {KeyboardEvent} event
     * @returns {void}
     */
    handleInputKeydown(event) {
        if (event.key === 'Escape') {
            event.preventDefault();
            this.closeDropdown();
            return;
        }

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            this.moveActiveItem(1);
            return;
        }

        if (event.key === 'ArrowUp') {
            event.preventDefault();
            this.moveActiveItem(-1);
            return;
        }

        if (event.key === 'Enter' && this.activeItem) {
            event.preventDefault();
            this.activateResultItem(this.activeItem);
        }
    }

    /**
     * Moves the keyboard highlight by one row (wraps around both ends).
     *
     * @param {number} step - 1 for down, -1 for up.
     * @returns {void}
     */
    moveActiveItem(step) {
        const items = RenderFileSearch.getResultItems(this.elements.list);

        if (items.length === 0) {
            return;
        }

        const currentIndex = items.indexOf(this.activeItem);
        let nextIndex = currentIndex === -1
            ? (step > 0 ? 0 : items.length - 1)
            : currentIndex + step;

        if (nextIndex < 0) {
            nextIndex = items.length - 1;
        } else if (nextIndex >= items.length) {
            nextIndex = 0;
        }

        this.activeItem = items[nextIndex];
        RenderFileSearch.setActiveItem(this.elements.list, this.activeItem);
    }

    /**
     * @returns {void}
     */
    clearActiveItem() {
        this.activeItem = null;
        RenderFileSearch.setActiveItem(this.elements.list, null);
    }

    /**
     * Closes the dropdown when the user clicks anywhere outside the search bar.
     *
     * @param {MouseEvent} event
     * @returns {void}
     */
    handleDocumentClick(event) {
        if (!this.el.contains(event.target)) {
            this.closeDropdown();
        }
    }

    // ------------------------------------------------------------------
    // Legacy recent searches (#85)
    // ------------------------------------------------------------------

    /**
     * Clears the (still mocked) recent-search history and empties the list.
     *
     * @returns {Promise<void>}
     */
    async handleClearHistory() {
        try {
            await this.data.clearRecentSearches();
        } catch (error) {
            console.error('[FileSearch] Failed to clear recent searches:', error);
        }

        RenderFileSearch.hideClearHistory(this.elements.clearHistoryBtn);
        RenderFileSearch.clearResults(this.elements.list);
        this.closeDropdown();
    }

    /**
     * Removes one recent-search row and asks the server to forget it.
     *
     * @param {HTMLElement} buttonEl - `[data-role="clear-recent-search"]`.
     * @returns {Promise<void>}
     */
    async handleClearRecentSearch(buttonEl) {
        const id = Number(buttonEl?.dataset?.recentId ?? 0);

        try {
            if (id > 0) {
                await this.data.clearRecentSearch(id);
            }
        } catch (error) {
            console.error('[FileSearch] Failed to clear the recent search:', error);
        }

        buttonEl?.closest('.search-result-item')?.remove();
    }
}
