# AGENTIC_CHANGELOG.md

Purpose: record every meaningful repo push/pull, audit, and handoff artifact event on mother and related repos so decisions are traceable to actual artifacts/commits.

## Format

Required fields on every entry (newest first under the day heading):

```
- **Date:** YYYY-MM-DD
- **Time:** HH:mm:ss +08:00
- **User:** Display name (`@github` and/or `git:name <email>`) — human accountable for the change
- **Actor:** Chan | Wakin | Rui | Miguel | Hermes | AGY | Antigravity | Composer | Dependabot (who/what executed the work)
- **Repo:** `org/repo` @ `branch`
- **Action:** commit | pull | push | PR merged | audit | docs update | …
- **Commit/PR:** sha, PR URL, or N/A
- **Summary:** one line
- **Linked:** planning/code artifact path(s)
```

Timezone default: **Asia/Manila (+08:00)**. Do not omit Time or User.

## 2026-12-28

- **Date:** 2026-12-28
- **Time:** 23:45:00 +08:00
- **User:** Waks (`@WakenMac`)
- **Actor:** OpenCode / Waks
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `feat/be-56-document-scholar-observers`
- **Action:** refactor (typed per-file-type document metadata) + regression fixes
- **Commit/PR:** N/A (local working tree)
- **Summary:** Replaced `file_types.metadata_template`/`documents.metadata` JSON with 17 nullable per-file-type metadata tables and `App\Models\DocumentMetadata\*` models keyed by `document_version_id`, plus `FileTypeMetadataService` (registry, schemas, validation, save/load/delete/replace per version, guards). Updated create migrations (nullable `file_type_class`, `documents.date_received`, `document_versions.file_type_id` index, `folders` admin fields/UUID/soft deletes), models/observers (`FileType`, `Folder`, `Document`, `DocumentVersion`), policies, `DocumentController`, routes for `Folder` ownership/UUID keys, and seeders (`FileTypeSeeder`, `DocumentSeeder`, `DummyFileSeeder`, `DocumentFixtureSeeder`). Refactored Scholar Files Add/Edit and admin-records flows to typed metadata schemas; removed `/api/metadata-options/{foreign_key}`; admin dashboard search now queries `Folder` and drawer dispatch accepts UUIDs. Also restored `HealthController` + `/health`, fixed duplicate `/audit-logs` route and Encoder permissions, fixed double-hashing in `DatabaseSeeder`/`UserSeeder`, made search LIKE escaping SQLite-portable (`ESCAPE '!'`), added `contact_number`/`email_address` to `AddFile`, fixed `Scholars\Edit` submit JS (`$wire.save()`), updated stale tests/fixtures, and added `tests/Feature/DocumentMetadataTest.php`. Verified: `php artisan test` 94 passed (451 assertions) on SQLite; fresh `migrate:fresh --seed` succeeds; `pint` applied to new/touched files.
- **Linked:** `app/Services/Documents/FileTypeMetadataService.php`, `app/Models/DocumentMetadata/`, `database/migrations/2026_12_28_000001..000017_create_*_metadata_table.php`, `app/Models/Folder.php`, `app/Livewire/AddFile.php`, `app/Livewire/Scholars/Files/{Add,Edit}.php`, `app/Livewire/AdminRecords/`, `resources/views/livewire/dashboard/file-search.blade.php`, `resources/js/file-search/index.js`, `app/Http/Controllers/HealthController.php`, `tests/Feature/DocumentMetadataTest.php`, `CHANGELOG.md`

- **Date:** 2026-12-28
- **Time:** 23:23:00 +08:00
- **User:** Waks (`@WakenMac`)
- **Actor:** OpenCode / Waks
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `feat/be-56-document-scholar-observers`
- **Action:** batch export resilience (single-scholar drawer Reverb fallback)
- **Commit/PR:** N/A (local working tree)
- **Summary:** Centralized persist-then-broadcast in `ScholarExportStatus::notify()` and routed the batch job, assembler progress, and single-scholar drawer through it. `resources/views/livewire/dashboard/scholar-drawer.blade.php`: `downloadScholar()` now records `processing`/`ready`/`failed` status and exposes `#[Renderless] getExportStatus()`; download JS no longer blocks on `Echo.private(...).subscribed()` (non-blocking subscribe + `.error()` fallback), adds the quiet 5s watchdog → 2.5s status polling race with idempotent `settleExport()` (3-miss missing, 16-min ceiling), clears timers/channel, and triggers the signed download from Echo, polling, or the awaited Livewire response. Changed drawer `loadScholar()` SQL comment `#` → `--` for SQLite portability. Extended `tests/Feature/BatchExportStatusTest.php` with drawer download while Reverb is down and drawer status user-scoping tests; test fixture made independent of the in-progress documents metadata column refactor.
- **Linked:** `resources/views/livewire/dashboard/scholar-drawer.blade.php`, `app/Services/Scholar/ScholarExportStatus.php`, `app/Jobs/BuildScholarExportZip.php`, `app/Services/Scholar/ScholarZipAssembler.php`, `tests/Feature/BatchExportStatusTest.php`, `CHANGELOG.md`

- **Date:** 2026-12-28
- **Time:** 23:07:27 +08:00
- **User:** Waks (`@WakenMac`)
- **Actor:** OpenCode / Waks
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `feat/be-56-document-scholar-observers`
- **Action:** batch export resilience (Reverb/queue edge cases)
- **Commit/PR:** N/A (local working tree)
- **Summary:** Added `ScholarExportStatus` cache record (`scholar-export:{userId}:{exportId}`, 30-min TTL) written before broadcasts by `Index::downloadScholars()` (`queued`/`failed`, atomic `reserve()` replaces the old 1-hour lock), `BuildScholarExportZip` (`processing`/`ready` with signed URL/`failed`), and `ScholarZipAssembler::reportExportProgress()`; added `#[Renderless] Index::getExportStatus()` + `data.js::getExportStatus()`. `BuildScholarExportZip` normalizes `exportId` in the constructor (fixes temp-path mismatch), makes `failed()` storage cleanup non-fatal, and persists status even when Reverb throws. `batch-export.js` `handleDownload()` decouples queueing from Echo (short/non-blocking subscribe, listener + `.error()`), adds a quiet watchdog (5s silence → 2.5s polling race, idempotent `settle()`), 3-miss `missing` failure, 60s queued-stall message, 16-min timeout, and timer/channel cleanup on settle/destroy. `DocumentController` batch export streaming uses `ob_flush()` instead of ending caller buffers. Added `tests/Feature/BatchExportStatusTest.php` (5 tests, all passing with sqlite); `npm run build` green; `pint --test` clean on touched files; full suite still has pre-existing unrelated failures (82 tests: 61 pass, 4 fail, 17 errors).
- **Linked:** `app/Services/Scholar/ScholarExportStatus.php`, `app/Jobs/BuildScholarExportZip.php`, `app/Services/Scholar/ScholarZipAssembler.php`, `app/Livewire/Scholars/Index.php`, `app/Http/Controllers/DocumentController.php`, `resources/js/scholars/batch-export.js`, `resources/js/scholars/data.js`, `tests/Feature/BatchExportStatusTest.php`, `CHANGELOG.md`

- **Date:** 2026-12-28
- **Time:** 21:58:15 +08:00
- **User:** Waks (`@WakenMac`)
- **Actor:** OpenCode / Waks
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `feat/be-56-document-scholar-observers`
- **Action:** bug fix (Scholars Directory boot after login)
- **Commit/PR:** N/A (local working tree)
- **Summary:** Diagnosed why Scholars Directory year folders were not queried/rendered on the first page after login: `layouts/guest.blade.php` omitted `@livewireStyles`/`@livewireScriptConfig`, so Livewire auto-injected a classic `livewire.js` alongside the Vite ESM copy and the extra Alpine initialized the post-login `wire:navigate` DOM before the ESM `component.init` hook could boot `ScholarsPage`. Added the missing directives to the guest layout and an idempotency guard (`component.el.__scholarsPage`) in `resources/js/app.js`.
- **Linked:** `resources/views/layouts/guest.blade.php`, `resources/js/app.js`, `CHANGELOG.md`

## 2026-12-21

- **Date:** 2026-12-21
- **Time:** 12:38:03 +08:00
- **User:** Waks (`@WakenMac`)
- **Actor:** OpenCode / Waks
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `feat/be-56-document-scholar-observers`
- **Action:** UI update (administrative files index)
- **Commit/PR:** N/A (local working tree)
- **Summary:** Rebuilt the administrative-records index shell around the Scholars header/search pattern: permission-gated Add Administrative File CTA, global overview search vs category-scoped detail search, optimistic loading bar for search/category requests, and a shared empty state. Removed select-all, year checkboxes, batch toolbar, selected-card styling, and hardcoded sample cards; kept category navigation, year accordion, and card drawer clicks. Blade/SCSS only; no Livewire changes. Verified `php artisan view:cache` and `npm run build`; targeted route test still has pre-existing failures unrelated to this UI.
- **Linked:** `resources/views/livewire/admin-records/index.blade.php`, `resources/css/components/_admin-files.scss`, `CHANGELOG.md`

- **Date:** 2026-12-21
- **Time:** 11:47:00 +08:00
- **User:** Waks (`@WakenMac`)
- **Actor:** OpenCode / Waks
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `feat/be-56-document-scholar-observers`
- **Action:** code refactor (Scholar model decomposition)
- **Commit/PR:** N/A (local working tree)
- **Summary:** Extracted `Scholar` model methods into `App\Services\Scholar\{InfoSheetService, DocumentQueryService, ScholarProfileService, ScholarZipAssembler}` and `App\Actions\Scholar\{BuildSingleScholarZipAction, BuildBatchScholarZipAction, DeleteScholarAction, DeleteScholarsAction}`; migrated callers in `Scholars\Index`, `scholar-drawer` Volt blade, `BuildScholarExportZip` job, and `DocumentController`; deleted 4 dead methods; left `Scholar` with config, 12 relationships, `getFullName`, `getSchoolAndCampus`. Added `tests/Feature/ScholarRefactorTest.php` (9 passing characterization tests; pre-existing suite failures/errors unchanged).
- **Linked:** `app/Models/Scholar.php`, `app/Services/Scholar/`, `app/Actions/Scholar/`, `app/Livewire/Scholars/Index.php`, `resources/views/livewire/dashboard/scholar-drawer.blade.php`, `app/Jobs/BuildScholarExportZip.php`, `app/Http/Controllers/DocumentController.php`, `tests/Feature/ScholarRefactorTest.php`, `CHANGELOG.md`, `C:\Users\Waks\.opencode\plan\scholar-refactor-tracking.md`

- **Date:** 2026-12-21
- **Time:** 11:22:00 +08:00
- **User:** Waks (`@WakenMac`)
- **Actor:** OpenCode / Waks
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `feat/be-56-document-scholar-observers`
- **Action:** migrations (PostgreSQL index performance)
- **Commit/PR:** N/A (local working tree)
- **Summary:** Added three additive index migrations (PG FK indexes, composite/sort indexes, PG-only concurrent partial indexes) each with `down()`; fixed `documents` morph index, added missing `documents.latest_version_id` column + FK, and fixed `folders.user_id` FK typo / redundant `id` index. Phase 3 (search/metadata indexes) skipped.
- **Linked:** `database/migrations/2026_12_21_111800_add_foreign_key_indexes.php`, `database/migrations/2026_12_21_111900_add_composite_performance_indexes.php`, `database/migrations/2026_12_21_112000_add_partial_performance_indexes.php`, `database/migrations/2026_12_21_104249_update_documents_table.php`, `database/migrations/2026_07_20_061543_create_documents_table.php`, `database/migrations/2026_08_03_051526_create_folders_table.php`, `CHANGELOG.md`

## 2026-12-18

- **Date:** 2026-12-18
- **Time:** 15:07:47 +08:00
- **User:** Waks (`@WakenMac`)
- **Actor:** OpenCode / Waks
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `feat/be-56-document-scholar-observers`
- **Action:** code refactor (client-side rendering)
- **Commit/PR:** N/A (local working tree)
- **Summary:** Refactored the dashboard file-search into a static Blade shell + lazily loaded ES modules (`resources/js/file-search/{index,data,render}.js`); `with()` no longer queries, `$query`/`wire:model` removed so `index.js` owns the input debounce, `data.js` adds a `FileSearchSource` enum and `_guarded()` stale guard, `render.js` stamps `data-result-type` on rows, and the component adds `toCardPayload()`, `scholarsCacheKey()`, cached `searchInScholars()` (6 min), experimental uncached `searchInScholarsFull()`, and the `searchInAdministrativeRecords()` stub.
- **Linked:** `resources/views/livewire/dashboard/file-search.blade.php`, `resources/js/file-search/index.js`, `resources/js/file-search/data.js`, `resources/js/file-search/render.js`, `resources/js/app.js`, `resources/css/components/_file-search.scss`, `tests/Feature/DashboardFileSearchTest.php`, `CHANGELOG.md`

- **Date:** 2026-12-18
- **Time:** 14:43:32 +08:00
- **User:** Waks (`@WakenMac`)
- **Actor:** OpenCode / Waks
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `feat/be-56-document-scholar-observers`
- **Action:** docs update (future implementation tracking)
- **Commit/PR:** N/A (local working tree)
- **Summary:** Recorded batch export/print performance investigation (501-scholar timings, RAM/JS-heap breakdown, cache clarification, mixed-orientation PDF options) and deferred decisions in future_implementations.
- **Linked:** `planning/future_implementations/PRINT_DOWNLOAD_PERFORMANCE_AND_BATCH_EXPORT.md`, `planning/PDF_INFO_SHEET_PERFORMANCE_PLAN.md`

## 2026-09-04

- **Date:** 2026-09-04
- **Time:** 14:27:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Antigravity / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** feat / ui updates
- **Commit/PR:** N/A (local working tree)
- **Summary:** Installed sweetalert2 via npm. Created global Livewire listener `swal:confirm` in `app.js` using Bootstrap 5 themes. Redesigned "Add Scholar" button in `scholars.index` to DOST-Main Blue with rounded pills.
- **Linked:** `resources/js/app.js`, `resources/views/livewire/scholars/index.blade.php`, `CHANGELOG.md`

## 2026-08-28

- **Date:** 2026-08-28
- **Time:** 00:08:30 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Antigravity / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** fix
- **Commit/PR:** N/A (local working tree)
- **Summary:** Removed leftover `dd($this)` in `Edit.php` and sanitized empty string form inputs to `null` before model update, resolving `SQLSTATE[22007]` date format error on `clearance_date`. Added Eloquent date cast for `clearance_date` in `Scholar.php`.
- **Linked:** `app/Livewire/Scholars/Edit.php`, `app/Models/Scholar.php`, `CHANGELOG.md`

## 2026-08-25

- **Date:** 2026-08-25
- **Time:** 22:16:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Antigravity / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** fix
- **Commit/PR:** N/A (local working tree)
- **Summary:** Updated `file-search.blade.php` Alpine `x-show` and `:class` directives to use `$wire.query.trim() !== ''` so dropdown menu reacts dynamically on client-side state updates.
- **Linked:** `resources/views/livewire/dashboard/file-search.blade.php`, `CHANGELOG.md`

- **Date:** 2026-08-25
- **Time:** 22:05:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Antigravity / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** fix
- **Commit/PR:** N/A (local working tree)
- **Summary:** Added `middle_name` key to `searchResults` array mapping in `file-search.blade.php` to prevent `Undefined array key "middle_name"` error during Livewire search rendering.
- **Linked:** `resources/views/livewire/dashboard/file-search.blade.php`, `CHANGELOG.md`

## 2026-08-28

- **Date:** 2026-08-28
- **Time:** 16:22:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Antigravity / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** AIOps integration & PR validation suite
- **Commit/PR:** N/A (working branch)
- **Summary:** Implemented `validate-edit-pr` prompt contract and template, PR diff validation engine, 8-case golden evaluation suite, evaluation runner, inference endpoints, and reviewer summary.
- **Linked:** `ai/PROMPTS/validate-edit-pr/`, `scripts/validate_pr_diff.py`, `scripts/run_eval.py`, `inference-service/app/main.py`, `planning/REVIEWER_SUMMARY.md`

## 2026-08-10

- **Date:** 2026-08-10
- **Time:** 22:18:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Antigravity / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** fix
- **Commit/PR:** N/A (local working tree)
- **Summary:** Fixed PHP TypeError in `App\Livewire\Scholars\Files\Edit`: removed typed `$file_types` property expectation mismatch and called `->get()` to set `$fileTypes` collection.
- **Linked:** `app/Livewire/Scholars/Files/Edit.php`, `CHANGELOG.md`
## 2026-08-13

- **Date:** 2026-08-13
- **Time:** 23:52:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Composer / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** PR merged (triage turn 2)
- **Commit/PR:** #86 → `3372db8` (closes #93)
- **Summary:** Squash-merged dashboard recent-searches UI after rebase onto post-#81 master; review blockers cleared; #92 not pulled. Next turn: #94 Dependabot Path A.
- **Linked:** `planning/HANDOFF_GITHUB_ISSUES.md`, `resources/views/livewire/dashboard/file-search.blade.php`

- **Date:** 2026-08-13
- **Time:** 23:55:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Composer / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `feat/dashboard-search-recent-ui`
- **Action:** issue resolve + PR update (#93 / #86)
- **Commit/PR:** #86 (rebased onto post-#81 master; review blockers fixed)
- **Summary:** Rebased #86 (skipped duplicate #81 commit); emptied mock recentSearches; Alpine `--has-dropdown` via `@js`; wired recent rows to selectScholar; clear history label; DashboardFileSearchTest coverage. Did not pull #92.
- **Linked:** `resources/views/livewire/dashboard/file-search.blade.php`, `tests/Feature/DashboardFileSearchTest.php`, `planning/HANDOFF_GITHUB_ISSUES.md`

- **Date:** 2026-08-13
- **Time:** 23:40:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Composer / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** PR merged + docs update (triage turn 1)
- **Commit/PR:** #81 → `534fd3d` (closes #22); docs for #93–#96 queue
- **Summary:** Squash-merged layout PR #81. Flagged #92 file overlap with #93/#86 on `file-search.blade.php` plus pre-rename ScholarshipProgram* debt — do not merge #92/#87/#68. Next turn: #93 rebase/fix #86.
- **Linked:** `planning/HANDOFF_GITHUB_ISSUES.md`, `planning/AGENTIC_CHANGELOG.md`

- **Date:** 2026-08-13
- **Time:** 16:11:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Composer / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** audit + issue filing + PR reviews
- **Commit/PR:** reviews on #81 (approve) / #92 (request changes); issues #93–#96
- **Summary:** Triaged 9 open PRs; approved #81; requested changes on #92; filed Path A–D tracking issues #93 (UI #86), #94 (Dependabot + TECH_STACK), #95 (slim BE delta), #96 (PR hygiene); cross-linked #22/#56/#58/#85.
- **Linked:** `planning/HANDOFF_GITHUB_ISSUES.md`

---

## 2026-08-12

- **Date:** 2026-08-12
- **Time:** 11:15:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Antigravity / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `style/22-cleanup-inline-styles`
- **Action:** code refactor + docs update
- **Commit/PR:** #81
- **Summary:** Fixed layout feedback: single scroll container (`.main-canvas` hidden, `<main>` scrolls), reverted background shift (`#f4f6fa`), extracted layout inlines to utility classes.
- **Linked:** `resources/css/_utilities.scss`, `resources/css/components/_sidebar.scss`, `resources/views/layouts/app.blade.php`, `resources/views/layouts/guest.blade.php`, `CHANGELOG.md`

---

## 2026-08-10

- **Date:** 2026-08-10
- **Time:** 15:05:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Antigravity / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `feat/dashboard-search-recent-ui`
- **Action:** UI refactor + Handoff Issue
- **Commit/PR:** pending
- **Summary:** Refactored Dashboard search UI to eliminate flex-shrink jumping, added Recent Searches mocked UI, added Alpine.js animations, and filed backend handoff Issue 11.
- **Linked:** `resources/views/livewire/dashboard/file-search.blade.php`, `resources/css/components/_file-search.scss`, `planning/HANDOFF_GITHUB_ISSUES.md`, `CHANGELOG.md`

- **Date:** 2026-08-10
- **Time:** 03:01:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Chan / Antigravity
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** docs update — CHAN_ACK decisions + UUID RFC
- **Commit/PR:** N/A (local working tree)
- **Summary:** Chan ACK'd Wakin Q02=B, Q05=B, Q07=C. Created UUID documents RFC (`docs/db/DOCUMENTS_UUID_RFC.md`). Folders RFC marked decided/parked. Answers lock fully unblocked for thin slice PRs.
- **Linked:** `docs/db/DOCUMENTS_UUID_RFC.md`, `planning/RFC_Q05_FOLDERS_AS_DOCUMENTABLE.md`, `planning/WAKIN_Q01_Q16_ANSWERS_LOCK_2026-08-10.md`, `CHANGELOG.md`

---

## 2026-08-08

- **Date:** 2026-08-08
- **Time:** 16:56:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Composer / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** docs update + script
- **Commit/PR:** N/A (local working tree)
- **Summary:** Added EC2 single-box staging sandbox runbook and host deploy script; cross-linked from AGENTS and AWS production prompt (sandbox ≠ Decision Gate prod).
- **Linked:** `planning/AWS_STAGING_EC2_RUNBOOK.md`, `scripts/deploy-staging.sh`, `AGENTS.md`, `planning/AWS_PRODUCTION_DEPLOYMENT_PROMPT.md`, `CHANGELOG.md`

---

## 2026-08-10

- **Date:** 2026-08-10
- **Time:** 22:18:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Antigravity / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** fix
- **Commit/PR:** N/A (local working tree)
- **Summary:** Fixed PHP TypeError in `App\Livewire\Scholars\Files\Edit`: removed typed `$file_types` property expectation mismatch and called `->get()` to set `$fileTypes` collection.
- **Linked:** `app/Livewire/Scholars/Files/Edit.php`, `CHANGELOG.md`

- **Date:** 2026-08-10
- **Time:** 03:01:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Chan / Antigravity
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** docs update — CHAN_ACK decisions + UUID RFC
- **Commit/PR:** N/A (local working tree)
- **Summary:** Chan ACK'd Wakin Q02=B, Q05=B, Q07=C. Created UUID documents RFC (`docs/db/DOCUMENTS_UUID_RFC.md`). Folders RFC marked decided/parked. Answers lock fully unblocked for thin slice PRs.
- **Linked:** `docs/db/DOCUMENTS_UUID_RFC.md`, `planning/RFC_Q05_FOLDERS_AS_DOCUMENTABLE.md`, `planning/WAKIN_Q01_Q16_ANSWERS_LOCK_2026-08-10.md`, `CHANGELOG.md`

---

## 2026-08-08

- **Date:** 2026-08-08
- **Time:** 16:56:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Composer / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** docs update + script
- **Commit/PR:** N/A (local working tree)
- **Summary:** Added EC2 single-box staging sandbox runbook and host deploy script; cross-linked from AGENTS and AWS production prompt (sandbox ≠ Decision Gate prod).
- **Linked:** `planning/AWS_STAGING_EC2_RUNBOOK.md`, `scripts/deploy-staging.sh`, `AGENTS.md`, `planning/AWS_PRODUCTION_DEPLOYMENT_PROMPT.md`, `CHANGELOG.md`

---

## 2026-08-06

- **Date:** 2026-08-06
- **Time:** 15:20:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Antigravity / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `feat/fe-08-upload-files-and-document-viewer`
- **Action:** code refactor + tests + docs update
- **Commit/PR:** #65 review resolution
- **Summary:** Resolved all CODEOWNER review blockers for PR#65: gated notifications route with permission, eliminated fake mock notifications with real AuditLog queries, fixed document deletion authorization and cross-morph security, purged placeholder byte generation and attribution fallbacks, added DocumentVersion tracking, configured Bootstrap pagination, and cleaned up Volt stubs.
- **Linked:** `routes/web.php`, `database/seeders/RolesAndPermissionsSeeder.php`, `app/Livewire/Notifications/Index.php`, `app/Livewire/AddFile.php`, `app/Livewire/Scholars/Edit.php`, `app/Livewire/Scholars/Files/Edit.php`, `config/livewire.php`, `resources/views/livewire/layout/sidebar.blade.php`, `tests/Feature/NotificationsTest.php`, `tests/Feature/EditScholarTest.php`, `CHANGELOG.md`

- **Date:** 2026-08-06
- **Time:** 01:45:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Composer / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `docs/pr65-review-and-wakin-adoption`
- **Action:** docs update + PR review
- **Commit/PR:** #65 request-changes; docs PR pending
- **Summary:** Independent review of Rui PR #65; cross-check vs PR65_REVIEW summary (additional High blockers: placeholder bytes, delete auth, mocks, FileType year, no versions/metadata); wrote Wakin Q1–Q12 side-by-side adoption guide.
- **Linked:** `planning/PR65_REVIEW_2026-08-06.md`, `planning/WAKIN_Q12_VS_IMPLEMENTATION_2026-08-06.md`

---

## 2026-08-05

- **Date:** 2026-08-05
- **Time:** 13:38:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Antigravity / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** schema update
- **Commit/PR:** N/A
- **Summary:** Updated `create_documents_table.php` schema to use `documents` table, polymorphic `documentable_type`/`documentable_id` columns with compound index, timestamps, and soft deletes.
- **Linked:** `database/migrations/2026_07_20_061543_create_documents_table.php`

- **Date:** 2026-08-05
- **Time:** 12:24:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Antigravity / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** fix
- **Commit/PR:** N/A
- **Summary:** Set `overflow: hidden` on `.doc-viewer-canvas` and removed fixed min-height constraints so the outer modal container scrollbar is hidden and only the rendered document viewer scrollbar is visible.
- **Linked:** `resources/css/components/_document-viewer.scss`, `resources/views/livewire/dashboard/document-viewer.blade.php`

- **Date:** 2026-08-05
- **Time:** 12:10:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Antigravity / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** fix
- **Commit/PR:** N/A
- **Summary:** Added missing closing `</div>` tag for `.doc-thumbnail-card` inside `@foreach` loop in `resources/views/livewire/dashboard/scholar-drawer.blade.php` to restore horizontal flex card layout.
- **Linked:** `resources/views/livewire/dashboard/scholar-drawer.blade.php`

- **Date:** 2026-08-05
- **Time:** 12:00:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Antigravity / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** fix
- **Commit/PR:** N/A
- **Summary:** Replaced inline JS string interpolation in dropzone elements with data-cat-id dataset lookups (`this.dataset.catId`) to fix Blade / JS linter `',' expected` syntax errors.
- **Linked:** `resources/views/livewire/add-file.blade.php`

- **Date:** 2026-08-05
- **Time:** 11:57:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Antigravity / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** fix
- **Commit/PR:** N/A
- **Summary:** Updated UserSeeder, DatabaseSeeder, and RolesAndPermissionsSeeder to assign Super Admin / Admin roles and executed seeders for local DB.
- **Linked:** `database/seeders/UserSeeder.php`, `database/seeders/DatabaseSeeder.php`, `database/seeders/RolesAndPermissionsSeeder.php`


- **Date:** 2026-08-05
- **Time:** 11:42:25 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Antigravity / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** fix
- **Commit/PR:** N/A
- **Summary:** Replaced `@this` with `$wire` in JavaScript blocks inside Blade views to resolve IDE "Decorators are not valid here" parser errors.
- **Linked:** `resources/views/livewire/add-file.blade.php`, `resources/views/livewire/scholars/edit.blade.php`, `resources/views/livewire/scholars/files/edit.blade.php`


- **Date:** 2026-08-05
- **Time:** 00:40:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Composer / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `chore/ci-staging-smoke-and-aws-prompt`
- **Action:** docs update + CI
- **Commit/PR:** pending
- **Summary:** Path 3 sequenced: AWS prompt as design SoT; CI synthetic-smoke + ProductionSmokeTest; gated deploy.yml; AGENTS deploy note. No AWS provision.
- **Linked:** `planning/AWS_PRODUCTION_DEPLOYMENT_PROMPT.md`, `.github/workflows/test.yml`, `.github/workflows/deploy.yml`, `tests/Feature/ProductionSmokeTest.php`

- **Date:** 2026-08-05
- **Time:** 00:30:00 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Composer / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `chore/agents-improvements-and-concurrently`
- **Action:** docs update + PR merged
- **Commit/PR:** #31 → `fdba7d8` (concurrently); #63 → `f196abe`
- **Summary:** Smoke Path A/C for concurrently 10 (build/dev clean; pail/pcntl Windows note); admin-merged #31; updated Bible pointer, Dependabot/CODEOWNER policy, shell matrix, handoff ownership, changelog examples; re-pinned TECH_STACK_DOCS concurrently 10.0.4.
- **Linked:** `AGENTS.md`, `CONTRIBUTING.md`, `docs/TECH_STACK_DOCS.md`, `CHANGELOG.md`

- **Date:** 2026-08-05
- **Time:** 00:13:37 +08:00
- **User:** Chan (`@xxch4nnn` / `xxch4nnn <johned623@gmail.com>`)
- **Actor:** Composer
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `chore/changelog-datetime-user`
- **Action:** docs update
- **Commit/PR:** #62 → `89920fd`
- **Summary:** Required date-time + user on root CHANGELOG bullets and AGENTIC entries; backfilled Unreleased bullets with Chan identity.
- **Linked:** `CHANGELOG.md`, `CONTRIBUTING.md`, `AGENTS.md`

- **Date:** 2026-08-05
- **Time:** 00:11:40 +08:00
- **User:** Chan (`@xxch4nnn`)
- **Actor:** Composer
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** PR merged
- **Commit/PR:** #61 → `56e80a2`
- **Summary:** Added `docs/TECH_STACK_DOCS.md` with lockfile-pinned official doc URLs and always-on Cursor rule; wired into AGENTS.md + CONTRIBUTING.md + README.
- **Linked:** `docs/TECH_STACK_DOCS.md`, `.cursor/rules/tech-stack-docs.mdc`

## 2026-08-04

- **Date:** 2026-08-04 (late)
- **Actor:** Composer / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** PR merged + issues filed
- **Commit/PR:** #53; issues #54–#59; Dependabot #47–#51 merged; #31 held
- **Summary:** Docs PR merged; stitch backlog issues opened for PR-D/E/F, DomPDF, db-integration, offline handlers.
- **Linked:** `planning/HANDOFF_GITHUB_ISSUES.md`, `planning/exports/stitch_backlog_issues_2026-08-04.txt`
## 2026-08-04

- **Date:** 2026-08-04 (late)
- **Actor:** Composer / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `chore/docs-and-stitch-backlog`
- **Action:** docs update + PR review + new issues
- **Commit/PR:** pending
- **Summary:** Committed tech spec/user manual/Bible Keeper prompt/DTR notes; Dependabot review (merge #47–#51, hold #31); filed stitch backlog issues PR-D/E/F + DomPDF + db-integration remediation.
- **Linked:** `planning/PR_REVIEW_OPEN_2026-08-04_late.md`, `docs/technical_specification.md`, `docs/user_manual.md`

- **Date:** 2026-08-04
- **Actor:** Composer / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `feat/be-spatie-gates-and-offline-queue`
- **Action:** port + tests
- **Commit/PR:** #52 → `a870290`
- **Summary:** Chan-scoped Spatie route gates (#36), document download authorize (#37), offline_queue scaffold (#38). Confirmed FS-07 policies never reached master (stuck on fe-08-fullstack-hardening); ported + aligned to expanded permission matrix. Verified 403 for Encoder on audit-logs/admin create.
- **Linked:** `routes/web.php`, `app/Policies/*`, `planning/SPATIE_ROLES_BASELINE.md`

- **Date:** 2026-08-04
- **Actor:** Composer / Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `chore/handoff-and-be-02-fixtures`
- **Action:** docs update + port + issues filed
- **Commit/PR:** #46 → `5e6cf5d`
- **Summary:** Published handoff pack; filed GH #36–#45; retired payload SoT; added `database/sample_pdfs` + `SamplePdfFixture`/`DocumentFixtureSeeder` (PR-B); phpunit 34/34 evidence in `planning/exports/phpunit_2026-08-04.txt`; scheduled sync 2026-08-06 10:00.
- **Linked:** `planning/HANDOFF_GUIDE.md`, `planning/HANDOFF_GITHUB_ISSUES.md`, `planning/HANDOFF_COVERAGE_MATRIX.md`, `planning/exports/`

- **Date:** 2026-08-04
- **Actor:** Chan / Hermes
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** audit + docs update
- **Commit/PR:** N/A (local audit → this branch)
- **Summary:** Completed Project Bible vs implementation audit. Split handoff into Chan-scoped guide and issue-tracked work for Wakin, Rui, Miguel. Retired `TASKS_DETECTED_payload.md` from active workflows; checklist + CSV task lists are now the source of truth.
- **Linked:** `planning/HANDOFF_GUIDE.md`, `planning/HANDOFF_GITHUB_ISSUES.md`, `planning/HANDOFF_COVERAGE_MATRIX.md`

- **Date:** 2026-08-04
- **Actor:** Composer
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** PR merged
- **Commit/PR:** #35 → `bc75495`
- **Summary:** Squash-merged stitch PR-A/C (taxonomy + changelogs). Dependabot #29/#30/#32/#33/#34 merged; #31 concurrently held.
- **Linked:** `planning/STITCH_IMPLEMENTATION_PLAN.md`

---

## 2026-07-29

- **Date:** 2026-07-29
- **Actor:** Antigravity
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT`
- **Action:** plan reconciliation & final settlement
- **Commit:** N/A (Plan settlement)
- **Summary:** Reconciled `IMPLEMENTATION_PLAN_HERMES.md` and `IMPLEMENTATION_PLAN_AGY.md` section by section. Produced canonical `FINAL_SETTLED_IMPLEMENTATION_PLAN.md` enforcing 5 hard constraints (`documents` + `document_versions` canonical, drop `files` table, drop DomPDF, keep 3-way duplicate modal, versioned save on every write).
- **Linked:** `planning/FINAL_SETTLED_IMPLEMENTATION_PLAN.md`, `planning/IMPLEMENTATION_PLAN_HERMES.md`, `planning/IMPLEMENTATION_PLAN_AGY.md`

---

## 2026-07-29

- **Date:** 2026-07-29
- **Actor:** AGY
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` & `_backend_scratch/wakin`
- **Action:** backend-to-mother stitch investigation & planning
- **Commit:** N/A
- **Summary:** Executed `AGY_HANDOFF_BACKEND_STITCH.md`. Verified non-shallow Wakin clone, audited schema diffs between Wakin lab and Mother repo, produced canonical `IMPLEMENTATION_PLAN_AGY.md` with 7 PR slices.
- **Linked:** `planning/AGY_HANDOFF_BACKEND_STITCH.md`, `planning/IMPLEMENTATION_PLAN_AGY.md`, `planning/_backend_stitch_components.md`

---

## 2026-07-29

- **Date:** 2026-07-29
- **Actor:** Chan
- **Repo:** `WakenMac/DOST-RXI-OJT_SQL-Files` @ `main`
- **Action:** recheck/pin baseline
- **Commit:** `b3510d9`
- **Summary:** Pinned Wakin baseline before AGY re-investigation per handoff.
- **Linked:** `_backend_scratch/wakin/`

---

## 2026-07-28

- **Date:** 2026-07-28
- **Actor:** Chan
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** local clone investigation
- **Commit:** N/A
- **Summary:** Backend-to-Mother Stitch review pack sent to Wakin.
- **Linked:** `planning/project_bible_v02_extracted.md`

## 2026-08-19
- **Date:** 2026-08-19
- **Time:** 13:54:00 +08:00
- **User:** Palab (@palab)
- **Actor:** Antigravity / Palab
- **Repo:** xxch4nnn/DOST-S-T-SECTION-PROJECT @ eat/be-56-document-scholar-observers
- **Action:** Code edit
- **Commit/PR:** #92
- **Summary:** Added Alpine listener for document-updated event and session flash support in notification-toast to support Waken's backend DocumentObserver.
- **Linked:** 
esources/views/components/notification-toast.blade.php, CHANGELOG.md


## 2026-12-14
- **Date:** 2026-12-14
- **Time:** 20:01:14 +08:00
- **User:** Waks
- **Actor:** OpenCode (DeepSeek V4.1 Flash)
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** tooling install + investigation (Graphify knowledge graph)
- **Commit/PR:** N/A (local, uncommitted)
- **Summary:** Installed graphify 0.9.130 via `uv tool install graphifyy` (system Python 3.15 cannot build tree-sitter wheels; uv ships CPython 3.12). Built a code-only AST knowledge graph scoped to `app`, `resources`, `routes`, `config`, `database`: 166 files, 855 nodes, 1,389 edges, 102 labelled communities. Excluded `database/sample_pdfs` (29 PDFs, ~4.4M words of fixture data) and `resources/fonts`. Zero LLM tokens. Added `/graphify-out/` to `.gitignore`.
- **Linked:** `graphify-out/GRAPH_REPORT.md`, `graphify-out/graph.html`, `.gitignore`

## 2026-12-14
- **Date:** 2026-12-14
- **Time:** 22:09:11 +08:00
- **User:** Waks
- **Actor:** OpenCode (DeepSeek V4.1 Flash)
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `master`
- **Action:** refactor (single-scholar ZIP export)
- **Commit/PR:** N/A (local, uncommitted)
- **Summary:** Refactored `Scholar::downloadAllScholarDocuments()` / `Scholar::downloadSelectedScholarDocuments()` to require an explicit `int $userId` instead of reading `Auth::id()` inside `buildScholarZip()` (queue-safe, matches the plural batch path). Extracted `filterGroupedDocumentsForExport()`, `countExportableFiles()`, `exportProgressPercent()`, `normalizeStringList()` and a guarded `reportExportProgress()`; removed the model's trailing `ready` broadcast (the URL holder owns it) and moved it into `scholar-drawer.blade.php::downloadScholar()` alongside the signed URL. Also fixed a division-by-zero on empty selections, memoised `hasUploadedInfoSheet()`, and deleted its dead `loadMissing()->withExists()` chain. Smoke-tested against the local MySQL data set: 19/19 assertions passed (percent maths, ZIP contents, UUID narrowing, information-only export, empty-selection guard, full export).
- **Linked:** `app/Models/Scholar.php`, `resources/views/livewire/dashboard/scholar-drawer.blade.php`, `CHANGELOG.md`

## 2026-12-14
- **Date:** 2026-12-14
- **Time:** 23:31:20 +08:00
- **User:** Waks (`@WakenMac`)
- **Actor:** OpenCode (DeepSeek V4.1 Flash) — analysis/measurement; Waks — implementation
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `feat/be-56-document-scholar-observers`
- **Action:** perf investigation + docs update (no code authored by agent)
- **Commit/PR:** N/A (local, staged working tree)
- **Summary:** Profiled `Scholar::generateInfoSheetStream()` because bulk ZIP exports were reporting 1 s+ latency and 40–50 MB RAM per scholar. Measured the real template on WAMP PHP 8.3: **1787 ms / 51.6 MB peak / 169 KB** per sheet, against a 3.7 ms Blade render — so the cost was neither Blade nor DomPDF engine setup (fresh `Dompdf` construction measured ≈ 9 ms). Failure localised to the 1875×1875 **RGBA** PNG data URI inlined by the Blade `@php` block from `public/DostSEILogo.svg`: the alpha channel forces `Cpdf::addImagePngAlpha()` (GD decode of ~14 MB + alpha-mask split + re-encode) on every render; stripping only the image gave ~51 ms, and a same-size RGB (alpha-free) variant gave 265 ms, confirming the alpha path as the dominant term. Second term was `'DejaVu Sans'` first in the font stack (TTF parse/embed/subset: 220 ms and a 1.28 MB PDF vs ~55 ms / 8.9 KB with a core font). Evaluated and rejected: batch multi-page render + in-memory split (measured ~50 ms/page marginal, only ~20 % amortisation for a new dependency), TCPDF/FPDF hand-layout, Browsershot/warm Chromium, Gotenberg, wkhtmltopdf, mPDF, and FPDI/AcroForm stamping. Landed outcome (by Waks): 256×256 / 11.5 KB `public/DostSEILogo.png` referenced via `public_path()` + core-font stack — re-measured at **101.6 ms avg / 11.1 MB peak / 19,880 B**, and a real 30-scholar batch went 40 s+ → under 7 s. Wrote `planning/PDF_INFO_SHEET_PERFORMANCE_PLAN.md` recording the baselines, the four deliberately-deferred optimisations (no implementation), the rejected-alternative decision log, and the unresolved DomPDF-vs-stitch-Q8 conflict.
- **Linked:** `CHANGELOG.md`, `planning/PDF_INFO_SHEET_PERFORMANCE_PLAN.md`, `resources/views/pdfs/temporary-info-sheet.blade.php`, `public/DostSEILogo.png`, `app/Models/Scholar.php`

## 2026-12-15
- **Date:** 2026-12-15
- **Time:** 10:00:00 +08:00
- **User:** Waks (`@WakenMac`)
- **Actor:** OpenCode (DeepSeek V4.1 Flash)
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `feat/be-56-document-scholar-observers`
- **Action:** seeder expansion (fixtures for filtering/pagination work)
- **Commit/PR:** N/A (local, uncommitted)
- **Summary:** Rewrote `DummyScholarSeeder` as deterministic programmatic generation of 150 dummy scholars (fixed `mt_srand` seed): full PSGC chain per scholar (barangay -> municipality -> province -> region) covering all 17 regions, 82 provinces and 149 cities; award years 2000-2026 guaranteed once per year then weighted toward recent batches; scholarship/program pairs weighted RA 7687 > Merit > RA 10612 (J- SPAS prefix); all 12 schools, 5 courses and both clearance statuses; generated names checked against the `unique_scholar_name` index and existing rows, contact numbers and SPAS numbers kept unique. Added `DummyFileSeeder` attaching Certificate of Registration + Certificate of Grades to every scholar (dummy and real) from `database_path('sample_pdfs')`, UUID storage paths and varied semester/year metadata, skipping scholar/type pairs that already have an active document; registered after `DocumentSeeder` in `DatabaseSeeder`. Verified with `migrate:fresh --seed` on a throwaway SQLite DB: 160 scholars / 324 documents, 0 duplicate names/contacts/SPAS, 0 scholars without documents, re-running both seeders twice adds 0 rows; `pint --test` clean.
- **Linked:** `database/seeders/DummyScholarSeeder.php`, `database/seeders/DummyFileSeeder.php`, `database/seeders/DatabaseSeeder.php`, `CHANGELOG.md`

## 2026-12-15
- **Date:** 2026-12-15
- **Time:** 10:12:43 +08:00
- **User:** Waks (`@WakenMac`)
- **Actor:** OpenCode (DeepSeek V4.1 Flash)
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `feat/be-56-document-scholar-observers`
- **Action:** UI change (sticky scholars command strip)
- **Commit/PR:** N/A (local, uncommitted)
- **Summary:** Made `.lockInPlace` sticky in `resources/css/components/_scholars-page.scss` (`position: sticky; top: 0; z-index: 20`) so the scholars page header, Add Scholar button, search field and batch toolbar stay visible while the year folders scroll inside the layout's single `<main>` scroll container. The wrapper became an opaque `#f4f6fa` flex column (same fill as `.main-canvas`) with child margins collapsed into a `1.5rem` gap plus `1.5rem` bottom padding, so folder cards slide underneath rather than showing through the gaps; `z-index: 20` sits below the scholar drawer/document viewer/batch export modal (1040-1090) and above the cards. Deliberately did **not** wrap `.year-folders-stack` in its own scroll container. Verified `stylelint resources/css/components/_scholars-page.scss` clean and `npm run build` green (compiled rule confirmed in `public/build/assets/app-*.css`).
- **Linked:** `resources/css/components/_scholars-page.scss`, `resources/views/livewire/scholars/index.blade.php`, `CHANGELOG.md`

## 2026-12-17
- **Date:** 2026-12-17
- **Time:** 12:05:37 +08:00
- **User:** Waks (`@WakenMac`)
- **Actor:** OpenCode (DeepSeek V4.1 Flash)
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `feat/be-56-document-scholar-observers`
- **Action:** refactor (Scholars Directory client-side rendering restore + backend fixes)
- **Commit/PR:** N/A (local, uncommitted)
- **Summary:** Completed the Scholars Directory client-render refactor. Backend: fixed `Index::scholarQuery()` returning a Builder (was `->get()`), fixed `getScholarsForYear()`/`getAllScholarIds()`/`toCardPayload()` qualification and plain strings, rewrote `deleteScholars()` to pre-resolve affected years and return `{deleted, years}`, normalized `getYearFolders()` payloads, added `#[Renderless] getSelectFilterOptions()` (scholarships, scholarshipTypes, clearanceStatuses, regions, provinces with `region_id`), added `ClearanceStatus::getClearedId()` and `ScholarObserver` `scholars:version` cache bumps. Frontend: replaced the inline Blade script with static shell (`data-user-id`, `#scholarsFoldersLoading`) and four documented ES modules imported by `app.js`: `data.js` (Livewire requests, generation stale-guard, page/year/ID/scroll caches, selection Set), `render.js` (pure DOM builders/states), `index.js` (`ScholarsPage` boot/destroy, named-constant listener registry, `initializePage()`, XOR filter/batch bars, 21-card chunks, one sentinel auto-load then Load more + `loadAllChunks()`, right-click selection, left-click `Livewire.dispatch('open-scholar-drawer')`, delete flow), `batch-export.js` (modal, Echo private channel `scholar-exports.{userId}.{exportId}`, progress, jsPDF/PDF.js print, signed-URL handoff to `index.js` -> `render.js` anchor click). Deleted `resources/js/scholars/cache.js` (merged into `data.js`). CSS: filter bar, loading bar, empty states, load-more footer, selected card, reduced motion, `[hidden]` safety. Verified `npm run build` green; targeted scholar route test returns 200; full test suite has pre-existing unrelated failures; `pint --test` and `lint:css` show existing unrelated style issues.
- **Linked:** `app/Livewire/Scholars/Index.php`, `app/Models/ClearanceStatus.php`, `app/Models/Scholar.php`, `app/Observers/ScholarObserver.php`, `resources/views/livewire/scholars/index.blade.php`, `resources/js/app.js`, `resources/js/scholars/{data,render,index,batch-export}.js`, `resources/css/components/_scholars-page.scss`, `CHANGELOG.md`

## 2026-12-17
- **Date:** 2026-12-17
- **Time:** 12:32:38 +08:00
- **User:** Waks (`@WakenMac`)
- **Actor:** OpenCode (DeepSeek V4.1 Flash)
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `feat/be-56-document-scholar-observers`
- **Action:** refactor (Scholars Directory per-folder sentinel paging + filter bar redesign switch)
- **Commit/PR:** N/A (local, uncommitted)
- **Summary:** Moved scroll-triggered chunk loading from one global `#scholarsLoadSentinel` to per-folder sentinel elements rendered inside each open folder body (`RenderScholars.showFolderSentinel`/`hideFolderSentinel`). `ScholarsPage` now watches folder sentinels with one `IntersectionObserver`, ignores closed folders, never auto-opens folders, and loads page 2+ only for the specific open folder whose sentinel scrolled into view (one auto-load per folder, then "Load more" / "Load all remaining"). Removed the old `loadNextChunk()` ladder, `rearmSentinel()`, `stopObservingSentinel()` and the blade sentinel. Filter selects no longer say "All ..." (`Scholarship Programs`, `Program Types`, `Clearance Statuses`, `Regions`, `Provinces`). Added developer boolean `USE_EQUAL_WIDTH_FILTER_SELECTS = false` in `index.js`; default design 2 renders the filter bar as a nowrap flex row where each `<select>` is measured to its currently selected option (`RenderScholars.fitFilterSelectsToContent`) and capped at 60% of the bar (leaving 1/5 of the bar free on each side) with ellipsis for long region/province names. Setting the boolean to `true` adds `scholar-filter-bar--equal-width` and restores the equal-width 5-column grid (design 1). `npm run build` green; `stylelint resources/css/components/_scholars-page.scss` clean.
- **Linked:** `resources/js/scholars/index.js`, `resources/js/scholars/render.js`, `resources/css/components/_scholars-page.scss`, `resources/views/livewire/scholars/index.blade.php`, `CHANGELOG.md`

## 2026-12-17
- **Date:** 2026-12-17
- **Time:** 15:20:22 +08:00
- **User:** Waks (`@WakenMac`)
- **Actor:** OpenCode (DeepSeek V4.1 Flash)
- **Repo:** `xxch4nnn/DOST-S-T-SECTION-PROJECT` @ `feat/be-56-document-scholar-observers`
- **Action:** seeder expansion (50,000-scholar stress fixture)
- **Commit/PR:** N/A (local, uncommitted)
- **Summary:** Expanded `DummyScholarSeeder` to 50,000 scholars and 150 unique names per male-first/female-first/middle/last pool (verified via reflection: 150 each, unique; ~33.7M full-name combinations). Replaced cursor-based naming (only ~4,500 unique combos at 150 names) with seeded random draws + collision retries; changed inserts to 1,000-row chunks inside one transaction with manual `fts_search_data` and contacts/SPAS idempotency skip (skips existing `spas_no` and `contact_number`, covering older 150-row datasets) + single `scholars:version` bump. Sanitized dummy email local parts. Capped `DummyFileSeeder` to first 200 scholars to avoid 100k PDFs (~15 GB) on full seed; validated on throwaway SQLite via `migrate:fresh --seed` (50,000 dummy / 50,010 total, 0 duplicate names/contacts/SPAS, 17 regions, 82 provinces, 27 years, 0 null fts) and idempotent re-run (0 added, 6.3 s); `pint --test` clean.
- **Linked:** `database/seeders/DummyScholarSeeder.php`, `database/seeders/DummyFileSeeder.php`, `CHANGELOG.md`
