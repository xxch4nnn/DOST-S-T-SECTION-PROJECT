/**
 * ============================================================================
 * FILE: render.js
 * ============================================================================
 *
 * WHAT THIS FILE IS
 *   The "eyes and hands" of the Scholars Directory page. Every function here
 *   creates HTML elements or updates elements that already exist on the page.
 *
 *   It is deliberately PURE DOM code:
 *     - It does NOT call the server.
 *     - It does NOT remember application state (no caches, no selections).
 *     - It receives data as plain function arguments and writes it to the DOM.
 *
 *   If you ever need to know "what does a scholar card look like?", this is
 *   the single file to open. Nothing else builds card/folder HTML by hand.
 *
 * FILES THAT DEPEND ON THIS FILE
 *   - resources/js/scholars/index.js  (imports RenderScholars and calls it)
 *   resources/js/scholars/index.js is imported by resources/js/app.js.
 *   The HTML structure matches resources/views/livewire/scholars/index.blade.php
 *   (container ids) and the Bootstrap/PHP classes styled in
 *   resources/css/components/_scholars-page.scss.
 *
 * @author Waks (@WakenMac) — implemented with OpenCode (AI pair programmer)
 * @created 2026-12-17
 * @updated 2026-12-17
 */

export default class RenderScholars {
    // ------------------------------------------------------------------
    // Small DOM helpers
    // ------------------------------------------------------------------

    /**
     * Creates an element with an optional class name and text.
     * Uses textContent (never innerHTML) so scholar data can never be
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
     * @param {string} id - Element id in the page.
     * @returns {HTMLElement|null}
     */
    static _byId(id) {
        return document.getElementById(id);
    }

    // ------------------------------------------------------------------
    // Folder list
    // ------------------------------------------------------------------

    /**
     * Builds one collapsed year folder (header + hidden body + empty grid).
     *
     * @param {{year: number|string, total: number, cleared?: number}} folder
     * @returns {HTMLElement} `.year-folder-item` element.
     */
    static createYearFolder(folder) {
        const year = String(folder.year);
        const total = Number(folder.total ?? 0);

        const item = this._createElement('div', 'year-folder-item');
        item.dataset.year = year;

        const header = this._createElement('div', 'year-folder-header');
        header.dataset.yearHeader = year;
        header.setAttribute('role', 'button');
        header.setAttribute('tabindex', '0');
        header.setAttribute('aria-expanded', 'false');

        const tab = this._createElement('div', 'year-folder-tab');
        tab.appendChild(this._createElement('span', 'year-folder-title', year));
        tab.appendChild(this._createElement('span', 'year-folder-count', this._formatCount(total)));
        header.appendChild(tab);

        const checkbox = this._createElement('input', 'year-folder-checkbox');
        checkbox.type = 'checkbox';
        checkbox.dataset.yearCheckbox = year;
        checkbox.setAttribute('aria-label', `Select all scholars from ${year}`);
        header.appendChild(checkbox);

        const body = this._createElement('div', 'year-folder-body');
        body.dataset.yearBody = year;
        body.hidden = true;
        body.appendChild(this._createElement('div', 'scholars-grid'));

        item.appendChild(header);
        item.appendChild(body);

        return item;
    }

    /**
     * Empties the folder stack container.
     * @param {HTMLElement} stackEl - `#yearFoldersStack`.
     * @returns {void}
     */
    static clearFolders(stackEl) {
        if (stackEl) {
            stackEl.replaceChildren();
        }
    }

    /**
     * Appends all folder headers to the stack and returns the created elements.
     *
     * @param {HTMLElement} stackEl - `#yearFoldersStack`.
     * @param {Array<{year: number|string, total: number, cleared?: number}>} folders
     * @returns {HTMLElement[]}
     */
    static appendYearFolders(stackEl, folders) {
        if (!stackEl) {
            return [];
        }

        const fragment = document.createDocumentFragment();
        const created = [];

        for (const folder of folders) {
            const element = this.createYearFolder(folder);
            fragment.appendChild(element);
            created.push(element);
        }

        stackEl.appendChild(fragment);

        return created;
    }

    /**
     * Formats a scholar count for the folder chip / labels.
     * @param {number} count
     * @returns {string} e.g. "1 scholar" or "45 scholars".
     */
    static _formatCount(count) {
        const safeCount = Number(count) || 0;
        return `${safeCount} ${safeCount === 1 ? 'scholar' : 'scholars'}`;
    }

    /**
     * Updates the count chip text inside a folder header.
     * @param {HTMLElement} folderEl - `.year-folder-item`.
     * @param {number} total
     * @returns {void}
     */
    static setFolderCount(folderEl, total) {
        const countEl = folderEl?.querySelector('.year-folder-count');

        if (countEl) {
            countEl.textContent = this._formatCount(total);
        }
    }

    /**
     * Finds the `.year-folder-body` of a folder.
     * @param {HTMLElement} folderEl
     * @returns {HTMLElement|null}
     */
    static getFolderBody(folderEl) {
        return folderEl?.querySelector('.year-folder-body') ?? null;
    }

    /**
     * Returns the `.scholars-grid` inside a folder body.
     * If the body or grid is missing, it creates it so callers always get a
     * usable container to append cards into.
     *
     * @param {HTMLElement} folderEl - `.year-folder-item`.
     * @returns {HTMLElement|null} The grid element.
     */
    static getOrCreateFolderGrid(folderEl) {
        if (!folderEl) {
            return null;
        }

        let body = this.getFolderBody(folderEl);

        if (!body) {
            body = this._createElement('div', 'year-folder-body');
            body.dataset.yearBody = folderEl.dataset.year ?? '';
            body.hidden = true;
            folderEl.appendChild(body);
        }

        let grid = body.querySelector('.scholars-grid');

        if (!grid) {
            grid = this._createElement('div', 'scholars-grid');
            body.appendChild(grid);
        }

        return grid;
    }

    /**
     * Opens or closes a folder visually (no data loading happens here).
     *
     * @param {HTMLElement} folderEl - `.year-folder-item`.
     * @param {boolean} isOpen
     * @returns {void}
     */
    static setFolderOpen(folderEl, isOpen) {
        if (!folderEl) {
            return;
        }

        const body = this.getFolderBody(folderEl);
        const header = folderEl.querySelector('.year-folder-header');

        if (body) {
            body.hidden = !isOpen;
        }
        if (header) {
            header.classList.toggle('year-folder-header--expanded', Boolean(isOpen));
            header.setAttribute('aria-expanded', String(Boolean(isOpen)));
        }
    }

    /**
     * @param {HTMLElement} folderEl
     * @returns {boolean} True when the folder body is currently visible.
     */
    static isFolderOpen(folderEl) {
        const body = this.getFolderBody(folderEl);
        return Boolean(body) && !body.hidden;
    }

    /**
     * Marks a folder as busy/loading for accessibility and styling hooks.
     * @param {HTMLElement} folderEl
     * @param {boolean} isLoading
     * @returns {void}
     */
    static setFolderLoading(folderEl, isLoading) {
        if (!folderEl) {
            return;
        }

        folderEl.dataset.loading = String(Boolean(isLoading));
        const grid = this.getOrCreateFolderGrid(folderEl);

        if (grid) {
            grid.setAttribute('aria-busy', String(Boolean(isLoading)));
        }
    }

    // ------------------------------------------------------------------
    // Scholar cards
    // ------------------------------------------------------------------

    /**
     * Builds one scholar card from the server's card payload.
     * Only the fields returned by Index::toCardPayload() are used.
     *
     * @param {object} scholar - `{id, last_name, first_name, middle_name, generational_suffix, spas_no, year_of_award, scholarship_program, scholarship_program_type, clearance_status, is_cleared}`.
     * @param {number|string} [year] - Folder year (falls back to scholar.year_of_award).
     * @returns {HTMLElement} `.scholar-grid-card` element.
     */
    static createScholarCard(scholar, year = scholar.year_of_award) {
        const card = this._createElement('div', 'scholar-grid-card');
        card.dataset.scholarId = String(scholar.id ?? '');
        card.dataset.year = String(year ?? '');
        card.dataset.scholarSelected = 'false';
        card.setAttribute('tabindex', '0');

        const fullName = [
            `${scholar.last_name ?? ''}, ${scholar.first_name ?? ''}`.trim(),
            scholar.middle_name ?? '',
            scholar.generational_suffix ?? '',
        ]
            .filter((part) => String(part).trim() !== '')
            .join(' ')
            .replace(/,\s*$/, '');

        const header = this._createElement('div', 'scholar-grid-card__header');
        const nameEl = this._createElement('h3', 'scholar-name', fullName);
        const isCleared = Boolean(scholar.is_cleared);
        const badge = this._createElement(
            'span',
            `badge ${isCleared ? 'badge-status-cleared' : 'badge-status-not-cleared'}`,
            scholar.clearance_status || (isCleared ? 'Cleared' : 'Not Cleared')
        );
        header.appendChild(nameEl);
        header.appendChild(badge);

        const spasText = scholar.spas_no && String(scholar.spas_no).trim() !== ''
            ? String(scholar.spas_no)
            : '—';
        const spas = this._createElement('div', 'scholar-grid-card__spas', `SPAS ID: ${spasText}`);

        const metaGrid = this._createElement('div', 'scholar-grid-card__meta-grid');

        const programBlock = this._createElement('div', 'scholar-meta-sub');
        programBlock.appendChild(this._createElement('label', '', 'Scholarship Program'));
        programBlock.appendChild(
            this._createElement('span', '', scholar.scholarship_program || 'Not found.')
        );

        const typeBlock = this._createElement('div', 'scholar-meta-sub');
        typeBlock.appendChild(this._createElement('label', '', 'Scholarship Program Type'));
        typeBlock.appendChild(
            this._createElement('span', '', scholar.scholarship_program_type || 'Not found.')
        );

        metaGrid.appendChild(programBlock);
        metaGrid.appendChild(typeBlock);

        card.appendChild(header);
        card.appendChild(spas);
        card.appendChild(metaGrid);

        return card;
    }

    /**
     * Appends scholar cards to a folder's grid.
     *
     * @param {HTMLElement} folderEl - `.year-folder-item`.
     * @param {object[]} scholars - Card payloads from the server.
     * @param {number|string} year - Award year for the cards' `data-year`.
     * @returns {number} How many cards were appended.
     */
    static appendScholarCards(folderEl, scholars, year) {
        const grid = this.getOrCreateFolderGrid(folderEl);

        if (!grid || !Array.isArray(scholars)) {
            return 0;
        }

        const fragment = document.createDocumentFragment();

        for (const scholar of scholars) {
            fragment.appendChild(this.createScholarCard(scholar, year));
        }

        grid.appendChild(fragment);

        return scholars.length;
    }

    /**
     * Creates a grey placeholder card shown while a page is loading.
     * @returns {HTMLElement}
     */
    static createSkeletonCard() {
        const skeleton = this._createElement('div', 'scholar-grid-card scholar-grid-card--skeleton');
        skeleton.setAttribute('aria-hidden', 'true');
        return skeleton;
    }

    /**
     * Appends placeholder cards to a folder's grid.
     *
     * @param {HTMLElement} folderEl - `.year-folder-item`.
     * @param {number} count - How many placeholders to add (usually 21).
     * @returns {void}
     */
    static appendSkeletons(folderEl, count) {
        const grid = this.getOrCreateFolderGrid(folderEl);

        if (!grid) {
            return;
        }

        const fragment = document.createDocumentFragment();

        for (let index = 0; index < count; index += 1) {
            fragment.appendChild(this.createSkeletonCard());
        }

        grid.appendChild(fragment);
    }

    /**
     * Removes all placeholder cards from a folder's grid.
     * @param {HTMLElement} folderEl - `.year-folder-item`.
     * @returns {void}
     */
    static removeSkeletons(folderEl) {
        const grid = this.getOrCreateFolderGrid(folderEl);

        if (!grid) {
            return;
        }

        grid.querySelectorAll('.scholar-grid-card--skeleton').forEach((skeleton) => skeleton.remove());
    }

    /**
     * Paints one card as selected or not selected.
     * @param {HTMLElement} cardEl - `.scholar-grid-card`.
     * @param {boolean} isSelected
     * @returns {void}
     */
    static markCardSelected(cardEl, isSelected) {
        if (!cardEl) {
            return;
        }

        cardEl.dataset.scholarSelected = String(Boolean(isSelected));
        cardEl.classList.toggle('border-2', Boolean(isSelected));
        cardEl.classList.toggle('border-accent', Boolean(isSelected));
    }

    /**
     * Repaints every rendered card to match the current selection Set.
     * Only touches cards that are currently in the DOM.
     *
     * @param {HTMLElement} rootEl - Usually `#yearFoldersStack`.
     * @param {Set<number>} selectionSet - Selected scholar IDs.
     * @returns {void}
     */
    static syncVisibleCardSelection(rootEl, selectionSet) {
        if (!rootEl) {
            return;
        }

        rootEl.querySelectorAll('.scholar-grid-card[data-scholar-id]').forEach((card) => {
            const id = Number(card.dataset.scholarId);
            this.markCardSelected(card, selectionSet.has(id));
        });
    }

    // ------------------------------------------------------------------
    // Selection UI (folder checkboxes, select-all button, batch/filter bars)
    // ------------------------------------------------------------------

    /**
     * Updates a folder's checkbox + header highlight for its selection state.
     *
     * @param {HTMLElement} folderEl - `.year-folder-item`.
     * @param {boolean} checked - Every scholar in this folder is selected.
     * @param {boolean} [indeterminate=false] - Some (not all) scholars are selected.
     * @returns {void}
     */
    static setFolderSelection(folderEl, checked, indeterminate = false) {
        if (!folderEl) {
            return;
        }

        const checkbox = folderEl.querySelector('.year-folder-checkbox');
        const header = folderEl.querySelector('.year-folder-header');

        if (checkbox) {
            checkbox.checked = Boolean(checked);
            checkbox.indeterminate = Boolean(indeterminate) && !checked;
        }
        if (header) {
            header.classList.toggle(
                'year-folder-header--selected',
                Boolean(checked) || Boolean(indeterminate)
            );
        }
    }

    /**
     * Updates the grid "select all" button icon and tooltip.
     *
     * @param {HTMLElement|null} buttonEl - `#selectAllBtn`.
     * @param {HTMLElement|null} iconEl - `#selectAllIcon`.
     * @param {boolean} isAllSelected
     * @returns {void}
     */
    static updateSelectAllButton(buttonEl, iconEl, isAllSelected) {
        if (!buttonEl || !iconEl) {
            return;
        }

        buttonEl.classList.toggle('scholars-select-all-btn--checked', Boolean(isAllSelected));
        buttonEl.title = isAllSelected ? 'Deselect All Years' : 'Select All Years';
        iconEl.classList.toggle('ph-check-square', Boolean(isAllSelected));
        iconEl.classList.toggle('ph-square', !isAllSelected);
    }

    /**
     * Applies the Google-Drive-style XOR rule for the two action bars:
     *   - nothing selected  -> show the filter bar, hide the batch bar
     *   - something selected -> hide the filter bar, show the batch bar
     * Also updates the selected-count label and select-all button.
     *
     * @param {object} elements - `{ batchBar, batchCountLabel, filterBar, selectAllBtn, selectAllIcon }`.
     * @param {number} selectedCount
     * @param {boolean} allSelected
     * @returns {void}
     */
    static syncSelectionChrome(elements, selectedCount, allSelected) {
        const hasSelection = selectedCount > 0;

        if (elements.batchBar) {
            elements.batchBar.hidden = !hasSelection;
        }
        if (elements.filterBar) {
            elements.filterBar.hidden = hasSelection;
        }
        if (elements.batchCountLabel) {
            elements.batchCountLabel.textContent = !hasSelection
                ? 'No scholars selected.'
                : (selectedCount === 1
                    ? '1 scholar selected.'
                    : `${selectedCount} scholars selected.`);
        }

        this.updateSelectAllButton(elements.selectAllBtn, elements.selectAllIcon, allSelected);
    }

    // ------------------------------------------------------------------
    // Per-folder empty state + "load more" footer
    // ------------------------------------------------------------------

    /**
     * Shows (or creates) the "No scholars found for year X." message inside
     * a folder body.
     *
     * @param {HTMLElement} folderEl - `.year-folder-item`.
     * @param {number|string} year
     * @returns {void}
     */
    static showFolderEmptyState(folderEl, year) {
        const body = this.getFolderBody(folderEl);

        if (!body) {
            return;
        }

        let empty = body.querySelector('.scholars-folder-empty');

        if (!empty) {
            empty = this._createElement('div', 'scholars-folder-empty text-center text-muted py-4');
            empty.appendChild(
                this._createElement('i', 'ph ph-folder-open display-6 mb-2 text-secondary')
            );
            empty.appendChild(
                this._createElement('p', 'mb-0 fs-6', `No scholars found for year ${year}.`)
            );
            body.insertBefore(empty, body.firstChild);
        }

        empty.hidden = false;
    }

    /**
     * Hides the per-folder empty state message.
     * @param {HTMLElement} folderEl
     * @returns {void}
     */
    static hideFolderEmptyState(folderEl) {
        const empty = folderEl?.querySelector('.scholars-folder-empty');

        if (empty) {
            empty.hidden = true;
        }
    }

    /**
     * Finds or creates the 1px scroll sentinel at the bottom of a folder body.
     * This sentinel is what the IntersectionObserver watches; the observer
     * only ever pages the folder that owns the sentinel that scrolled into
     * view. It is kept separate from the "Load more" buttons (which stay
     * hidden until the one automatic load for that folder has been used).
     *
     * @param {HTMLElement} folderEl - `.year-folder-item`.
     * @returns {HTMLElement|null} `.scholars-folder-sentinel` element.
     */
    static _getOrCreateFolderSentinel(folderEl) {
        const body = this.getFolderBody(folderEl);

        if (!body) {
            return null;
        }

        let sentinel = body.querySelector('[data-role="folder-sentinel"]');

        if (!sentinel) {
            sentinel = this._createElement('div', 'scholars-folder-sentinel');
            sentinel.dataset.role = 'folder-sentinel';
            sentinel.dataset.year = String(folderEl.dataset.year ?? '');
            sentinel.setAttribute('aria-hidden', 'true');
            sentinel.hidden = true;
            body.appendChild(sentinel);
        }

        return sentinel;
    }

    /**
     * Shows (and returns) a folder's scroll sentinel so the observer can
     * watch it. Callers are responsible for observing the returned element.
     *
     * @param {HTMLElement} folderEl - `.year-folder-item`.
     * @returns {HTMLElement|null}
     */
    static showFolderSentinel(folderEl) {
        const sentinel = this._getOrCreateFolderSentinel(folderEl);

        if (sentinel) {
            sentinel.hidden = false;
        }

        return sentinel;
    }

    /**
     * Hides a folder's scroll sentinel (it stops intersecting when hidden).
     *
     * @param {HTMLElement} folderEl - `.year-folder-item`.
     * @returns {void}
     */
    static hideFolderSentinel(folderEl) {
        const sentinel = folderEl?.querySelector('[data-role="folder-sentinel"]');

        if (sentinel) {
            sentinel.hidden = true;
        }
    }

    /**
     * Finds or creates the "Load more / Load all" footer of a folder.
     * @param {HTMLElement} folderEl
     * @returns {HTMLElement|null}
     */
    static _getOrCreateLoadMoreFooter(folderEl) {
        const body = this.getFolderBody(folderEl);

        if (!body) {
            return null;
        }

        let footer = body.querySelector('.scholars-load-more');

        if (!footer) {
            const year = String(folderEl.dataset.year ?? '');

            footer = this._createElement('div', 'scholars-load-more');

            const moreButton = this._createElement(
                'button',
                'btn btn-outline-primary btn-sm scholars-load-more__button',
                'Load more'
            );
            moreButton.type = 'button';
            moreButton.dataset.role = 'load-more';
            moreButton.dataset.year = year;

            const allButton = this._createElement(
                'button',
                'btn btn-link btn-sm scholars-load-more__button',
                'Load all remaining'
            );
            allButton.type = 'button';
            allButton.dataset.role = 'load-all';
            allButton.dataset.year = year;

            footer.appendChild(moreButton);
            footer.appendChild(allButton);
            body.appendChild(footer);
        }

        return footer;
    }

    /**
     * Shows the "Load more" footer for a folder that still has pages remaining.
     *
     * @param {HTMLElement} folderEl
     * @param {number|string} year
     * @param {number} remaining - How many scholars are not rendered yet.
     * @returns {void}
     */
    static showLoadMore(folderEl, year, remaining) {
        const footer = this._getOrCreateLoadMoreFooter(folderEl);

        if (!footer) {
            return;
        }

        const moreButton = footer.querySelector('[data-role="load-more"]');

        if (moreButton) {
            moreButton.textContent = remaining > 0
                ? `Load more (${remaining} remaining)`
                : 'Load more';
        }

        footer.hidden = false;
    }

    /**
     * Hides the "Load more" footer (folder exhausted or not yet eligible).
     * @param {HTMLElement} folderEl
     * @returns {void}
     */
    static hideLoadMore(folderEl) {
        const footer = folderEl?.querySelector('.scholars-load-more');

        if (footer) {
            footer.hidden = true;
        }
    }

    /**
     * Disables/enables the "Load more" buttons while a request is running.
     * @param {HTMLElement} folderEl
     * @param {boolean} isBusy
     * @returns {void}
     */
    static setLoadMoreBusy(folderEl, isBusy) {
        const footer = folderEl?.querySelector('.scholars-load-more');

        if (!footer) {
            return;
        }

        footer.querySelectorAll('button').forEach((button) => {
            button.disabled = Boolean(isBusy);
        });
    }

    // ------------------------------------------------------------------
    // Global page states (loading bar, global error, global empty state)
    // ------------------------------------------------------------------

    /**
     * Shows or hides the thin loading bar above the folder stack while the
     * folder list is being fetched.
     *
     * @param {boolean} isLoading
     * @returns {void}
     */
    static setFoldersLoading(isLoading) {
        const bar = this._byId('scholarsFoldersLoading');

        if (bar) {
            bar.hidden = !isLoading;
        }
    }

    /**
     * Displays a global error alert above the page content.
     *
     * @param {string} message - Human-readable error text.
     * @returns {void}
     */
    static showGlobalError(message) {
        const alert = this._byId('scholarsInitialError');

        if (!alert) {
            return;
        }

        alert.textContent = message || 'Something went wrong while loading scholars.';
        alert.hidden = false;
    }

    /**
     * Hides the global error alert.
     * @returns {void}
     */
    static hideGlobalError() {
        const alert = this._byId('scholarsInitialError');

        if (alert) {
            alert.hidden = true;
            alert.textContent = '';
        }
    }

    /**
     * Shows the page-level empty state ("No scholars found.") when the folder
     * list is empty.
     *
     * @param {string} [message='No scholars found.'] - Text shown under the icon.
     * @returns {void}
     */
    static showEmptyState(message = 'No scholars found.') {
        const container = this._byId('scholarsEmptyState');

        if (!container) {
            return;
        }

        let textEl = container.querySelector('.scholars-empty-state__text');

        if (!textEl) {
            container.replaceChildren();
            const icon = this._createElement('i', 'ph ph-folder-open display-6 mb-2 text-secondary');
            textEl = this._createElement('p', 'mb-0 fs-6 scholars-empty-state__text');
            container.appendChild(icon);
            container.appendChild(textEl);
        }

        textEl.textContent = message;
        container.hidden = false;
        container.setAttribute('aria-hidden', 'false');
    }

    /**
     * Hides the page-level empty state.
     * @returns {void}
     */
    static hideEmptyState() {
        const container = this._byId('scholarsEmptyState');

        if (container) {
            container.hidden = true;
            container.setAttribute('aria-hidden', 'true');
        }
    }

    // ------------------------------------------------------------------
    // Filter selects
    // ------------------------------------------------------------------

    /**
     * Switches the filter bar between the two developer designs:
     *   - useEqualWidth === true  -> adds `scholar-filter-bar--equal-width`
     *     (all five selects share equal grid columns; inline widths cleared).
     *   - useEqualWidth === false -> removes that class so the default CSS
     *     sizes each select to its own text.
     *
     * @param {HTMLElement|null} filterBar - `.scholar-filter-bar`.
     * @param {boolean} useEqualWidth
     * @returns {void}
     */
    static setFilterSelectLayout(filterBar, useEqualWidth) {
        if (!filterBar) {
            return;
        }

        filterBar.classList.toggle('scholar-filter-bar--equal-width', Boolean(useEqualWidth));

        if (useEqualWidth) {
            filterBar.querySelectorAll('select').forEach((selectEl) => {
                selectEl.style.width = '';
            });
        }
    }

    /**
     * Sizes each filter `<select>` around the option text it currently shows
     * (design 2: content-width selects). The CSS still caps each select at
     * 60% of the bar so long region/province names never push the row onto a
     * second line or overlap their neighbours; the remaining text is cut off
     * with an ellipsis by the select styling.
     *
     * @param {Array<HTMLSelectElement|null>} selectEls
     * @returns {void}
     */
    static fitFilterSelectsToContent(selectEls) {
        const measureCanvas = document.createElement('canvas');
        const context = measureCanvas.getContext('2d');

        for (const selectEl of selectEls) {
            if (!selectEl) {
                continue;
            }

            const selectedOption = selectEl.options[selectEl.selectedIndex] ?? selectEl.options[0] ?? null;
            const label = selectedOption?.textContent ?? '';
            const computed = window.getComputedStyle(selectEl);

            let textWidth = 0;
            if (context) {
                context.font = `${computed.fontWeight} ${computed.fontSize} ${computed.fontFamily}`;
                textWidth = context.measureText(label).width;
            }

            const padding =
                parseFloat(computed.paddingLeft || '0') + parseFloat(computed.paddingRight || '0');
            const border =
                parseFloat(computed.borderLeftWidth || '0') + parseFloat(computed.borderRightWidth || '0');

            // +2px safety so the last glyph / dropdown arrow never clips.
            selectEl.style.width = `${Math.ceil(textWidth + padding + border + 2)}px`;
        }
    }

    /**
     * Fills a `<select>` with a default empty-value option plus the given
     * options. The caller supplies the placeholder label (e.g. "Regions"
     * or "Province") — labels no longer start with "All".
     *
     * @param {HTMLSelectElement|null} selectEl
     * @param {Array<{id: number, name: string, abbreviation?: string}>} options
     * @param {string} placeholderText - Label of the empty-value option.
     * @param {(option: object) => string} [getLabel] - Optional label formatter.
     * @returns {void}
     */
    static fillSelect(selectEl, options, placeholderText, getLabel = null) {
        if (!selectEl) {
            return;
        }

        const fragment = document.createDocumentFragment();

        const defaultOption = document.createElement('option');
        defaultOption.value = '';
        defaultOption.textContent = placeholderText;
        fragment.appendChild(defaultOption);

        for (const option of options) {
            const optionEl = document.createElement('option');
            optionEl.value = String(option.id);
            optionEl.textContent = getLabel ? getLabel(option) : String(option.name);
            fragment.appendChild(optionEl);
        }

        selectEl.replaceChildren(fragment);
    }

    /**
     * Sets a select's current value (falls back to '' when not present).
     * @param {HTMLSelectElement|null} selectEl
     * @param {string|number} value
     * @returns {void}
     */
    static setSelectValue(selectEl, value) {
        if (!selectEl) {
            return;
        }

        selectEl.value = value === null || value === undefined ? '' : String(value);
        this.syncFilterSelectStates([selectEl]);
    }

    /**
     * Marks each filter `<select>` as active when it has a chosen option.
     * CSS uses `is-filter-active` to render a gray border for unset filters
     * and the blue selected border for set ones.
     *
     * @param {Array<HTMLSelectElement|null>} selectEls
     * @returns {void}
     */
    static syncFilterSelectStates(selectEls) {
        for (const selectEl of selectEls) {
            if (!selectEl) {
                continue;
            }

            selectEl.classList.toggle('is-filter-active', selectEl.value !== '');
        }
    }

    // ------------------------------------------------------------------
    // Browser download helper (used by index.js after batch-export resolves)
    // ------------------------------------------------------------------

    /**
     * Creates a hidden `<a>` element that points to a download URL.
     * The caller (index.js) is responsible for appending it to the document,
     * clicking it, and removing it.
     *
     * @param {string} url - Signed download URL.
     * @param {string} [fileName='Scholar_Information.zip'] - Suggested file name.
     * @returns {HTMLAnchorElement}
     */
    static createDownloadLink(url, fileName = 'Scholar_Information.zip') {
        const link = document.createElement('a');
        link.href = url;
        link.download = fileName;
        link.style.display = 'none';
        return link;
    }
}
