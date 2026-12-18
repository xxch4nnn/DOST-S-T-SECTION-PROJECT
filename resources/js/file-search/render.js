/**
 * ============================================================================
 * FILE: render.js  (Dashboard file search — DOM renderer)
 * ============================================================================
 *
 * WHAT THIS FILE IS
 *   The "eyes and hands" of the dashboard search bar. Every function here
 *   creates or updates DOM elements inside the static shell rendered by
 *   resources/views/livewire/dashboard/file-search.blade.php.
 *
 *   It is deliberately PURE DOM code:
 *     - It does NOT call the server.
 *     - It does NOT remember application state (no terms, no caches).
 *     - It receives data as plain arguments and writes it to the DOM.
 *
 *   The markup below is the JavaScript equivalent of the Blade `@forelse` that
 *   used to live in file-search.blade.php, so the look of a result row is
 *   defined in exactly one place.
 *
 * `data-result-type`
 *   Every result row carries `data-result-type` ("scholars" or "admin").
 *   resources/js/file-search/index.js reads it with `event.target.closest()`
 *   to decide which drawer to open, which is what lets the same list host
 *   scholar rows today and administrative-file rows later.
 *
 * FILES THAT DEPEND ON THIS FILE
 *   - resources/js/file-search/index.js (imports RenderFileSearch and calls it)
 *   which itself is imported lazily by resources/js/app.js.
 *
 * @author Waks (@WakenMac) — implemented with OpenCode (AI pair programmer)
 * @created 2026-12-18
 * @updated 2026-12-18
 */

export default class RenderFileSearch {
    // ------------------------------------------------------------------
    // Small DOM helpers
    // ------------------------------------------------------------------

    /**
     * Creates an element with an optional class name and text.
     * Uses textContent (never innerHTML) so search data can never be
     * interpreted as HTML/script.
     *
     * @param {string} tagName - e.g. 'div', 'span', 'button'.
     * @param {string} [className=''] - Space-separated CSS class names.
     * @param {string} [text=''] - Text content.
     * @returns {HTMLElement}
     */
    static _createElement(tagName, className = '', text = '') {
        const element = document.createElement(tagName);

        if (className) {
            element.className = className;
        }
        if (text) {
            element.textContent = text;
        }

        return element;
    }

    /**
     * Collects every element of the static shell that this file needs.
     * Cached by index.js so the DOM is never re-queried on every keystroke.
     *
     * @param {HTMLElement} rootEl - The Livewire component root (`.file-search`).
     * @returns {{
     *   root: HTMLElement|null,
     *   wrapper: HTMLElement|null,
     *   input: HTMLInputElement|null,
     *   icon: HTMLElement|null,
     *   dropdown: HTMLElement|null,
     *   list: HTMLElement|null,
     *   clearHistoryBtn: HTMLElement|null
     * }}
     */
    static prepareElements(rootEl) {
        if (!rootEl) {
            return {
                root: null,
                wrapper: null,
                input: null,
                icon: null,
                dropdown: null,
                list: null,
                clearHistoryBtn: null,
            };
        }

        const find = (selector) => rootEl.querySelector(selector);

        return {
            root: rootEl,
            wrapper: find('[data-role="file-search-wrapper"]'),
            input: find('[data-role="file-search-input"]'),
            icon: find('[data-role="file-search-icon"]'),
            dropdown: find('[data-role="file-search-dropdown"]'),
            list: find('[data-role="search-results"]'),
            clearHistoryBtn: find('[data-role="clear-history"]'),
        };
    }

    // ------------------------------------------------------------------
    // Result rows
    // ------------------------------------------------------------------

    /**
     * Builds one `.search-result-item` from the server payload.
     *
     * Scholar rows use `last_name, first_name middle_name` plus the SPAS ID,
     * program and clearance badge. Administrative rows (future) are expected to
     * expose `title`/`series_number`/`record_type`/`year`; the field fallbacks
     * below let the same builder render them without a second code path.
     *
     * @param {object} payload - Row payload from searchInScholars()/searchInAdministrativeRecords().
     * @param {string} [source='scholars'] - `FileSearchSource` of the query that produced it.
     * @returns {HTMLElement} `.search-result-item` element.
     */
    static createSearchResultItem(payload, source = 'scholars') {
        const resultType = String(payload?.result_type ?? source ?? 'scholars');

        const item = this._createElement('div', 'search-result-item');
        item.dataset.resultType = resultType;
        item.setAttribute('role', 'button');
        item.setAttribute('tabindex', '0');

        // The identifier the click handler needs lives on a type-specific
        // attribute so index.js can tell scholar rows from admin rows.
        if (resultType === 'admin') {
            item.dataset.recordId = String(payload?.record_id ?? payload?.id ?? '');
        } else {
            item.dataset.scholarId = String(payload?.id ?? '');
        }

        // Arrow
        const arrow = this._createElement('div', 'search-result-item__arrow');
        arrow.appendChild(this._createElement('i', 'ph ph-arrow-up-right'));

        // Name
        const lastName = String(payload?.last_name ?? '').trim();
        const firstName = String(payload?.first_name ?? '').trim();
        const middleName = String(payload?.middle_name ?? '').trim();
        const title = String(payload?.title ?? '').trim();

        const name = this._createElement('div', 'search-result-item__name');
        name.appendChild(this._createElement('span', 'fw-bold', lastName ? `${lastName},` : title));

        const secondaryName = lastName
            ? [firstName, middleName].filter((part) => part !== '').join(' ')
            : '';

        if (secondaryName !== '') {
            name.appendChild(this._createElement('span', 'text-secondary ms-1', secondaryName));
        }

        // SPAS ID (scholar) / series number (administrative)
        const spas = this._createElement('div', 'search-result-item__spas');
        spas.appendChild(this._createElement('span', 'fw-bold text-dark me-1', 'SPAS ID:'));
        spas.appendChild(this._createElement(
            'span',
            'text-secondary',
            String(payload?.spas_no ?? payload?.series_number ?? '—')
        ));

        // Program (scholar) / record type (administrative)
        const program = this._createElement('div', 'search-result-item__program');
        program.appendChild(this._createElement(
            'span',
            'fw-bold text-dark me-1',
            String(payload?.program_type ?? payload?.record_type ?? '—')
        ));
        program.appendChild(this._createElement(
            'span',
            'text-secondary',
            String(payload?.program_level ?? payload?.year ?? '')
        ));

        // Status badge
        const status = this._createElement('div', 'search-result-item__status');
        status.appendChild(this._createElement(
            'span',
            `badge ${String(payload?.status_class ?? 'badge-status-not-cleared')} rounded-pill px-3 py-1.5 fs-7`,
            String(payload?.status ?? 'Not Cleared')
        ));

        item.appendChild(arrow);
        item.appendChild(name);
        item.appendChild(spas);
        item.appendChild(program);
        item.appendChild(status);

        return item;
    }

    /**
     * Empties the results container.
     * @param {HTMLElement|null} listEl - `#fileSearchResults`.
     * @returns {void}
     */
    static clearResults(listEl) {
        if (listEl) {
            listEl.replaceChildren();
        }
    }

    /**
     * Appends one row per payload and stamps a stable `data-result-index`.
     *
     * @param {HTMLElement|null} listEl - `#fileSearchResults`.
     * @param {object[]} results - Payloads from the server.
     * @param {string} [source='scholars'] - `FileSearchSource` of the query.
     * @returns {number} How many rows were appended.
     */
    static appendSearchResults(listEl, results, source = 'scholars') {
        if (!listEl || !Array.isArray(results)) {
            return 0;
        }

        const fragment = document.createDocumentFragment();

        results.forEach((payload, index) => {
            const item = this.createSearchResultItem(payload, source);
            item.dataset.resultIndex = String(index);
            fragment.appendChild(item);
        });

        listEl.appendChild(fragment);

        return results.length;
    }

    /**
     * Shows a "Searching…" row with a spinner while the request is in flight.
     *
     * @param {HTMLElement|null} listEl
     * @param {string} [message='Searching…']
     * @returns {void}
     */
    static showLoading(listEl, message = 'Searching…') {
        if (!listEl) {
            return;
        }

        const row = this._createElement('div', 'p-3 text-center text-muted small');
        const spinner = this._createElement('span', 'spinner-border spinner-border-sm me-2');
        spinner.setAttribute('role', 'status');
        spinner.setAttribute('aria-hidden', 'true');

        row.appendChild(spinner);
        row.appendChild(document.createTextNode(message));
        listEl.replaceChildren(row);
    }

    /**
     * Shows the "nothing matched" row.
     *
     * @param {HTMLElement|null} listEl
     * @param {string} [message='No scholar or administrative records found.']
     * @returns {void}
     */
    static showEmptyState(listEl, message = 'No scholar or administrative records found.') {
        if (!listEl) {
            return;
        }

        const row = this._createElement('div', 'p-3 text-center text-muted small', message);
        listEl.replaceChildren(row);
    }

    /**
     * @param {HTMLElement|null} listEl
     * @returns {HTMLElement[]} Every rendered result row, in DOM order.
     */
    static getResultItems(listEl) {
        if (!listEl) {
            return [];
        }

        return Array.from(listEl.querySelectorAll('[data-result-type]'));
    }

    /**
     * Paints (or clears) the keyboard highlight on one result row.
     *
     * @param {HTMLElement|null} listEl
     * @param {HTMLElement|null} activeItemEl - Row to highlight, or null to clear.
     * @returns {void}
     */
    static setActiveItem(listEl, activeItemEl) {
        if (listEl) {
            listEl.querySelectorAll('.search-result-item--active').forEach((item) => {
                item.classList.remove('search-result-item--active');
            });
        }

        if (activeItemEl) {
            activeItemEl.classList.add('search-result-item--active');
        }
    }

    // ------------------------------------------------------------------
    // Wrapper states (dropdown, icon, clear-history button)
    // ------------------------------------------------------------------

    /**
     * Opens or closes the dropdown panel.
     *
     * @param {object} elements - Result of prepareElements().
     * @param {boolean} isOpen
     * @returns {void}
     */
    static setDropdownOpen(elements, isOpen) {
        const open = Boolean(isOpen);

        if (elements?.dropdown) {
            elements.dropdown.hidden = !open;
        }
        if (elements?.wrapper) {
            elements.wrapper.classList.toggle('file-search__wrapper--has-dropdown', open);
        }
        if (elements?.input) {
            elements.input.setAttribute('aria-expanded', String(open));
        }
    }

    /**
     * Toggles the "focused" look of the magnifying-glass icon.
     *
     * @param {object} elements - Result of prepareElements().
     * @param {boolean} isFocused
     * @returns {void}
     */
    static setFocused(elements, isFocused) {
        if (elements?.icon) {
            elements.icon.classList.toggle('file-search__icon--focused', Boolean(isFocused));
        }
    }

    /**
     * @param {HTMLElement|null} buttonEl - `[data-role="clear-history"]`.
     * @returns {void}
     */
    static showClearHistory(buttonEl) {
        if (buttonEl) {
            buttonEl.hidden = false;
        }
    }

    /**
     * @param {HTMLElement|null} buttonEl - `[data-role="clear-history"]`.
     * @returns {void}
     */
    static hideClearHistory(buttonEl) {
        if (buttonEl) {
            buttonEl.hidden = true;
        }
    }

    // ------------------------------------------------------------------
    // Legacy recent-search rows (unused until #85 persists recent searches)
    // ------------------------------------------------------------------

    /**
     * Builds one `.search-result-item--recent` row.
     *
     * Kept in parity with the legacy Blade markup so the recent-search feature
     * can be switched on later without touching this file's structure.
     *
     * @param {object} payload - `{id, last_name, first_name, spas_no, program_type, program_level, status}`.
     * @returns {HTMLElement}
     */
    static createRecentSearchItem(payload) {
        const item = this._createElement('div', 'search-result-item search-result-item--recent');
        item.dataset.resultType = 'scholars';
        item.dataset.scholarId = String(payload?.id ?? '');
        item.setAttribute('role', 'button');
        item.setAttribute('tabindex', '0');

        const arrow = this._createElement('div', 'search-result-item__arrow search-result-item__arrow--history');
        arrow.appendChild(this._createElement('i', 'ph ph-clock-counter-clockwise'));

        const name = this._createElement('div', 'search-result-item__name');
        name.appendChild(this._createElement('span', 'fw-bold', `${String(payload?.last_name ?? '')},`));
        name.appendChild(this._createElement('span', 'text-secondary ms-1', String(payload?.first_name ?? '')));

        const spas = this._createElement('div', 'search-result-item__spas');
        spas.appendChild(this._createElement('span', 'fw-bold text-dark me-1', 'SPAS ID:'));
        spas.appendChild(this._createElement('span', 'text-secondary', String(payload?.spas_no ?? '—')));

        const program = this._createElement('div', 'search-result-item__program');
        program.appendChild(this._createElement('span', 'fw-bold text-dark me-1', String(payload?.program_type ?? '—')));
        program.appendChild(this._createElement('span', 'text-secondary', String(payload?.program_level ?? '')));

        const status = this._createElement('div', 'search-result-item__status');
        status.appendChild(this._createElement(
            'span',
            'badge badge-status-history rounded-pill px-3 py-1.5 fs-7',
            String(payload?.status ?? 'Not Cleared')
        ));

        const close = this._createElement('button', 'search-result-item__close');
        close.type = 'button';
        close.dataset.role = 'clear-recent-search';
        close.dataset.recentId = String(payload?.id ?? '');
        close.setAttribute('aria-label', 'Remove from recent searches');
        close.appendChild(this._createElement('i', 'ph ph-x'));

        item.appendChild(arrow);
        item.appendChild(name);
        item.appendChild(spas);
        item.appendChild(program);
        item.appendChild(status);
        item.appendChild(close);

        return item;
    }
}
