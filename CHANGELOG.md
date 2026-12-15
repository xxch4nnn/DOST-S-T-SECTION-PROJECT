# Changelog

All notable changes to DOSTorage are documented in this file.

Format based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), extended with **date-time** and **user** on every bullet.  
Versioning follows team release tags when cut; until then use `[Unreleased]`.

## Entry format (required)

Every bullet **must** start with:

```text
- **YYYY-MM-DD HH:mm:ss +08:00** · **Name** (`@github` or `git:user <email>`) — summary
```

- **Timezone:** Asia/Manila (`+08:00`) unless the author is working in another zone (then use that zone’s offset and say so).
- **User:** human owner of the change (GitHub login and/or `git config user.name` / `user.email`). Agents list the **human principal** first (e.g. Chan), then agent label if useful (`Chan` / Composer).
- Do not omit time; if only the calendar day is known for a backfill, use `12:00:00 +08:00` and note `(time approximate)`.

## [Unreleased]

### Added
- **2026-12-15 10:00:00 +08:00** · **Waks** (`@WakenMac`) — Expanded `database/seeders/DummyScholarSeeder.php` from 20 hard-coded rows to 150 generated dummy scholars spanning all 17 regions, 82 provinces and 149 cities/municipalities, award years 2000–2026 (recent batches weighted heavier), all 3 scholarships × 2 program types, all 12 schools, all 5 courses and both clearance statuses, with a fixed random seed so runs are reproducible and `unique_scholar_name` / `contact_number` / `spas_no` are never violated. Added `database/seeders/DummyFileSeeder.php`, which gives every scholar a Certificate of Registration and a Certificate of Grades copied from `database_path('sample_pdfs')` into local storage (UUID paths, varied semester/year metadata) and is safe to re-run, then registered it in `DatabaseSeeder` after `DocumentSeeder`.
- **2026-12-10 23:45:00 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Added a precautionary disclaimer callout (`.batch-export-modal__notice`) inside `#batchExportModal` in `resources/views/livewire/scholars/index.blade.php` and `_scholars-page.scss` advising users that selected file types may not exist for every scholar and recommending including the Information Sheet.
- **2026-12-10 15:43:00 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Added batch audit logging (`AuditLog::recordBatchDocumentAccess()`, `Index::writeAudit()`, and `$wire.writeAudit()` calls in `resources/views/livewire/scholars/index.blade.php`) for grouped print and download actions with `record_id => null` and `after_payload` containing `selected_ids` and `file_types_included`.
- **2026-12-10 15:08:00 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Wired the batch scholar ZIP download pipeline in `resources/views/livewire/scholars/index.blade.php` (`window.Echo.private` subscription on `scholar-exports.{userId}.{exportId}` stitched to `#batchExportProgressContainer`) and `app/Livewire/Scholars/Index.php` (`downloadScholars()` dispatching `downloadAllScholarsDocuments()` or `downloadSelectedScholarsDocuments()` with unique types from `Scholar::getAvailableFileTypes()`), while fixing array/counter/info-sheet bugs in `app/Models/Scholar.php`.
- **2026-12-10 14:35:00 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Implemented batch scholar PDF printing via `Index::getBatchScholarFiles()` (sorting scholar IDs descending and returning `scholar_files` with `secure_stream_url`) and client-side `mergeBatchScholarFiles()` in `resources/views/livewire/scholars/index.blade.php` (20% query phase + 80% per-scholar/per-file progress incremented per completed file group). Also fixed `Scholar::getScholarSelectedGroupedDocumentsForDownloading()` string/binding parameters in `app/Models/Scholar.php`.
- **2026-12-10 14:15:00 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Added the centered curved-corner Group Print/Download modal (`#batchExportModal`) in `resources/views/livewire/scholars/index.blade.php` and `_scholars-page.scss`, wired to a new `#[Renderless]` `Index::getAvailableFileTypes()` method in `app/Livewire/Scholars/Index.php` with file-type-only selection, a reactive single `Print`/`Download` button, and `.progressBar` UI helpers.
- **2026-12-09 22:47:00 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Added the client-side Quick Preview lightbox (right-click `.preview-media-container` lookup via `data-file-id` + `data-page-number`, top-centered zoom/page toolbar, far-left/right chevrons, and hidden-scrollbar panning) to `resources/views/livewire/scholars/files/edit.blade.php`.
- **2026-12-09 22:42:00 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Added a client-side single-page Quick Preview lightbox in `resources/views/livewire/scholars/files/add.blade.php` and `_file-editor.scss` triggered by right-clicking `.preview-media-container` (matching by `data-file-id` and `data-page-number`), featuring a top-centered zoom/page toolbar, non-scrollable centered page view, and far-left/far-right navigation chevrons.
- **2026-12-09 22:17:00 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Added the matching `.progressBar` UI and compilation/upload progress logic (`10%` card extraction + `90%` per-file/per-page PDF merging + red error freeze state) to `resources/views/livewire/scholars/files/edit.blade.php`.
- **2026-12-09 22:15:00 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Repurposed the `.progressBar` UI and error-freeze state in `resources/views/livewire/scholars/files/add.blade.php` to track selected card extraction (10%) and per-file / per-page PDF merging (90%) before upload and save.
- **2026-12-08 18:57:00 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Added an empty-state prompt with an `Add New Document` CTA inside the Scanned Files section of `scholar-drawer.blade.php` when `$file_groups` is empty.
- **2026-12-08 17:54:00 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Added `.progressBar--error` styling (`_scholar-drawer.scss`) and `failPrintProgress()` (`scholar-drawer.blade.php`) so print pipeline errors freeze the progress bar at its current percentage, turn it red, and display `"Error encountered."`.
- **2026-12-08 17:41:00 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Added a system-styled frontend print progress bar (`.progressBar`) in `scholar-drawer.blade.php` and `_scholar-drawer.scss` triggered by `#drawerPrintCompiledBtn`, tracking selected card extraction (10%), URL retrieval (10%), and per-file / per-page PDF merging (80%).
- **2026-12-06 20:00:31 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Wired client-side multi-document PDF compilation in `scholar-drawer.blade.php` (`prepareUrl`, `mergeFiles`, and renderless `getDownloadUrls`) plus `DocumentController::viewTemporaryInfoSheet` (`scholars.info-sheet.view`) so selected scholar documents and temporary info sheets are fetched via stream URLs, merged via PDF.js + jsPDF, and downloaded or printed client-side.
- **2026-12-06 18:45:23 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Populated the placeholder download selection UI inside `scholar-drawer.blade.php` (`.scholar-drawer__download_scholars`) and `_scholar-drawer.scss` with folder-styled `All`, `Information`, and expandable `Scholar Documents` sections, `$file_groups` type grid cards, mini-paper document cards, and placeholder `Download` / `Print` buttons.
- **2026-12-06 17:15:40 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Added `hasUploadedInfoSheet()` and `appendTemporaryInfoSheetToZip()` private helpers in `app/Models/Scholar.php`, and wired `downloadScholar()` / `downloadScholars()` to embed a generated temporary Info Sheet PDF into the ZIP archive whenever no Information Sheet exists on file.
- **2026-12-06 08:57:52 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Added modular temporary info sheet PDF methods (`generateInfoSheetStream`, `streamInfoSheet`, `downloadInfoSheet`) to `app/Models/Scholar.php` wired to `resources/views/pdfs/temporary-info-sheet.blade.php`.
- **2026-12-06 08:44:23 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Added `resources/views/pdfs/temporary-info-sheet.blade.php`, a PDF/print-ready temporary Scholar Information Sheet Blade template with DOST-SEI header, 3 grouped data sections, and legacy pre-2010s fallback handling.
- **2026-12-05 00:31:53 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Added `database/seeders/DummyScholarSeeder.php` to seed a batch of 20 experimental dummy scholars across multiple award years, programs, schools, courses, and clearance statuses.
- **2026-09-04 14:27:00 +08:00** · **Chan** (`@xxch4nnn` / Antigravity) — Integrated `sweetalert2` for a global confirmation modal system. Added global Livewire listener `swal:confirm` in `resources/js/app.js`, preconfigured to use the DOST-Main Blue Bootstrap 5 styling and ignore default injected styles.
- **2026-08-28 16:22:00 +08:00** · **Chan** (`@xxch4nnn` / Antigravity) — AIOps PR diff validation and inference service integration: added `validate-edit-pr` prompt contract and template, `scripts/validate_pr_diff.py` policy checking CLI, 8-case golden evaluation dataset with quality thresholds (`ai/eval/golden.jsonl`), evaluation runner (`scripts/run_eval.py`), inference endpoints (`/health`, `/metrics`, `/predict`, `/v1/validate-pr`), and comprehensive reviewer summary (`planning/REVIEWER_SUMMARY.md`).

### Fixed
- **2026-12-12 09:58:00 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Fixed single-scholar signed ZIP streaming across `DocumentController` (`downloadBatchSingleExport()` inverted `contains($exportId)` check and `generateRelativePath()` `int $type` / double `.zip` mismatch) and `scholar-drawer.blade.php` (`basename($zipPath)` in `downloadScholar()` plus triggering `<a href>` download from `result.download_url`).
- **2026-12-09 22:56:00 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Bounded `.doc-viewer-sidebar` below the top toolbar row (`top: 4.75rem; height: calc(100vh - 4.75rem)`) so thumbnails no longer scroll over the top close/toolbar area, and extended `.doc-viewer-canvas-wrapper` / `.doc-viewer-paper` down to `1rem` from the bottom edge while preserving full `20px` rounded corners.
- **2026-12-08 17:58:00 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Fixed bottom clipping of `.download-panel__actions` and `.progressBar` inside `.scholar-drawer__white-card` by adding `min-height: 0`, replacing `height: 100%` with `flex: 0 0 auto; min-height: 100%; padding-bottom: 2rem;` on `.scholar-drawer__download_scholars`, and scrolling `#printProgressContainer` into view in `showPrintProgress()`.
- **2026-12-07 19:00:56 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Implemented cascading bottom-up and top-down selection state in `scholar-drawer.blade.php` (`toggleFileSelection`, `toggleFileTypeSelection`, `toggleScholarlyDocumentsSelection`, `toggleInformationSelection`, `toggleAllSelection`), fixing non-reactive `selectDocs` / `typeSelected` bindings and stale card selections when unchecking parent folders.
- **2026-12-07 18:29:20 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Applied the same SortableJS `@assets` + `initPreviewSortable()` and `<img>` PDF preview rendering fixes to `resources/views/livewire/scholars/files/add.blade.php`.
- **2026-12-07 18:28:00 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Fixed blank canvas and visible `X` button while dragging page cards in `edit.blade.php` by rendering PDF preview pages as `<img>` elements (so `forceFallback` cloning preserves page pixels), removing `fallbackOnBody: true` so `.preview-grid-wrapper` styles stay applied, and hiding `.btn-remove-page` inside `.sortable-fallback`.
- **2026-12-07 18:23:42 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Fixed SortableJS drag-and-drop reordering in `edit.blade.php` (`#image_preview_container`) by moving CDN scripts into `@assets` (removing `type="module"` from the UMD `Sortable.min.js` tag so `window.Sortable` loads before `@script`), adding `initPreviewSortable()` with explicit `draggable`/`filter` options, and disabling native image drag/selection in `_file-editor.scss`.
- **2026-12-06 17:05:30 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Removed `dd($stream)` debug stub in `scholar-drawer.blade.php` `downloadScholar()` and returned `$scholar->downloadInfoSheet()` directly so Livewire `SupportFileDownloads` triggers the PDF download.
- **2026-08-28 00:08:30 +08:00** · **Chan** (`@xxch4nnn` / Antigravity) — Remove leftover `dd($this)` debug call in `App\Livewire\Scholars\Edit` and sanitize empty string form inputs to `null` before model updates, preventing `SQLSTATE[22007]` date format errors on `clearance_date`. Add `clearance_date` and `for_disposal` casts to `Scholar.php`.
- **2026-08-25 22:16:00 +08:00** · **Chan** (`@xxch4nnn` / Antigravity) — Switch `@js($hasQuery)` in `file-search.blade.php` Alpine `x-show` and `:class` directives to reactive `$wire.query.trim() !== ''` so the dropdown menu dynamically appears when typing search queries.
- **2026-08-25 22:05:00 +08:00** · **Chan** (`@xxch4nnn` / Antigravity) — Include `middle_name` key in `searchResults` array mapping in `file-search.blade.php` to prevent `Undefined array key "middle_name"` PHP error during search rendering.
- **2026-08-18 23:35:00 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Fix `morphMany` relationship in `Scholar.php` by passing `'documentable'` prefix instead of `'documentable_type'`, preventing invalid `documentable_type_type` SQL column errors when loading scholar documents.
- **2026-08-18 16:30:00 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Remove redundant `overflow-auto` scrollbar on `.doc-viewer-canvas` in `document-viewer.blade.php` to eliminate the extra scroller in the document viewer overlay.
- **2026-08-13 00:16:00 +08:00** · **Chan** (`@xxch4nnn` / Antigravity) — Use `attributesToArray()` instead of `toArray()` in `DocumentVersionObserver` to prevent loaded Eloquent relations from being serialized and duplicated inside `current_version`. Move AuditLog creation to `DocumentVersionObserver`, restore `.doc-viewer-paper` scrollbars, and implement ETag / 304 HTTP caching in `DocumentController`.
- **2026-08-10 22:18:00 +08:00** · **Chan** (`@xxch4nnn` / Antigravity) — Fix type error in `App\Livewire\Scholars\Files\Edit`: remove redundant typed `$file_types` property and fetch `FileType` collection using `->get()` assigned to `$fileTypes`.

### Changed
- **2026-12-15 10:12:43 +08:00** · **Waks** (`@WakenMac`) — Made the scholars directory command strip sticky: `.lockInPlace` in `resources/views/livewire/scholars/index.blade.php` now uses `position: sticky; top: 0` from `resources/css/components/_scholars-page.scss`, so the page header, Add Scholar button, search box and batch toolbar stay on screen while the year folders scroll inside `<main>`. The strip is an opaque `#f4f6fa` flex column (matching `.main-canvas`) with the child margins folded into a `1.5rem` gap plus bottom padding, so folder cards slide underneath instead of showing through the gaps; `z-index: 20` keeps it under the scholar drawer, document viewer and batch export modal (1040+) and above the cards. No inner scroll container was introduced for the year-folder stack.
- **2026-12-14 23:31:20 +08:00** · **Waks** (`@WakenMac` / OpenCode) — Temporary Info Sheet PDF generation cut from **~1787 ms / ~51.6 MB peak / 169 KB** to **~102 ms / ~11.1 MB peak / ~19.9 KB** per scholar (30-scholar bulk export: 40 s+ → under 7 s). Root cause was **not** DomPDF's engine nor per-instance re-initialisation (measured: fresh `Dompdf` construction ≈ 9 ms of the total): the `@php` block in `resources/views/pdfs/temporary-info-sheet.blade.php` inlined a **1875×1875 RGBA PNG** data URI regex-lifted out of `public/DostSEILogo.svg`, so every render paid a full GD decode + alpha-mask split + re-encode through `Cpdf::addImagePngAlpha()` — 97 % of render time, since removing only the `<img>` dropped a sheet to ~51 ms. Replaced with a **256×256 / 11.5 KB** `public/DostSEILogo.png` referenced by absolute path (`public_path(...)`) instead of an inline base64 data URI, and switched the stylesheet off `'DejaVu Sans'` (TTF parse + embed + subset, which also inflated each PDF to 1.28 MB) to the core-font stack `'Helvetica Neue', Helvetica, Arial, sans-serif`, which embeds nothing; em dash, bullet and curly quotes all sit inside the core font's WinAnsi range so the sheet renders unchanged. CSS micro-optimisations (`letter-spacing`, the `*` selector, `@media print`) were measured at 0 ms gain and deliberately left alone. **Deferred on purpose** (documented, not implemented): the per-scholar grouped-document CTE scan, `withExists` parity in `downloadSelectedScholarsDocuments()`, the duplicated `Storage::exists()` stats, and the per-scholar synchronous Reverb broadcast — see `planning/PDF_INFO_SHEET_PERFORMANCE_PLAN.md`. DomPDF is now load-bearing on this path, which supersedes the 2026-08-04 “do not reintroduce” note while the stitch plan's Q8 “Drop DomPDF entirely” decision remains an open product call.
- **2026-12-14 22:09:11 +08:00** · **Waks** (`@WakenMac` / OpenCode) — Refactored `Scholar::downloadAllScholarDocuments()` and `Scholar::downloadSelectedScholarDocuments()` to take an explicit `int $userId` (the model no longer reads `Auth::id()`, so it is queue-safe), extracted the file-type/UUID narrowing into `filterGroupedDocumentsForExport()`, split progress maths into `countExportableFiles()` + `exportProgressPercent()` (fixes a `DivisionByZeroError` when no selected file exists on disk, keeps ticks inside 10–99, and stops re-broadcasting an unchanged percentage), removed the model's trailing `ready` broadcast so only the holder of the signed URL emits it, memoised `hasUploadedInfoSheet()` and dropped its dead `loadMissing()->withExists()` chain, and updated `resources/views/livewire/dashboard/scholar-drawer.blade.php` (`downloadScholar()`) to pass `Auth::id()` and broadcast `ready` with the signed URL.
- **2026-12-10 15:54:00 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Refactored batch scholar ZIP downloads from Livewire binary/base64 JSON responses to temporary signed URLs (`scholars.exports.download` + `DocumentController::downloadBatchExport()` streaming in 1 MB chunks and deleting `temp/export_{$exportId}.zip` afterward), updated `Index::downloadScholars()` and `resources/views/livewire/scholars/index.blade.php` to trigger native browser downloads, and standardized the temp filename across `Scholar::downloadAllScholarsDocuments()` and `Scholar::downloadSelectedScholarsDocuments()`.
- **2026-12-09 22:46:00 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Enabled hidden-scrollbar horizontal and vertical scrolling on `.quick-preview-stage` in `_file-editor.scss` and updated `applyQuickPreviewZoom()` in `add.blade.php` to resize rendered dimensions (`width`/`height`) so zoomed pages pan cleanly without clipping edges.
- **2026-12-07 22:33:56 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Rebased scholar ZIP downloads in `scholar-drawer.blade.php` (`downloadScholar`) and `Scholar.php` (`downloadAllScholarDocuments`, `downloadSelectedScholarDocuments`, shared `buildScholarZip`, plus `d.uuid as document_uuid` fix in `getScholarGroupedDocumentsForDownloading`), and simplified `mergeFiles(urls)` in `scholar-drawer.blade.php` to be print-only.
- **2026-12-07 18:15:11 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Applied the same `#submit_btn` validation guard (`disabled` + `wire:ignore` + `updateSubmitButtonState()`) to `resources/views/livewire/scholars/files/edit.blade.php` for Document Type, dynamic required metadata fields, and loaded/uploaded page previews.
- **2026-12-07 17:55:46 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Disabled `#submit_btn` by default in `resources/views/livewire/scholars/files/add.blade.php` and added `updateSubmitButtonState()` validation requiring a valid Document Type (`!== '-1'`), at least one uploaded page preview, and all required fields inside `#dynamic_metadata_container`.
- **2026-12-06 18:51:21 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Updated `_scholar-drawer.scss` so `.download-types-grid` stacks file-type groups as single-column rows (overriding `.scholars-grid` cascade order) and gave both Download and Print placeholder buttons matching white default styling with hover color transitions.
- **2026-12-06 16:45:52 +08:00** · **Waken** (`@WakenMac` / Antigravity) — Migrated `resources/css/app.scss` from deprecated Sass `@import` rules to `@use` (with Bootstrap 5 variable configuration via `with (...)`), moved `@phosphor-icons/web/regular` CSS import to `resources/js/app.js`, and enabled `quietDeps: true` in `vite.config.js` to suppress third-party Bootstrap Sass deprecation noise.
- **2026-09-04 14:27:00 +08:00** · **Chan** (`@xxch4nnn` / Antigravity) — Updated "Add Scholar" button UI in `scholars.index` to match DOST-Main Blue aesthetic (`btn-info text-white rounded-pill`) instead of the heavy dark blue, and added spacing/icons.
- **2026-08-13 23:50:00 +08:00** · **Chan** (`@xxch4nnn`) — PR #86 / #93: rebase onto post-#81 master; clear mock recent-search PII; fix Alpine `--has-dropdown` binding; wire recent rows to `selectScholar`; rename clear control to “clear history”.
- **2026-08-12 11:15:00 +08:00** · **Chan** (`@xxch4nnn`) — Fixed layout feedback from PR #81: single scroll container (`.main-canvas` `overflow: hidden`, `<main>` scroll), reverted silent background shift (`#f4f6fa`), and extracted remaining layout inlines to utility classes.
- **2026-08-10 15:05:00 +08:00** · **Rui** (`@Mushimuche`) — Dashboard search UI refactor: fixed visual jump on dropdown expansion by stabilizing wrapper padding/borders, added Alpine.js fade animations, and Recent Searches UI (see PR #86 / issue #93).
- **2026-08-10 04:45:00 +08:00** · **Chan** (`@xxch4nnn` / Composer) — Dashboard search (#76 / Q09=A): match scholars via `document_versions` filename/type plus mother scholar fields; drop fake demo fallback.
- **2026-08-10 04:35:00 +08:00** · **Chan** (`@xxch4nnn` / Composer) — ScholarObserver (#75 / Q08=C): audit create/update/delete onto `audit_logs.record_*` (no `loggable_*`, no FTS column, no DocumentObserver).
- **2026-08-10 04:20:00 +08:00** · **Chan** (`@xxch4nnn` / Composer) — Document viewer (#74): port pdf.js viewer/print/download/zoom from `db-integration` onto `currentVersion` + `documents.view` stream route (no DomPDF; no folders).
- **2026-08-10 03:55:00 +08:00** · **Chan** (`@xxch4nnn` / Composer) — UUID documents schema (#73): additive migrations reshape `documents` to thin shell (`uuid` dual-key kept with bigint `id`) and move file payload to `document_versions` (`file_path` relative, `file_size_bytes` bigint); upload/download callers + tests updated.

### Added
- **2026-08-10 03:01:00 +08:00** · **Chan** (`@xxch4nnn`) — UUID Documents RFC (`docs/db/DOCUMENTS_UUID_RFC.md`): additive migration plan for thin UUID `documents` shell + file data on `document_versions`, per CHAN_ACK Q05=B.
- **2026-08-10 03:01:00 +08:00** · **Chan** (`@xxch4nnn`) — CHAN_ACK Q02=B, Q05=B, Q07=C on Wakin Q01–Q16 answers lock; all blockers resolved, automation unblocked for thin slice PRs.

### Changed
- **2026-08-10 03:01:00 +08:00** · **Chan** (`@xxch4nnn`) — Folders RFC (`planning/RFC_Q05_FOLDERS_AS_DOCUMENTABLE.md`) status: Open → **Decided: Park for post-V1** (Q07=C).
- **2026-08-10 03:01:00 +08:00** · **Chan** (`@xxch4nnn`) — Wakin answers lock (`planning/WAKIN_Q01_Q16_ANSWERS_LOCK_2026-08-10.md`): Q02/Q05/Q09 status updated from BLOCKED to ACK'd; execution order updated.

### Fixed
- **2026-08-12 16:10:00 +08:00** · **Chan** (`@xxch4nnn` / Antigravity) — Implement ETag / 304 Not Modified HTTP caching in `DocumentController::viewFile`: generate version-based ETag headers, validate `If-None-Match` for instant zero-bandwidth browser re-use when file is unchanged, and automatically invalidate cache whenever a new version is created. Raise memory limit to 512M for PDF binary processing, unify `$relativePath`, and simplify `currentVersion()` to `latestOfMany('id')`.
- **2026-08-10 22:18:00 +08:00** · **Chan** (`@xxch4nnn` / Antigravity) — Fix type error in `App\Livewire\Scholars\Files\Edit`: remove redundant typed `$file_types` property and fetch `FileType` collection using `->get()` assigned to `$fileTypes`.

### Changed
- **2026-08-10 03:55:00 +08:00** · **Chan** (`@xxch4nnn` / Composer) — UUID documents schema (#73): additive migrations reshape `documents` to thin shell (`uuid` dual-key kept with bigint `id`) and move file payload to `document_versions` (`file_path` relative, `file_size_bytes` bigint); upload/download callers + tests updated.

### Added
- **2026-08-10 03:01:00 +08:00** · **Chan** (`@xxch4nnn`) — UUID Documents RFC (`docs/db/DOCUMENTS_UUID_RFC.md`): additive migration plan for thin UUID `documents` shell + file data on `document_versions`, per CHAN_ACK Q05=B.
- **2026-08-10 03:01:00 +08:00** · **Chan** (`@xxch4nnn`) — CHAN_ACK Q02=B, Q05=B, Q07=C on Wakin Q01–Q16 answers lock; all blockers resolved, automation unblocked for thin slice PRs.

### Changed
- **2026-08-10 03:01:00 +08:00** · **Chan** (`@xxch4nnn`) — Folders RFC (`planning/RFC_Q05_FOLDERS_AS_DOCUMENTABLE.md`) status: Open → **Decided: Park for post-V1** (Q07=C).
- **2026-08-10 03:01:00 +08:00** · **Chan** (`@xxch4nnn`) — Wakin answers lock (`planning/WAKIN_Q01_Q16_ANSWERS_LOCK_2026-08-10.md`): Q02/Q05/Q09 status updated from BLOCKED to ACK'd; execution order updated.

### Added
- **2026-08-19 13:54:00 +08:00** · **Palab** (`@palab`) — Added Alpine listener for `document-updated` event and session flash support in `notification-toast.blade.php` to handle Waken's DocumentObserver backend events (PR #92).
- **2026-08-19 13:54:00 +08:00** · **Palab** (`@palab`) — Added Alpine listener for `document-updated` event and session flash support in `notification-toast.blade.php` to handle Waken's DocumentObserver backend events (PR #92).
- **2026-08-08 16:56:00 +08:00** · **Chan** (`@xxch4nnn`) — EC2 staging sandbox runbook + `scripts/deploy-staging.sh` (single-box Nginx/PHP/MySQL path; not production Decision Gate) (`planning/AWS_STAGING_EC2_RUNBOOK.md`).
- **2026-08-08 16:56:00 +08:00** · **Chan** (`@xxch4nnn`) — EC2 staging sandbox runbook + `scripts/deploy-staging.sh` (single-box Nginx/PHP/MySQL path; not production Decision Gate) (`planning/AWS_STAGING_EC2_RUNBOOK.md`).
- **2026-08-08 13:50:00 +08:00** · **Chan** (`@xxch4nnn`) — Scholar upload/edit persist `documents.metadata.category` alongside `document_versions` on staged saves (#65).
- **2026-08-06 15:20:00 +08:00** · **Chan** (`@xxch4nnn`) — Scholar file upload wizard, edit-scholar document management, notifications center + corner toasts (#65 / `@Mushimuche`).
- **2026-08-06 15:20:00 +08:00** · **Chan** (`@xxch4nnn`) — `viewNotifications` permission in `RolesAndPermissionsSeeder`, assigned to Super Admin, Admin, and Encoder roles (#65).
- **2026-08-06 15:20:00 +08:00** · **Chan** (`@xxch4nnn`) — Document versioning (`DocumentVersion`) creation for staged file uploads in `AddFile` and `Scholars/Edit` (#65).
- **2026-08-06 01:45:00 +08:00** · **Chan** (`@xxch4nnn`) — Wakin Q1–Q12 vs mother implementation matrix + DB adoption guide (`planning/WAKIN_Q12_VS_IMPLEMENTATION_2026-08-06.md`); PR #65 cross-check addendum (`planning/PR65_REVIEW_2026-08-06.md`).
- **2026-08-05 00:40:00 +08:00** · **Chan** (`@xxch4nnn`) — AWS production deployment design prompt (planning SoT only; Decision Gate before provision) (`planning/AWS_PRODUCTION_DEPLOYMENT_PROMPT.md`).
- **2026-08-05 00:40:00 +08:00** · **Chan** (`@xxch4nnn`) — CI Path 3: `synthetic-smoke` job (PHPUnit `@group smoke` + live `/health`/`/login` curl) and gated manual `deploy.yml` (staging/prod; requires `confirm_aws_gates=APPROVED`).
- **2026-08-05 00:40:00 +08:00** · **Chan** (`@xxch4nnn`) — `ProductionSmokeTest` covering health, auth, upload, download forbid/allow (`tests/Feature/ProductionSmokeTest.php`).
- **2026-08-05 00:13:37 +08:00** · **Chan** (`@xxch4nnn` / `xxch4nnn <johned623@gmail.com>`) — Changelog bullets now require date-time + user (this policy); see “How to update”.
- **2026-08-05 00:11:00 +08:00** · **Chan** (`@xxch4nnn`) — Version-pinned official tech-stack documentation index (`docs/TECH_STACK_DOCS.md`) + Cursor rule `.cursor/rules/tech-stack-docs.mdc` for agentic coding (#61).
- **2026-08-04 16:00:00 +08:00** · **Chan** (`@xxch4nnn`) — Draft technical specification + user manual under `docs/` (PM review before client share) (#53).
- **2026-08-04 16:00:00 +08:00** · **Chan** (`@xxch4nnn`) — Bible Keeper execution prompt + DTR backfill notes under `planning/` (#53).
- **2026-08-04 15:42:00 +08:00** · **Chan** (`@xxch4nnn`) — Route-level Spatie role/permission gates; policies + `AuthServiceProvider`; download 403; `offline_queue` scaffold (#52 / #36–#38).
- **2026-08-04 15:42:00 +08:00** · **Chan** (`@xxch4nnn`) — Feature tests: `RoutePermissionGateTest`, `OfflineQueueScaffoldTest` (#52).
- **2026-08-04 02:20:00 +08:00** · **Chan** (`@xxch4nnn`) — Sample PDF fixtures under `database/sample_pdfs/` (PR-B) with relative-path loader helper (#46).
- **2026-08-04 02:20:00 +08:00** · **Chan** (`@xxch4nnn`) — QA evidence capture path `planning/exports/phpunit_YYYY-MM-DD.txt` (#46 / #44).
- **2026-08-04 02:20:00 +08:00** · **Chan** (`@xxch4nnn`) — Project Bible audit handoff pack: `HANDOFF_GUIDE.md`, `HANDOFF_GITHUB_ISSUES.md`, `HANDOFF_COVERAGE_MATRIX.md` (#46).
- **2026-08-04 01:30:00 +08:00** · **Chan** (`@xxch4nnn`) — `file_groups` taxonomy + `metadata_template` / `documents.metadata` (BE-03 / #35).
- **2026-08-04 01:30:00 +08:00** · **Chan** (`@xxch4nnn`) — Schema map + Q9 primary-key draft (`docs/db/SCHEMA_MAPPING.md`, `docs/db/METADATA_PRIMARY_KEYS.md`) (#35).
- **2026-08-04 01:30:00 +08:00** · **Chan** (`@xxch4nnn`) — Stitch implementation plan locked from Wakin Q1–Q12; Hermes comparison + `db-integration` reject note (#35).
- **2026-08-04 01:30:00 +08:00** · **Chan** (`@xxch4nnn`) — Agentic / stitch trail changelog process institutionalised in CONTRIBUTING + AGENTS (#35).
- **2026-08-04 01:30:00 +08:00** · **Chan** (`@xxch4nnn`) — Open PR review snapshot (`planning/PR_REVIEW_OPEN_2026-08-04.md`) (#35).

### Security
- **2026-08-06 15:20:00 +08:00** · **Chan** (`@xxch4nnn`) — Gated `notifications.index` route behind `permission:viewNotifications` and verified email/auth (#65).
- **2026-08-06 15:20:00 +08:00** · **Chan** (`@xxch4nnn`) — Authorized document deletion in `Scholars/Edit` with `DocumentPolicy::delete` check and scoped composite `documentable_type` + `documentable_id` filtering against cross-morph deletion (#65).
- **2026-08-06 15:20:00 +08:00** · **Chan** (`@xxch4nnn`) — Gated `notifications.index` route behind `permission:viewNotifications` and verified email/auth (#65).
- **2026-08-06 15:20:00 +08:00** · **Chan** (`@xxch4nnn`) — Authorized document deletion in `Scholars/Edit` with `DocumentPolicy::delete` check and scoped composite `documentable_type` + `documentable_id` filtering against cross-morph deletion (#65).
- **2026-08-04 15:42:00 +08:00** · **Chan** (`@xxch4nnn`) — Unauthorized roles receive HTTP 403 on gated routes and document downloads (Encoder blocked from audit logs / admin create+edit) (#52).

### Changed
- **2026-08-05 13:38:00 +08:00** · **Chan** (`@xxch4nnn`) — Update `database/migrations/2026_07_20_061543_create_documents_table.php` schema definition to use `documents` table name, polymorphic `documentable_type`/`documentable_id` columns with compound index, timestamps, and soft deletes.
- **2026-08-06 15:20:00 +08:00** · **Chan** (`@xxch4nnn`) — `Notifications/Index` component refactored to query real unread `AuditLog` records instead of hardcoded session mocks (#65).
- **2026-08-06 15:20:00 +08:00** · **Chan** (`@xxch4nnn`) — Livewire pagination theme configured to `bootstrap` in `config/livewire.php` (#65).
- **2026-08-06 15:20:00 +08:00** · **Chan** (`@xxch4nnn`) — `Notifications/Index` component refactored to query real unread `AuditLog` records instead of hardcoded session mocks (#65).
- **2026-08-06 15:20:00 +08:00** · **Chan** (`@xxch4nnn`) — Livewire pagination theme configured to `bootstrap` in `config/livewire.php` (#65).
- **2026-08-05 00:30:00 +08:00** · **Chan** (`@xxch4nnn`) — `AGENTS.md` / `CONTRIBUTING.md`: migrated Bible doc ID, Dependabot Paths A/B/C, CODEOWNER hold-release, Windows shell matrix, handoff ownership, changelog examples; re-pin concurrently **10.0.4** in `docs/TECH_STACK_DOCS.md` after #31 smoke.
- **2026-08-05 00:27:19 +08:00** · **Chan** (`@xxch4nnn`) — Bump `concurrently` 9.2.4 → 10.0.4 (Dependabot #31; local smoke Path A/C).
- **2026-08-05 00:13:37 +08:00** · **Chan** (`@xxch4nnn`) — Changelog policy: every `[Unreleased]` bullet must include date-time (+08:00) and user identity.
- **2026-08-04 15:42:00 +08:00** · **Chan** (`@xxch4nnn`) — Roles/permissions matrix expanded with scholar + admin-record CRUD; Encoder view-only for admin records (#52).
- **2026-08-04 01:30:00 +08:00** · **Chan** (`@xxch4nnn`) — File type seeder expanded to Wakin taxonomy; DatabaseSeeder seeds FileGroup before FileType (#35).
- **2026-08-04 01:30:00 +08:00** · **Chan** (`@xxch4nnn`) — Upload feature tests no longer set removed `file_types.year` (#35).
- **2026-08-04 01:30:00 +08:00** · **Chan** (`@xxch4nnn`) — Backend-to-mother stitch continues after #35; next slices on feature branches from `master`.
- **2026-08-04 01:30:00 +08:00** · **Chan** (`@xxch4nnn`) — Changelog policy enforced in CONTRIBUTING.md with review blocker for behavior-changing PRs.
- **2026-08-04 02:20:00 +08:00** · **Chan** (`@xxch4nnn`) — Active task SoT is checklist + `planning/team_*.csv` (not `TASKS_DETECTED_payload.md`).

### Removed
- **2026-08-06 15:20:00 +08:00** · **Chan** (`@xxch4nnn`) — Removed empty Volt stub `resources/views/components/scholars/files/⚡edit.blade.php` and disabled mock `scholars.files.edit` route (#65).
- **2026-08-06 15:20:00 +08:00** · **Chan** (`@xxch4nnn`) — Eliminated placeholder fallback byte generation and `auth()->id() ?? 1` fallbacks in `AddFile` and `Scholars/Edit` (#65).
- **2026-08-06 15:20:00 +08:00** · **Chan** (`@xxch4nnn`) — Removed invalid `FileType::where('is_available')` and `year` query constraints (#65).
- **2026-08-04 01:30:00 +08:00** · **Chan** (`@xxch4nnn`) — Unused `file_types.year` column (metadata carries year where needed) (#35).
- **2026-08-04 01:30:00 +08:00** · **Chan** (`@xxch4nnn`) — DomPDF targeted for removal as part of stitch (do not reintroduce).
- **2026-08-04 02:20:00 +08:00** · **Chan** (`@xxch4nnn`) — `TASKS_DETECTED_payload.md` retired from standup/reporting/Bible sync; archived reference only (#46 / #39).

### Fixed
- **2026-08-06 15:20:00 +08:00** · **Chan** (`@xxch4nnn`) — Enforced strict `Scholar::findOrFail` in `Scholars/Edit` mount to 404 instead of falling back to Wakin mock profile (#65).
- **2026-08-08 13:50:00 +08:00** · **Chan** (`@xxch4nnn`) — Removed mock scholar list injection from `Scholars/Index`; empty DB shows empty groups (#65).
- **2026-08-08 13:50:00 +08:00** · **Chan** (`@xxch4nnn`) — `Scholars/Edit` staged save uses manifest **or** temp categories (not both) to prevent duplicate documents (#65).
- **2026-08-04 01:30:00 +08:00** · **Chan** (`@xxch4nnn`) — Test alignment for taxonomy / FileType without `year` (#35).

---

## How to update (required)

When your PR changes **behavior, schema, seeders, public UI, or CI**:

1. Add a bullet under the correct `[Unreleased]` section (`Added` / `Changed` / `Deprecated` / `Removed` / `Fixed` / `Security`).  
2. Prefix with **date-time** (`YYYY-MM-DD HH:mm:ss +08:00`) and **user** (`Name` + `@github` and/or git identity).  
3. Prefer user/impact wording (“Scholars upload validates metadata_template”) over file lists.  
4. Link task/PR id when known (`BE-03`, `#NN`).  
5. Agents must **also** append `planning/AGENTIC_CHANGELOG.md` with Date, Time, User, Actor (if agent), Repo@branch, Action, Commit/PR, Summary, Linked.

PRs that omit date-time, user, or an overdue changelog update should be requested to amend before squash-merge.
