<?php

use App\Models\ClearanceStatus;
use App\Models\Folder;
use App\Models\Scholar;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Renderless;
use Livewire\Volt\Component;

new class extends Component {
    public $item;

    /** Empty until backend persistence (#85); no production-visible mock identity. */
    public array $recentSearches = [];

    /** Maximum number of results returned per query. */
    private const SEARCH_LIMIT = 5;

    /** How long a scholar search payload stays cached (in minutes). */
    private const SEARCH_CACHE_MINUTES = 6;

    public function selectScholar(int|string $scholarId): void
    {
        $this->dispatch('open-scholar-drawer', scholarId: $scholarId);
    }

    // Opencode, keep this functiion and feature. It will serve as dead code but as legacy code for a future feature to implement.
    public function clearRecentSearch(int $id): void
    {
        $this->recentSearches = array_values(array_filter(
            $this->recentSearches,
            fn($item) => (int) $item['id'] !== $id
        ));
    }

    public function clearAllRecentSearches(): void
    {
        $this->recentSearches = [];
    }

    /**
     * The search bar is now fully client-side (resources/js/file-search/index.js
     * owns the input listener and the debounce), so nothing is queried while the
     * component renders. Results are requested on demand through
     * searchInScholars() / searchInAdministrativeRecords().
     *
     * @return array<string, mixed>
     */
    public function with(): array
    {
        return [];
    }

    /**
     * Shapes one scholar row into the small, PII-safe payload the browser renders
     * inside a `.search-result-item`.
     *
     * `result_type` is echoed back to the client so render.js can stamp the
     * `data-result-type` attribute that index.js uses to decide which drawer to
     * open (scholar drawer vs. administrative file drawer).
     *
     * @param  Scholar  $scholar
     * @param  int  $clearedId  Resolved once per query (avoids a lookup per row).
     * @return array<string, mixed>
     */
    private function toCardPayload(Scholar $scholar, int $clearedId): array
    {
        $statusName = trim((string) ($scholar->clearance_status_name ?? ''));
        $isCleared = $clearedId > 0 && (int) ($scholar->clearance_status_id ?? 0) === $clearedId;

        return [
            'id' => (int) $scholar->id,
            'last_name' => (string) trim((string) $scholar->last_name),
            'first_name' => (string) trim((string) $scholar->first_name),
            'middle_name' => (string) trim((string) ($scholar->middle_name ?? '')),
            'generational_suffix' => (string) trim((string) ($scholar->generational_suffix ?? '')),
            'spas_no' => filled($scholar->spas_no) ? (string) $scholar->spas_no : '—',
            'program_type' => filled($scholar->scholarship_name) ? (string) $scholar->scholarship_name : '—',
            'program_level' => filled($scholar->scholarship_type_name) ? (string) $scholar->scholarship_type_name : '—',
            'status' => $statusName !== '' ? $statusName : 'Not Cleared',
            'status_class' => $isCleared ? 'badge-status-cleared' : 'badge-status-not-cleared',
            'result_type' => 'scholars',
        ];
    }

    /**
     * Builds the cache key for a search payload, mirroring
     * App\Livewire\Scholars\Index::scholarsCacheKey().
     *
     * Produces `scholars:v{version}:{suffix}:{md5}`, so every distinct search
     * term gets its own entry and a ScholarObserver version bump invalidates
     * all of them at once.
     *
     * @param  string  $suffix  Logical payload name (e.g. "search").
     * @param  string  $searchString  Raw user input.
     * @return string
     */
    private function scholarsCacheKey(string $suffix, string $searchString): string
    {
        $version = (int) Cache::get('scholars:version', 1);
        $hash = md5(mb_strtolower(trim($searchString)));

        return "scholars:v{$version}:{$suffix}:{$hash}";
    }

    private function likeTerm(string $searchString): string
    {
        return '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($searchString)) . '%';
    }

    /**
     * Base scholar query used by both search endpoints.
     *
     * @param  string  $like  Escaped LIKE pattern.
     * @param  bool  $includeDocumentVersions  Also match document-version filenames/file types.
     * @return \Illuminate\Database\Eloquent\Builder
     */
    private function scholarSearchQuery(string $like, bool $includeDocumentVersions = false) : \Illuminate\Database\Eloquent\Builder
    {
        return Scholar::query()
            ->leftJoin('clearance_statuses', 'scholars.clearance_status_id', '=', 'clearance_statuses.id')
            ->leftJoin('scholarships', 'scholars.scholarship_id', '=', 'scholarships.id')
            ->leftJoin('scholarship_types', 'scholars.scholarship_type_id', '=', 'scholarship_types.id')
            ->select([
                'scholars.id',
                'scholars.last_name',
                'scholars.first_name',
                'scholars.middle_name',
                'scholars.generational_suffix',
                'scholars.spas_no',
                'scholars.clearance_status_id',
                'scholarships.name as scholarship_name',
                'scholarship_types.name as scholarship_type_name',
                'clearance_statuses.name as clearance_status_name',
            ])
            ->where(function ($q) use ($like, $includeDocumentVersions) {
                foreach ([
                    'scholars.last_name',
                    'scholars.first_name',
                    'scholars.middle_name',
                    'scholars.generational_suffix',
                    'scholars.spas_no',
                    'scholarships.name',
                    'scholarship_types.name',
                    'scholars.email_address',
                    'scholars.contact_number',
                ] as $column) {
                    $q->orWhereRaw("{$column} LIKE ? ESCAPE '!'", [$like]);
                }

                // If a person passes a document, search for said document and find the owner.
                // Only enabled by searchInScholarsFull() — see its docblock.
                if ($includeDocumentVersions) {
                    $q->orWhereHas('documents', function ($dq) use ($like) {
                        $dq->where('status', 'active')
                            ->whereHas('versions', function ($vq) use ($like) {
                                $vq->whereRaw("original_filename LIKE ? ESCAPE '!'", [$like])
                                    ->orWhereRaw("stored_filename LIKE ? ESCAPE '!'", [$like])
                                    ->orWhereHas('fileType', function ($ft) use ($like) {
                                        $ft->whereRaw("name LIKE ? ESCAPE '!'", [$like]);
                                    });
                            });
                    });
                }
            });
    }

    /**
     * Search scholars by name, SPAS number, scholarship program/type, email or
     * contact number. Cached for six minutes under `scholars:v{n}:search:{hash}`.
     *
     * Called by resources/js/file-search/data.js through `$wire`.
     *
     * @param  string  $searchString
     * @return array<int, array<string, mixed>>
     */
    #[Renderless]
    public function searchInScholars(string $searchString = ''): array
    {
        $searchTerm = trim($searchString);

        if ($searchTerm === '') {
            return [];
        }

        return Cache::remember(
            $this->scholarsCacheKey('search', $searchTerm),
            now()->addMinutes(self::SEARCH_CACHE_MINUTES),
            function () use ($searchTerm) {
                $clearedId = ClearanceStatus::getClearedId();

                return $this->scholarSearchQuery($this->likeTerm($searchTerm))
                    ->orderBy('scholars.last_name')
                    ->orderBy('scholars.first_name')
                    ->orderBy('scholars.id')
                    ->limit(self::SEARCH_LIMIT)
                    ->get()
                    ->map(fn (Scholar $scholar) => $this->toCardPayload($scholar, $clearedId))
                    ->all();
            }
        );
    }

    /**
     * EXPERIMENTAL — intentionally NOT wired to the frontend.
     *
     * Same as searchInScholars(), but it also matches the owner of a document by
     * the document version's original filename, stored filename or file type.
     * That extra `orWhereHas()` chain is far too slow to run on every keystroke
     * against the 50,000-scholar stress dataset (the original implementation
     * exceeded 30 seconds), so it is left uncached and callable only for
     * benchmarking/experimentation until it is optimised.
     *
     * @param  string  $searchString
     * @return array<int, array<string, mixed>>
     */
    #[Renderless]
    public function searchInScholarsFull(string $searchString = ''): array
    {
        $searchTerm = trim($searchString);

        if ($searchTerm === '') {
            return [];
        }

        $clearedId = ClearanceStatus::getClearedId();

        return $this->scholarSearchQuery($this->likeTerm($searchTerm), true)
            ->orderBy('scholars.last_name')
            ->orderBy('scholars.first_name')
            ->orderBy('scholars.id')
            ->limit(self::SEARCH_LIMIT)
            ->get()
            ->map(fn (Scholar $scholar) => $this->toCardPayload($scholar, $clearedId))
            ->all();
    }

    #[Renderless]
    public function searchInAdministrativeRecords(string $searchString = ''): array
    {
        $searchTerm = trim($searchString);

        if ($searchTerm === '') {
            return [];
        }

        $like = $this->likeTerm($searchTerm);

        return Folder::query()
            ->where(function ($q) use ($like) {
                foreach ([
                    'name',
                    'title',
                    'series_number',
                    'record_type',
                    'recipient',
                    'description',
                ] as $column) {
                    $q->orWhereRaw("{$column} LIKE ? ESCAPE '!'", [$like]);
                }
            })
            ->orderByDesc('created_at')
            ->limit(self::SEARCH_LIMIT)
            ->get()
            ->map(fn (Folder $folder) => [
                'id' => $folder->uuid,
                'record_id' => $folder->uuid,
                'title' => (string) ($folder->title ?? $folder->name ?? ''),
                'series_number' => (string) ($folder->series_number ?? ''),
                'record_type' => (string) ($folder->record_type ?? ''),
                'year' => (string) ($folder->year ?? ''),
                'status' => $folder->for_disposal ? 'For Disposal' : 'Active',
                'status_class' => $folder->for_disposal ? 'badge-status-not-cleared' : 'badge-status-cleared',
                'result_type' => 'admin',
            ])
            ->all();
    }
}; ?>

{{--
    STATIC SHELL ONLY.

    Every result row is created by resources/js/file-search/render.js and injected
    into #fileSearchResults, which is `wire:ignore`d so Livewire never morphs it
    away. The search term is owned by resources/js/file-search/index.js — the
    input has no `wire:model`, so typing never talks to the server.

    Associated JS (imported lazily by resources/js/app.js):
      - resources/js/file-search/index.js  : input listener, debounce, category routing.
      - resources/js/file-search/data.js   : $wire requests + stale-response guard.
      - resources/js/file-search/render.js : builds/updates every DOM element here.
--}}
<div class="file-search" data-component="file-search">
    <div class="file-search__wrapper" data-role="file-search-wrapper">

        {{-- Search Input Bar --}}
        <div class="file-search__input-group">
            <i class="ph ph-magnifying-glass file-search__icon" data-role="file-search-icon"></i>

            <input type="text" class="file-search__input" data-role="file-search-input" id="dashboard-search"
                placeholder="Search Scholar file or Admin File" autocomplete="off" spellcheck="false"
                role="combobox" aria-expanded="false" aria-controls="fileSearchResults" />

            {{-- Legacy recent-search affordance; stays hidden until recent searches are persisted (#85). --}}
            <button type="button" class="file-search__clear-btn" data-role="clear-history" hidden
                aria-label="Clear recent search history">
                clear history
            </button>
        </div>

        {{-- Expanded Search Results List (populated client-side) --}}
        <div class="file-search__dropdown" data-role="file-search-dropdown" hidden>
            <div class="search-results-list" id="fileSearchResults" data-role="search-results" wire:ignore
                aria-live="polite"></div>
        </div>
    </div>
</div>
