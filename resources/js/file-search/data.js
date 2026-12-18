/**
 * ============================================================================
 * FILE: data.js  (Dashboard file search — request layer)
 * ============================================================================
 *
 * WHAT THIS FILE IS
 *   The only file in the dashboard search feature that talks to Laravel. It
 *   sends the cleaned search string to the Livewire component through `$wire`
 *   and hands the payload back to index.js, which renders it with render.js.
 *
 *   It is the equivalent of resources/js/scholars/data.js, reduced to the
 *   minimum a search bar needs: no page cache, no ID cache, no selection.
 *
 * WHY THERE IS NO RESULT CACHE HERE
 *   Caching search results in the browser would serve stale rows after an
 *   edit/delete and would fight the server-side cache (six minutes, keyed by
 *   `scholars:v{n}:search:{hash}`). The only memoisation in this feature lives
 *   in the Livewire component, so this file stays a thin request layer.
 *
 * `generation` (the stale-answer guard)
 *   Every query bumps `this.generation`. When a response comes back, _guarded()
 *   checks whether the number changed while the request was in flight. If it
 *   did, the answer belongs to an older search term and is discarded (null), so
 *   index.js never re-renders the list with out-of-date rows. This is the
 *   "abort" mechanism for the search bar: Livewire requests cannot be cancelled,
 *   so we drop their results instead.
 *
 * `FileSearchSource` (the "enum")
 *   Remembers which backend endpoint produced the latest query. It is a frozen
 *   object because JavaScript has no native enum. index.js reads it when
 *   rendering so render.js can stamp `data-result-type` on every row, and it is
 *   what will let the same list mix scholar rows and administrative-file rows
 *   later. Each query function sets the source itself, so callers never need an
 *   if/else to know what they just asked for.
 *
 * FILES THAT DEPEND ON THIS FILE
 *   - resources/js/file-search/index.js (creates one instance, calls everything)
 *   which is imported lazily by resources/js/app.js.
 *
 * @author Waks (@WakenMac) — implemented with OpenCode (AI pair programmer)
 * @created 2026-12-18
 * @updated 2026-12-18
 */

/**
 * Which backend endpoint the latest query used.
 * @readonly
 * @enum {string}
 */
export const FileSearchSource = Object.freeze({
    SCHOLARS: 'scholars',
    ADMIN: 'admin',
});

export default class FileSearchData {
    /**
     * @param {object} component - The Livewire JS component instance (passed by app.js hook).
     */
    constructor(component) {
        /** @type {object} Livewire's `$wire` helper used to call PHP methods. */
        this.wire = component.$wire;

        /**
         * Endpoint behind the most recent query.
         * @type {string}
         */
        this.source = FileSearchSource.SCHOLARS;

        /**
         * Incremented on every query; used by _guarded() to discard stale answers.
         * @type {number}
         */
        this.generation = 0;
    }

    // ------------------------------------------------------------------
    // Request guard
    // ------------------------------------------------------------------

    /**
     * Runs a server request and throws the result away if a newer query started
     * while the request was in flight.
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
     * Normalizes whatever the server returned into a plain array.
     *
     * @param {unknown} results
     * @returns {object[]}
     */
    _toResults(results) {
        return Array.isArray(results) ? results : [];
    }

    // ------------------------------------------------------------------
    // Scholar search (Livewire: searchInScholars)
    // ------------------------------------------------------------------

    /**
     * Queries the scholar search endpoint (cached server-side for six minutes).
     *
     * @param {string} searchString - Raw text from the search input.
     * @returns {Promise<{source: string, results: object[]}|null>} Null when superseded.
     */
    async searchScholars(searchString) {
        const source = FileSearchSource.SCHOLARS;
        const term = String(searchString ?? '').trim();

        this.source = source;
        this.generation += 1;

        if (term === '') {
            return { source, results: [] };
        }

        const results = await this._guarded(() => this.wire.searchInScholars(term));

        if (results === null) {
            return null;
        }

        return { source, results: this._toResults(results) };
    }

    // ------------------------------------------------------------------
    // Administrative file search (Livewire: searchInAdministrativeRecords)
    // ------------------------------------------------------------------

    /**
     * Queries the administrative records endpoint.
     *
     * The PHP side is currently a stub returning an empty array (there is no
     * administrative records model yet), but the call is real so the routing,
     * the source enum and the `data-result-type` attributes are already wired
     * for the day the backend lands.
     *
     * @param {string} searchString - Raw text from the search input.
     * @returns {Promise<{source: string, results: object[]}|null>} Null when superseded.
     */
    async searchAdminFiles(searchString) {
        const source = FileSearchSource.ADMIN;
        const term = String(searchString ?? '').trim();

        this.source = source;
        this.generation += 1;

        if (term === '') {
            return { source, results: [] };
        }

        const results = await this._guarded(() => this.wire.searchInAdministrativeRecords(term));

        if (results === null) {
            return null;
        }

        return { source, results: this._toResults(results) };
    }

    // ------------------------------------------------------------------
    // Legacy recent searches (#85)
    // ------------------------------------------------------------------

    /**
     * Clears the persisted recent-search history on the server.
     * The feature is still mocked, but the call is kept so index.js can wire the
     * "clear history" button without touching this file later.
     *
     * @returns {Promise<void>}
     */
    async clearRecentSearches() {
        return await this.wire.clearAllRecentSearches();
    }

    /**
     * Removes one entry from the persisted recent-search history.
     *
     * @param {number|string} id
     * @returns {Promise<void>}
     */
    async clearRecentSearch(id) {
        return await this.wire.clearRecentSearch(Number(id));
    }
}
