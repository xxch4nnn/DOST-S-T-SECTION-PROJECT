/**
 * ============================================================================
 * FILE: data.js
 * ============================================================================
 *
 * WHAT THIS FILE IS
 *   The "data + cache" layer for the Scholars Directory page. It is the ONLY
 *   file that talks to the Laravel backend (through Livewire's `$wire`) and
 *   the ONLY file that remembers what the server already sent us.
 *
 *   In simple terms, think of it as the page's notebook:
 *     1. It holds the current search/filter values.
 *     2. It asks the server for folder counts, scholar pages, scholar IDs,
 *        filter dropdown options, and batch export actions.
 *     3. It remembers ("caches") those answers in browser memory so we do not
 *        ask the same question twice.
 *     4. It remembers which scholars are currently selected.
 *
 * WHY IT IS CALLED "data" AND NOT "api" OR "cache"
 *   The original design had two files (api.js + cache.js). They were merged
 *   here because an API call and its cache are two halves of the same job:
 *   fetching data and remembering it. That also gives one single place that
 *   owns `this.generation` (explained below).
 *
 * FILES THAT DEPEND ON THIS FILE
 *   - resources/js/scholars/index.js        (creates one instance; calls everything)
 *   - resources/js/scholars/batch-export.js (uses the batch export request methods)
 *   Both are imported by resources/js/scholars/index.js, which itself is imported
 *   by resources/js/app.js. Nothing here touches the DOM directly.
 *
 * IMPORTANT IDEA: `generation` (the stale-answer guard)
 *   Every time the user changes a search/filter (or deletes scholars) we bump
 *   `this.generation` by one. Whenever a request starts we remember the number
 *   we had at that moment. When the answer comes back, we check the number
 *   again: if it changed while we waited, the answer is for an OLD search and
 *   is thrown away (returns null). If it did not change, the answer is current.
 *
 * @author Waks (@WakenMac) — implemented with OpenCode (AI pair programmer)
 * @created 2026-12-17
 * @updated 2026-12-17
 */

/**
 * Default number of scholar cards fetched per request.
 * 21 = 7 rows of 3 cards on a desktop screen ("done in threes").
 * @type {number}
 */
const DEFAULT_PER_PAGE = 21;

/**
 * All filter keys the backend understands. Any other key passed to setFilters()
 * is ignored so a typo or stray property can never leak into a request.
 * @type {string[]}
 */
const FILTER_KEYS = [
    'search',
    'scholarship',
    'scholarship_type',
    'clearance',
    'region',
    'province',
];

/**
 * Creates a brand-new, empty filter object.
 * @returns {{search: string, scholarship: string, scholarship_type: string, clearance: string, region: string, province: string}}
 */
function createEmptyFilters() {
    return {
        search: '',
        scholarship: '',
        scholarship_type: '',
        clearance: '',
        region: '',
        province: '',
    };
}

/**
 * Converts any list of IDs into a clean array of positive numbers.
 * IDs can arrive from the server or DOM as strings ("12"); the selection
 * Set must always store numbers so "12" and 12 never count as two entries.
 * @param {Array<number|string>} ids
 * @returns {number[]}
 */
function toNumberArray(ids) {
    if (!Array.isArray(ids)) {
        return [];
    }

    return ids
        .map((value) => Number(value))
        .filter((value) => Number.isFinite(value) && value > 0);
}

export default class ScholarsData {
    /**
     * @param {object} component - The Livewire JS component instance (passed by app.js hook).
     * @param {number} [perPage=DEFAULT_PER_PAGE] - How many scholar cards to request per page.
     */
    constructor(component, perPage = DEFAULT_PER_PAGE) {
        /** @type {object} Livewire's `$wire` helper used to call PHP methods. */
        this.wire = component.$wire;

        /** @type {number} Logged-in user ID, read from the `data-user-id` attribute on the page root. */
        const userIdHost = component.el?.dataset?.userId !== undefined
            ? component.el
            : (component.el?.closest?.('[data-user-id]')
                ?? component.el?.querySelector?.('[data-user-id]'));
        this.userId = Number(userIdHost?.dataset?.userId ?? 0);

        /** @type {object} Current search/filter values sent to the server. */
        this.filters = createEmptyFilters();

        /** @type {number} Cards requested per page. */
        this.perPage = perPage;

        /**
         * Incremented whenever the user changes the query (or deletes scholars).
         * Used by _guarded() to detect and discard outdated responses.
         * @type {number}
         */
        this.generation = 0;

        /**
         * Page cache. Key is `"<year>|<page>"`.
         * Value is the full payload from getScholarsForYear().
         * @type {Map<string, object>}
         */
        this.pages = new Map();

        /**
         * Per-folder paging state.
         * Key is the year as a string ("2026").
         * Value is `{ started, nextPage, hasMore, total, loaded }`.
         * @type {Map<string, {started: boolean, nextPage: number, hasMore: boolean, total: number, loaded: number}>}
         */
        this.yearState = new Map();

        /**
         * Per-folder scholar ID cache (IDs only, no personal data).
         * Key is the year as a string ("2026").
         * Value is an array of numbers.
         * @type {Map<string, number[]>}
         */
        this.yearIdsCache = new Map();

        /**
         * Per-folder scroll/auto-load state, used to stop endless auto-loading.
         * Key is the year as a string ("2026").
         * Value is `{ autoLoads: number }` = how many pages were auto-loaded
         * by the scroll sentinel for this folder (NOT counting page 1).
         * Cleared by resetPaging().
         * @type {Map<string, {autoLoads: number}>}
         */
        this.scrollState = new Map();

        /**
         * Cached "all scholar IDs matching the current filters".
         * @type {number[]|null}
         */
        this.allIdsCache = null;

        /**
         * Folder summaries from the latest getYearFolders() call.
         * @type {Array<{year: number, total: number, cleared: number}>}
         */
        this.yearFolders = [];

        /**
         * Total scholars matching the current filters (all years).
         * @type {number}
         */
        this.totalCount = 0;

        /**
         * Total cleared scholars matching the current filters (all years).
         * @type {number}
         */
        this.totalCleared = 0;

        /**
         * Flat set of selected scholar IDs (numbers only).
         * Flat instead of grouped per year because the batch actions only need
         * one list of IDs.
         * @type {Set<number>}
         */
        this.selection = new Set();
    }

    // ------------------------------------------------------------------
    // Request guard + cache reset
    // ------------------------------------------------------------------

    /**
     * Runs a server request and throws the result away if the generation
     * changed while the request was in flight.
     *
     * The newest request always carries the latest generation number, so it
     * always survives. Only outdated answers become `null`.
     *
     * @template T
     * @param {() => Promise<T>} requestFn - Function that performs the actual request.
     * @returns {Promise<T|null>} The result, or null when the answer is stale.
     */
    async _guarded(requestFn) {
        const generationAtStart = this.generation;
        const result = await requestFn();

        if (generationAtStart !== this.generation) {
            return null;
        }

        return result;
    }

    /**
     * Updates one or more filter values and then forgets all cached results.
     * A new query means every cached page, folder state, ID list and selection
     * belongs to the old query, so all of it is cleared.
     *
     * @param {object} patch - Partial filter object, e.g. `{ search: 'dela' }`.
     * @returns {void}
     */
    setFilters(patch) {
        for (const key of FILTER_KEYS) {
            if (Object.prototype.hasOwnProperty.call(patch, key)) {
                this.filters[key] = patch[key] === null || patch[key] === undefined
                    ? ''
                    : String(patch[key]);
            }
        }

        this.resetPaging();
    }

    /**
     * Convenience wrapper to change exactly one filter.
     * @param {string} key - One of FILTER_KEYS.
     * @param {string} value - New value.
     * @returns {void}
     */
    setFilter(key, value) {
        this.setFilters({ [key]: value });
    }

    /**
     * "Burns the notebook": bumps the generation (so in-flight answers are
     * discarded), clears every cache map, and clears the selection.
     *
     * Named `resetPaging` for historical reasons; it resets everything that is
     * tied to the current query or paging, not only the page cache.
     *
     * @returns {void}
     */
    resetPaging() {
        this.generation += 1;
        this.pages.clear();
        this.yearState.clear();
        this.yearIdsCache.clear();
        this.scrollState.clear();
        this.allIdsCache = null;

        // A new search/filter or a deletion starts a fresh selection.
        this.selection.clear();
    }

    // ------------------------------------------------------------------
    // Server requests (folders, pages, IDs, filter options)
    // ------------------------------------------------------------------

    /**
     * Fetches the list of year folders (counts + cleared counts) for the
     * current filters, and stores the summary in this instance.
     *
     * @returns {Promise<object|null>} The folder payload, or null if stale.
     */
    async loadYearFolders() {
        const payload = await this._guarded(() => this.wire.getYearFolders(this.filters));
        if (payload === null) {
            return null;
        }

        const years = Array.isArray(payload.years) ? payload.years : [];
        this.yearFolders = years.map((row) => ({
            year: Number(row.year ?? row.year_of_award ?? 0),
            total: Number(row.total ?? 0),
            cleared: Number(row.cleared ?? row.total_cleared ?? 0),
        }));
        this.totalCount = Number(payload.total ?? 0);
        this.totalCleared = Number(payload.totalCleared ?? 0);

        return {
            ...payload,
            years: this.yearFolders,
        };
    }

    /**
     * Fetches ALL scholar IDs in one year that match the current filters.
     * Used when the user ticks a folder checkbox. The result is memoised so
     * the same year is only requested once per query.
     *
     * @param {number|string} year - Award year.
     * @returns {Promise<number[]|null>} Array of IDs, or null if stale.
     */
    async loadYearIds(year) {
        const key = String(year);

        if (this.yearIdsCache.has(key)) {
            return this.yearIdsCache.get(key);
        }

        const ids = await this._guarded(() => this.wire.getAllScholarIds(this.filters, key));
        if (ids === null) {
            return null;
        }

        const cleanIds = toNumberArray(ids);
        this.yearIdsCache.set(key, cleanIds);

        return cleanIds;
    }

    /**
     * Fetches ALL scholar IDs matching the current filters across every year.
     * Used by the "select all" button. Memoised in `allIdsCache`.
     *
     * @returns {Promise<number[]|null>} Array of IDs, or null if stale.
     */
    async loadAllIds() {
        if (this.allIdsCache !== null) {
            return this.allIdsCache;
        }

        const ids = await this._guarded(() => this.wire.getAllScholarIds(this.filters, null));
        if (ids === null) {
            return null;
        }

        this.allIdsCache = toNumberArray(ids);

        return this.allIdsCache;
    }

    /**
     * Reads the cached IDs for one year WITHOUT firing a request.
     * Returns null when the IDs for that year were never fetched, which tells
     * the UI "we cannot know this folder's checkbox state yet".
     *
     * @param {number|string} year
     * @returns {number[]|null}
     */
    cachedYearIds(year) {
        return this.yearIdsCache.get(String(year)) ?? null;
    }

    /**
     * Builds the cache key for one year/page pair.
     * @param {number|string} year
     * @param {number} page
     * @returns {string}
     */
    _pageKey(year, page) {
        return `${year}|${page}`;
    }

    /**
     * Returns an already-cached page payload, or null.
     * @param {number|string} year
     * @param {number} page
     * @returns {object|null}
     */
    getCachedPage(year, page) {
        return this.pages.get(this._pageKey(year, page)) ?? null;
    }

    /**
     * Loads one page of scholars for a year (or returns the cached copy) and
     * updates that year's paging state (nextPage, hasMore, total, loaded).
     *
     * @param {number|string} year
     * @param {number} page - 1-based page number.
     * @returns {Promise<object|null>} Payload `{year, page, perPage, total, hasMore, scholars}`, or null if stale.
     */
    async loadPage(year, page) {
        const key = this._pageKey(year, page);

        if (this.pages.has(key)) {
            return this.pages.get(key);
        }

        const payload = await this._guarded(
            () => this.wire.getScholarsForYear(year, this.filters, page, this.perPage)
        );

        if (payload === null) {
            return null;
        }

        this.pages.set(key, payload);

        const yearKey = String(year);
        const previous = this.yearState.get(yearKey) ?? {
            started: false,
            nextPage: 1,
            hasMore: true,
            total: 0,
            loaded: 0,
        };

        this.yearState.set(yearKey, {
            started: true,
            nextPage: Math.max(previous.nextPage, Number(page) + 1),
            hasMore: Boolean(payload.hasMore),
            total: Number(payload.total ?? previous.total ?? 0),
            loaded: previous.loaded + (Array.isArray(payload.scholars) ? payload.scholars.length : 0),
        });

        return payload;
    }

    /**
     * Reads the paging state of one folder. Returns a safe default object when
     * the folder was never loaded, so callers never need null checks.
     *
     * @param {number|string} year
     * @returns {{started: boolean, nextPage: number, hasMore: boolean, total: number, loaded: number}}
     */
    getYearState(year) {
        return this.yearState.get(String(year)) ?? {
            started: false,
            nextPage: 1,
            hasMore: true,
            total: 0,
            loaded: 0,
        };
    }

    /**
     * @param {number|string} year
     * @returns {boolean} True once page 1 for this year has been loaded.
     */
    hasStartedYear(year) {
        return Boolean(this.yearState.get(String(year))?.started);
    }

    /**
     * Reads (and lazily creates) the scroll state of one folder.
     * autoLoads counts how many pages the scroll sentinel has auto-loaded
     * for this folder. `resetPaging()` deletes the whole map.
     *
     * @param {number|string} year
     * @returns {{autoLoads: number}}
     */
    getScrollState(year) {
        const key = String(year);

        if (!this.scrollState.has(key)) {
            this.scrollState.set(key, { autoLoads: 0 });
        }

        return this.scrollState.get(key);
    }

    /**
     * Fetches the option lists for the five filter dropdowns.
     * @returns {Promise<object|null>} Options object or null on failure.
     */
    async loadFilterOptions() {
        return await this.wire.getSelectFilterOptions();
    }

    /**
     * Force-deletes the given scholars on the server.
     * Not guarded: a deletion must complete even if the user changes filters
     * at the same time.
     *
     * @param {number[]} scholarIds
     * @returns {Promise<{deleted: number[], years: Object<string, number>}>}
     */
    async deleteScholars(scholarIds) {
        return await this.wire.deleteScholars(scholarIds);
    }

    // ------------------------------------------------------------------
    // Selection (flat Set<number>)
    // ------------------------------------------------------------------

    /**
     * Adds one scholar ID to the selection.
     * @param {number|string} id
     * @returns {void}
     */
    selectId(id) {
        const numericId = Number(id);
        if (Number.isFinite(numericId) && numericId > 0) {
            this.selection.add(numericId);
        }
    }

    /**
     * Adds many scholar IDs to the selection.
     * @param {Array<number|string>} ids
     * @returns {void}
     */
    selectIds(ids) {
        for (const id of toNumberArray(ids)) {
            this.selection.add(id);
        }
    }

    /**
     * Removes many scholar IDs from the selection.
     * @param {Array<number|string>} ids
     * @returns {void}
     */
    deselectIds(ids) {
        for (const id of toNumberArray(ids)) {
            this.selection.delete(id);
        }
    }

    /**
     * Toggles one scholar ID.
     * @param {number|string} id
     * @returns {boolean} True if the scholar is selected AFTER the toggle.
     */
    toggleSelection(id) {
        const numericId = Number(id);

        if (!Number.isFinite(numericId) || numericId <= 0) {
            return false;
        }

        if (this.selection.has(numericId)) {
            this.selection.delete(numericId);
            return false;
        }

        this.selection.add(numericId);
        return true;
    }

    /**
     * Empties the selection.
     * @returns {void}
     */
    clearSelection() {
        this.selection.clear();
    }

    /**
     * @param {number|string} id
     * @returns {boolean}
     */
    isSelected(id) {
        return this.selection.has(Number(id));
    }

    /**
     * @returns {number[]} A plain array of the selected scholar IDs.
     */
    getSelectedIds() {
        return Array.from(this.selection);
    }

    /**
     * @returns {number} How many scholars are selected.
     */
    get selectedCount() {
        return this.selection.size;
    }

    /**
     * True when every scholar matching the current filters is selected.
     * @returns {boolean}
     */
    isAllSelected() {
        return this.totalCount > 0 && this.selection.size >= this.totalCount;
    }

    // ------------------------------------------------------------------
    // Batch export / audit requests (used by batch-export.js)
    // ------------------------------------------------------------------

    /**
     * @param {number[]} scholarIds
     * @returns {Promise<string[]>} Names of file types available for the selected scholars.
     */
    async getAvailableFileTypes(scholarIds) {
        return await this.wire.getAvailableFileTypes(scholarIds);
    }

    /**
     * @param {number[]} sortedScholarIds - Scholar IDs sorted descending.
     * @param {{fileTypes: string[], includeInformation: boolean, allSelected: boolean}} payload
     * @returns {Promise<Array<object>>} Grouped documents with secure stream URLs.
     */
    async getBatchScholarFiles(sortedScholarIds, payload) {
        return await this.wire.getBatchScholarFiles(
            sortedScholarIds,
            payload.fileTypes,
            payload.includeInformation,
            payload.allSelected
        );
    }

    /**
     * Queues the background ZIP export job.
     *
     * @param {string} exportId - Client-generated unique ID (crypto.randomUUID()).
     * @param {number[]} scholarIds
     * @param {{fileTypes: string[], includeInformation: boolean, allSelected: boolean}} payload
     * @returns {Promise<{queued: boolean, exportId?: string, channel?: string, error?: string}>}
     */
    async downloadScholars(exportId, scholarIds, payload) {
        return await this.wire.downloadScholars(
            exportId,
            scholarIds,
            payload.fileTypes,
            payload.includeInformation,
            payload.allSelected
        );
    }

    /**
     * Reads the cache-backed status of a queued batch ZIP export. Used as the
     * polling fallback when Reverb cannot deliver progress events.
     *
     * @param {string} exportId
     * @returns {Promise<{status: string, percent: number, label: string|null, download_url: string|null, error: string|null}>}
     */
    async getExportStatus(exportId) {
        return await this.wire.getExportStatus(exportId);
    }

    /**
     * Writes a batch document access entry to the audit log.
     *
     * @param {string} mode - 'downloaded' or 'printed'.
     * @param {number[]} scholarIds
     * @param {{fileTypes: string[], includeInformation: boolean, allSelected: boolean}} payload
     * @returns {Promise<void>}
     */
    async writeAudit(mode, scholarIds, payload) {
        return await this.wire.writeAudit(
            mode,
            scholarIds,
            payload.fileTypes,
            payload.includeInformation,
            payload.allSelected
        );
    }

    /**
     * @param {number[]} scholarIds
     * @returns {Promise<number>} Number of files linked to the scholars (for the delete warning).
     */
    async getNumberOfFilesLinkedToScholars(scholarIds) {
        return await this.wire.getNumberOfFilesLinkedToScholars(scholarIds);
    }

    /**
     * Calls the backend move handler (stubbed on the server for now).
     * @param {number[]} scholarIds
     * @returns {Promise<void>}
     */
    async moveScholars(scholarIds) {
        return await this.wire.moveScholars(scholarIds);
    }
}
