{{-- Year Folders Stack --}}
        <div class="year-folders-stack">
            @foreach($groupedScholars as $year => $scholarsInYear)
                <div class="year-folder-item" x-data="{ open: false }" wire:key="year-folder-{{ $year }}">
                    <div class="year-folder-header" @click="open = ! open" data-year-header="{{ $year }}">
                        <div class="year-folder-tab">
                            <span class="year-folder-title">{{ $year }}</span>
                        </div>

                        <input type="checkbox" class="year-folder-checkbox" data-year-checkbox="{{ $year }}" @click.stop>
                    </div>

                    <div x-show="open" x-cloak class="year-folder-body">
                        @if($scholarsInYear->isEmpty())
                            <div class="text-center text-muted py-4">
                                <i class="ph ph-folder-open display-6 mb-2 text-secondary"></i>
                                <p class="mb-0 fs-6">No scholars found for year {{ $year }}.</p>
                            </div>
                        @else
                            <div class="scholars-grid">
                                @foreach($scholarsInYear as $scholar)
                                    {{--
                                    data-scholar_selected: A boolean to determine if the scholar was selected (similar to how
                                    GDrives folders are selected by single clicking or right clicking on it). When it is true, it
                                    will display the batch action toolbar at the top of the page.

                                    openScholar: Calls on to the scholar-drawer.blade file's openDrawer() function to display the
                                    side panel of the scholar's information.
                                    --}}
                                    <div class="scholar-grid-card" x-data="{scholar_selected : false}"
                                        data-scholar_id={{ $scholar->id }} data-scholar_selected="false"
                                        wire:click="openScholar({{ $scholar->id }})">
                                        <div class="scholar-grid-card__header">
                                            <h3 class="scholar-name">
                                                {{ $scholar->last_name }}, {{ $scholar->first_name }}
                                                {{ $scholar->middle_name ? substr($scholar->middle_name, 0, 1) . '.' : '' }}
                                                {{ $scholar->generational_suffix }}
                                            </h3>
                                            <span
                                                class="badge {{ $scholar->clearance_status_id === 2 ? 'badge-status-cleared' : 'badge-status-not-cleared' }}">{{ $scholar->clearanceStatus?->name ?? 'Not found.' }}</span>
                                        </div>

                                        <div class="scholar-grid-card__spas">
                                            SPAS ID: {{ $scholar->spas_no ? $scholar->spas_no : "—"}}
                                        </div>

                                        <div class="scholar-grid-card__meta-grid">
                                            <div class="scholar-meta-sub">
                                                <label>Scholarship Program</label>
                                                <span>{{ $scholar->scholarship_program ?? 'Not found.' }}</span>
                                            </div>
                                            <div class="scholar-meta-sub">
                                                <label>Scholarship Program Type</label>
                                                <span>{{ $scholar->scholarship_program_type ?? 'Not found.' }}</span>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
