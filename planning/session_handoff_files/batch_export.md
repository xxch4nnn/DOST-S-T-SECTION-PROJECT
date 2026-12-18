# Objective

- Finish polishing DOSTorage V1's client-rendered Scholars Directory: optimize PDF rendering and PDF/ZIP print/download generation, prevent streamed PDF/ZIP bytes/chunks from being stored in browser cache or temp storage, and remove all spatie/laravel-web-tinker effects.
Requirements
- Goal A: Investigate why rendering a PDF file takes ~200–400 ms versus the former frontend-only scholar rendering.
- Goal B: Investigate why generating a PDF or ZIP for print/download is slow.
- Goal C: Stream PDF/ZIP downloads without retaining bytes/chunks in browser cache/temp storage; mass downloads previously used up to ~5 GB RAM for a 180-scholar ZIP (~2 docs each) and ~2 GB browser cache.
- Goal D: Remove the production/dev security hazard from installing spatie/laravel-web-tinker.
- Avoid ambiguity; pause and ask questions rather than gu

# DecisionsDecisions

- Goal D resolved: spatie/laravel-web-tinker removed; stale public/vendor/web-tinker + public/vendor deleted; routes/console.php restored to inspire-only; package discovery caches regenerated; composer validate passed.
- Goal B optimization: Replaced per-scholar CTE/N+1 export queries with one bulk Scholar::getGroupedDocumentsForScholars() CTE query; chunked by 5,000 scholar IDs and casts rows directly to arrays. Export loops use grouped results plus single is_file() checks per file.
- Goal B progress throttling: Scholar ZIP progress events only broadcast when the integer percent changes, starting at 3%.
- Goal C server headers: DocumentController::noStoreHeaders() sends Cache-Control: private, no-store, no-cache, must-revalidate, Pragma: no-cache, Expires: 0, and X-Content-Type-Options: nosniff; viewFile()/download() use ->setPrivate() because Symfony BinaryFileResponse defaults to public. Scholar::streamInfoSheet()/downloadInfoSheet() use content-length, 64 KB chunked flushing, and no-store headers. Batch ZIP exports gained Pragma, Expires, and nosniff alongside existing no-store; streaming remains 1 MB chunks with finally cleanup.
- Goal C browser handling: All export/download fetches use cache: 'no-store'; PDF.js documents/pages are destroyed/cleaned up, canvases zeroed, object URLs revoked, and jsPDF docs nulled after blob output. PDF-page JPEGs now use appendJpegPageToPdf() to avoid a second decode/re-encode.
- Goal A viewer handling: Document viewer fetch uses no-store, artificial 200 ms setTimeout before rendering was removed, previous PDF.js doc instances are destroyed, and image canvases/blob URLs are released after use; PDF page objects are cleaned up.
- Batch file selection semantics: getBatchScholarFiles() now returns all file types when $selectAll=true, appends temporary 'Information Sheet' only when selected/needed, and returns [] when no types are selected unless Select All is active.
- Preserve user edits in resources/js/scholars/index.js (syncSelectionUI() null-cache fix and debug log) and whitespace in temporary-info-sheet.blade.php.
- Did not add backend models/migrations or touch  # Work StateL## Completedork State
Completed
- Earlier Scholars Directory refactor/polish done: filter bar defaults, batch/filter XOR behavior, search clears selection, perPage = 21, per-folder sentinels + single IntersectionObserver, one auto-load per folder + Load more/Load all, label cleanup, content-width filter selects capped at 60%, and cache.js merged into data.js.
- npm run build succeeded (only Vite chunk-size warnings); stylelint previously clean on _scholars-page.scss.
- Goal D cleanup completed and verified; composer.json and routes/console.php were restored with git checkout --, so residual EOF-only diffs are gone.
- Goal B code applied to Scholar.php and Index.php; bulk query parity verified: 20 scholars = 1 query / 20 groups, zero JSON mismatches vs per-scholar results for both unfiltered and filtered queries.
- Batch selection semantics verified: selectAll=true returned all groups (Information Sheet, Amendatory Agreement, Certificate of Grades, Certificate of Registration, Prospectus); filtered selection returned only requested type; empty selection without Select All returned zero files.
- Goal C server/client edits applied across DocumentController.php, Scholar.php, document-viewer.blade.php, batch-export.js, scholar-drawer.blade.php, and files/edit.blade.php.
- Header verification: viewFile() and download() return private no-store headers even after request preparation; streamInfoSheet() returns full headers with Content-Length (~20 KB), body starts %PDF; downloadInfoSheet() returns attachment with no-store cache headers.
- php -l passed for Scholar.php, DocumentController.php, and Index.php.
- Changelogs already updated through earlier work a t## Active12-17 12:32:38 +08:00.
Active
- Need add changelog entries for Goal D and Goal A/B/C work to CHANGELOG.md and planning/AGENTIC_CHANGELOG.md (must include date/time +08:00 and user Waks @WakenMac, actor OpenCode).
- Re-run post-change profiling for bulk export, Info Sheet generation, and viewer/render timings; earlier baseline: 20-scholar per-scholar CTE 398.9 ms/40 queries vs bulk 7.8 ms/1 query; Temp Info Sheet ~542 ms; DomPDF logo RGBA 256 ~672.8 ms vs RGB 256 ~425.4 ms / RGB 128 ~363.9 ms.
- Optional tests not yet added for bulk query parity, selectAll/empty type semantics, or no-store headers.
- Consider RGB/128px PDF logo optimization only a f## Blockedsurement; not implemented.
Blocked
- Goal A's ~200–400 ms wording is still potentially ambiguous: it could refer to viewer open/render, temporary Info Sheet generation, or per-document export processing. Viewer-side optimizations are done; clarify/report which surfa c## Next Moveurements do not settle it.
Next Move

1. Review final diffs for regressions and JS/PHP syntax consistency, especially scholar-drawer.blade.php legacy print/merge path.
2. Run targeted PHPUnit/feature checks or add tests for bulk export parity, getBatchScholarFiles() semantics, and cache headers; note existing unrelated test failures.
3. Re-profile export/Info Sheet timings against baselines and measure actual download/cache behavior where possible; report Goal A/B/C improvements.
4. Decide whether the PDF logo RGB/128px variant is worth adding based on measurements.
5. Append Goal D/A/B/C entries to CHANGELOG.md ([Unreleased]) and planning/AGENTIC_CHANGELOG.md; ensure  # Relevant Filesifacts remain outside repo.
Relevant Files

- app/Models/Scholar.php: bulk grouped-document query, export ZIP loops, Info Sheet streaming/download headers, progress helpers, infoSheetFileTypeId().
- app/Livewire/Scholars/Index.php: downloadScholars(), getBatchScholarFiles() selectAll/filter logic, batch export setup.
- app/Http/Controllers/DocumentController.php: viewFile(), download(), noStoreHeaders(), ETag/no-store handling.
- resources/views/livewire/dashboard/document-viewer.blade.php: PDF.js fetch/render cleanup, no-store browser fetch, canvas/blob resource release.
- resources/js/scholars/batch-export.js: batch fetch/merge/print/download pipeline, JPEG page fast path, cleanup.
- resources/views/livewire/dashboard/scholar-drawer.blade.php: legacy mergeFiles() PDF merge/print/download path.
- resources/views/livewire/scholars/files/edit.blade.php: uploader PDF preview fetch switched to cache: 'no-store'.
- resources/js/scholars/index.js: selection UI and user-preserved syncSelectionUI() fix/debug line.
- resources/js/scholars/data.js: batch export/download/audit JavaScript wrappers.
- resources/views/pdfs/temporary-info-sheet.blade.php: DomPDF Info Sheet template and logo usage.
- public/DostSEILogo.png: 256x256 RGBA logo used by temporary Info Sheet.
- planning/PDF_INFO_SHEET_PERFORMANCE_PLAN.md: baseline and optimization plan/status.
- CHANGELOG.md: root changelog requiring Goal D/A/B/C entries.
- planning/AGENTIC_CHANGELOG.md: agent action log requiring Goal D/A/B/C entries.
- app/Jobs/BuildScholarExportZip.php: que u# Important Context context for progress/download behavior.
Important Context
- Working tree remains dirty/uncommitted on feat/be-56-document-scholar-observers; do not discard unrelated pre-existing edits in ClearanceStatus.php, ScholarObserver.php, seeders, resources/js/scholars/index.js, temporary-info-sheet.blade.php, or earlier Scholars Directory files.
- Current local verification probe counted 50,030 scholars, so older 180-scholar figures may reflect an earlier seeded snapshot; benchmark against the current local DB.
- BinaryFileResponse defaults to public; ->setPrivate() is required to make viewFile()/download responses private, confirmed via prepare($request) header check (must-revalidate, no-cache, no-store, private).
- Targeted test run had pre-existing unrelated failures: missing App\Models\AdministrativeRecord and SQLSTATE metadata_template constraint issues in RoutePermissionGateTest; do not treat them as caused by these edits.
- PHP CLI resolved to Herd PHP 8.5.13; WAMP PHP 8.3.6 path from older notes was absent.
- Temp probe scripts live under C:\Users\Waks\AppData\Local\Temp\opencode\; no repo probe artifacts should remain.
- Reverb/MySQL app environment and uncommitted changes mean no commits/pushes should be assumed.
