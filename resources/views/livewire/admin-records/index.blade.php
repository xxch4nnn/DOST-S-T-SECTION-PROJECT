@php
    $isGlobalSearch = ! $selectedCategory && $search !== '';
    $hasRecords = $groupedRecords->contains(fn ($records) => $records->isNotEmpty());
@endphp

<div class="admin-files-page">
    @if(!$selectedCategory)
        {{-- Screen 1: Administrative File List (Category Folder Overview Stack) --}}
        <div class="admin-files-page__header">
            <h1>{{ __('Administrative File List') }}</h1>

            @can('createAdminRecords')
                <a href="{{ route('admin-records.create') }}"
                    class="btn btn-info text-white px-4 py-2 rounded-pill fw-semibold shadow-sm d-inline-flex align-items-center">
                    <i class="ph ph-file-plus me-2 fs-5"></i> Add Administrative File
                </a>
            @endcan
        </div>
    @else
        {{-- Screen 2-5: Category Detail View with Breadcrumbs --}}
        <div class="admin-breadcrumb-bar admin-breadcrumb-bar--with-action">
            <div class="admin-breadcrumb-main">
                <button type="button" class="admin-back-btn" wire:click="clearCategory" title="Back to Category List">
                    <i class="ph ph-caret-left"></i>
                </button>
                <span class="admin-breadcrumb-title">Administrative Files</span>
                <span class="admin-breadcrumb-sep">/</span>
                <span class="admin-breadcrumb-active">{{ $selectedCategory }}</span>
            </div>

            @can('createAdminRecords')
                <a href="{{ route('admin-records.create') }}"
                    class="btn btn-info text-white px-4 py-2 rounded-pill fw-semibold shadow-sm d-inline-flex align-items-center">
                    <i class="ph ph-file-plus me-2 fs-5"></i> Add Administrative File
                </a>
            @endcan
        </div>
    @endif

    {{-- Search --}}
    <div class="scholars-search-row">
        <div class="scholars-search-input-group">
            <i class="ph ph-magnifying-glass scholars-search-icon"></i>
            <input id="adminFileSearchInput" wire:model.live.debounce.250ms="search" type="text"
                autocomplete="off" spellcheck="false" class="scholars-search-input"
                placeholder="Search Administrative File">
        </div>
    </div>

    {{-- Optimistic loading bar: content stays visible while Livewire queries --}}
    <div class="scholars-folders-loading" style="display: none;" wire:loading.block
        wire:target="search,selectCategory,clearCategory" role="status" aria-label="Loading administrative files">
        <div class="scholars-folders-loading__bar"></div>
    </div>

    @if(!$selectedCategory && !$isGlobalSearch)
        {{-- Category navigation stays the default overview --}}
        <div class="admin-category-stack">
            @foreach($categories as $category)
                <div class="admin-category-card" wire:click="selectCategory('{{ $category }}')"
                    wire:key="admin-category-{{ $loop->index }}">
                    <h2 class="admin-category-card__title">{{ $category }}</h2>
                    <span class="admin-category-card__count">Category Folder</span>
                </div>
            @endforeach
        </div>
    @elseif($hasRecords)
        {{-- Category records, or global search results grouped by year --}}
        <div class="year-folders-stack">
            @foreach($groupedRecords as $year => $recordsInYear)
                @php
                    $isExpanded = in_array((string) $year, $expandedYears, true);
                @endphp

                <div class="year-folder-item" wire:key="admin-year-{{ $year }}">
                    {{-- Year Folder Header Card --}}
                    <div class="year-folder-header {{ $isExpanded ? 'year-folder-header--expanded' : '' }}"
                        wire:click="toggleYear('{{ $year }}')">
                        <div class="year-folder-tab">
                            <span class="year-folder-title">{{ $year }}</span>
                        </div>
                    </div>

                    {{-- Folder Body Content (Expanded Grid) --}}
                    @if($isExpanded)
                        <div class="year-folder-body">
                            <div class="scholars-grid">
                                @foreach($recordsInYear as $card)
                                    <div class="admin-file-card" wire:click="openRecord('{{ $card->uuid }}')"
                                        wire:key="admin-file-{{ $year }}-{{ $card->uuid }}-{{ $loop->index }}">
                                        <div class="admin-file-card__header">
                                            <h3 class="admin-file-name">{{ $card->title ?? $card->name }}</h3>
                                            <span class="badge badge-status-not-cleared">
                                                {{ $card->record_type ?? 'Record' }}
                                            </span>
                                        </div>

                                        <div class="admin-file-card__series">
                                            Series No: {{ $card->series_number ?? 'N/A' }}
                                        </div>

                                        <div class="admin-file-card__meta-grid">
                                            <div class="admin-meta-sub">
                                                <label>Recipient</label>
                                                <span>{{ $card->recipient ?? 'N/A' }}</span>
                                            </div>

                                            <div class="admin-meta-sub">
                                                <label>Year / Quarter</label>
                                                <span>{{ $card->year ?? 'N/A' }}{{ $card->quarter ? ' ('.$card->quarter.')' : '' }}</span>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @else
        {{-- Shared empty state for no records and no search matches --}}
        <div class="scholars-empty-state" role="status">
            <i class="ph ph-folder-open display-6 mb-2 text-secondary"></i>
            <p class="mb-0 fs-6">No administrative files found.</p>
        </div>
    @endif

    {{-- Administrative File Slide-Over Drawer & Lightbox Viewer --}}
    <livewire:admin-records.file-drawer />
    <livewire:dashboard.document-viewer />
</div>
