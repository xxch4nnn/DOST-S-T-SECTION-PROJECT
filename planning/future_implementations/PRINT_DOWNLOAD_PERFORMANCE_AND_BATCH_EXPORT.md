# Future Implementation — Batch Export & Print Performance (RAM / Info Sheets)

> **Status:** Deferred — out of scope for current bare-bones milestone.
> **Owner:** Waks (`@WakenMac`)
> **Created:** 2026-12-18
> **Surfaces:** `app/Livewire/Scholars/Index.php`, `app/Models/Scholar.php`, `app/Jobs/BuildScholarExportZip.php`, `app/Http/Controllers/DocumentController.php`, `resources/js/scholars/batch-export.js`
> **Related:** `planning/PDF_INFO_SHEET_PERFORMANCE_PLAN.md` (constraint **C1**: generated PDF must never be persisted to disk)

---

## 1. Context

System runs locally (Laravel 13, Livewire 4, MySQL, database queue/session/cache, Reverb).
Test dataset: **50,000 scholars**, of which only **~200** own uploaded scholarly documents; the
rest rely on the generated temporary Information Sheet.

Bulk operations on the Scholars page:

- **Download** → `BuildScholarExportZip` queued job → ZIP built on disk server-side → streamed to browser.
- **Print** → `getBatchScholarFiles()` returns stream URLs → browser fetches each file sequentially,
  rasterizes PDF pages via PDF.js → canvas → JPEG data URL, adds them to a jsPDF document, then prints
  the merged Blob through a hidden iframe.

---

## 2. Measured timings (Waks, local laptop)

### Single scholar

| Operation | Time |
|---|---|
| Download — Information Sheet | 1.26 s |
| Download — 7 scholar documents (no info sheet) | 1.79 s |
| Download — all documents | 1.79 s |
| Print — Information Sheet | 1.59 s |
| Print — 7 scholar documents | 5.13 s |
| Print — all documents | 5.52 s |

### Bulk Information Sheet only

| Scholars | Download | Print | RAM observation |
|---|---|---|---|
| 46 | 10.15 s | 20.99 s | print: 73% → 78% |
| 100 | 20.05 s | 44.55 s | — |
| 501 | 70.64 s | 236.23 s | print: 78% → 84% |

### Derived marginal cost

| Operation | ~Per scholar | Notes |
|---|---|---|
| Download | 0.13–0.20 s | fixed overhead ~1.3 s per run |
| Print | 0.43–0.48 s | print ≈ 3.3–3.7× download |

- Download 501 ≈ 501 × ~0.14 s → **server-side DomPDF generation, one scholar at a time, single queue worker**.
- Print 501 ≈ **~70 s server regeneration + ~166 s browser work** (sequential fetches, PDF.js, canvas, jsPDF).
- Scaling is **linear** with a heavy per-scholar constant; not a RAM ceiling at 501.
- At 50,000: server ≈ 2 hours of single-core DomPDF; browser rasterization would need tens of GB of
  heap (impossible on any laptop).

---

## 3. Key findings

### 3.1 RAM growth in Print is NOT the browser HTTP cache
- `DocumentController::viewFile()` already sends
  `Cache-Control: private, no-store, no-cache, must-revalidate`, `Pragma: no-cache`, `Expires: 0`
  on both 200 and 304. The print fetch also uses `fetch(url, { cache: 'no-store' })`.
- `Scholar::streamInfoSheet()` sends `no-store` and no ETag at all.
- The ETag / `If-None-Match` 304 branch in `viewFile()` is effectively contradictory under `no-store`
  — decide later: either allow private viewer caching (keep ETag) or drop ETag and stay strict `no-store`.
- Real print memory is **in-memory JS data**: `arrayBuffer` → PDF.js document → canvas (A4 @ scale 2.0
  ≈ 8 MB RGBA transient) → JPEG data URL (~0.3–0.8 MB per page) → jsPDF pages → final Blob (second copy).
  The iframe's blob URL is only revoked on the next print.
- Download stays flat because the ZIP is built on disk server-side and streamed to disk.

### 3.2 Server-side bottlenecks (apply at 50k scale)
1. DomPDF info sheet regenerated on demand for every view/print/export; no caching (by design per C1).
2. Single serial queue worker (`composer dev` → `queue:listen`, database queue) — 501 × ~0.14 s.
3. Print is not a job: browser loops `await fetch` sequentially; each request boots Laravel, reads
   DB session, authenticates, queries, runs DomPDF. `PHP_CLI_SERVER_WORKERS=4` doesn't help a
   sequential client loop.
4. Whole-set materialization: `downloadSelectedScholarsDocuments()` / `downloadAllScholarsDocuments()`
   load all selected scholars with 8–9 eager relations + `withExists` + all grouped documents into
   memory before looping; job sets `memory_limit = 512M`. Fine at 501; OOM risk at 50k.
5. Redundant CTE queries: `getAvailableFileTypes()` runs in `downloadScholars()` and again in
   `writeAudit()`; same window CTE pattern repeats in print path.
6. Info-sheet-only export also generates and zips `.json` + `.txt` profile per scholar.
7. Minor: ~97 Reverb progress broadcasts per export; all services (PHP server, queue, Reverb, Vite,
   MySQL, browser) compete on one laptop.

---

## 4. Mixed-orientation PDFs (portrait + landscape in one file)

Current jsPDF path handles mixed orientation because every page is rasterized into an image and each
jsPDF page is created with `orientation = width > height ? 'landscape' : 'portrait'`. This works, but
it is the root cause of the memory/size inflation.

### Option 1 — Server-side merged PDF (recommended long-term)
- Copy source pages into one output PDF page-tree (e.g. qpdf/Ghostscript/FPDI-style merge).
- **Mixed orientation preserved per page** via original MediaBox/CropBox and `/Rotate`.
- Text stays vector and selectable; output stays small; client RAM near zero.
- Non-A4 source pages retain their original size (no A4 normalization unless a render step is added).
- Watch for encrypted PDFs, forms/annotations/signatures.
- Merge is fast (ms/file); info-sheet DomPDF generation remains the server cost unless rendered as one
  multi-page document.

### Option 2 — Client-side lossless merge (pdf-lib) + chunking
- Replace PDF.js rasterization + jsPDF with `pdf-lib` page copying.
- **Mixed orientation preserved natively** (page dictionaries including MediaBox and `/Rotate` copied).
- ~10–25× lower memory than JPEG rasterization; text stays vector.
- Still fetches every file and holds the entire merged document in browser RAM before Blob →
  chunked/batched printing still required for hundreds/thousands; 50k still infeasible.
- pdf-lib does not support encrypted PDFs; complex/malformed PDFs may fail; consider Web Worker.
- Any A4-normalization requirement removes its advantage (would require rasterization).

### Comparison

| | Current (PDF.js + jsPDF) | Option 1 (server merge) | Option 2 (pdf-lib client merge) |
|---|---|---|---|
| Mixed orientation | Yes (by rasterizing) | Yes (native page metadata) | Yes (native page metadata) |
| Text quality | Rasterized | Vector | Vector |
| Memory per page | ~0.3–0.8 MB JPEG + canvas | Server-side/disk; client ~1 stream | ~original file size |
| Browser RAM ceiling | ~hundreds of pages | None (single PDF) | Still entire doc in RAM |
| Server work | DomPDF only | DomPDF + merge | DomPDF only |
| Complexity | Existing | Highest (tooling on host) | Medium |

---

## 5. Decisions

- **Now:** no bulk performance rewrite, no backend refactor, no server-side merge, no chunked print.
- **Generate on demand only:** do NOT cache/pre-generate temporary info sheet PDFs on disk
  (50,000 × 20 KB ≈ 1 GB; also aligns with C1 in `PDF_INFO_SHEET_PERFORMANCE_PLAN.md`).
  If caching is ever revisited, add a generate-on-missing fallback.
- **Download-first UX (future, small change):** when the export modal is in Print mode and multiple
  scholars are selected, show a warning near the hint/suggestion sign that printing many files
  compiles in the browser, takes longer, and uses more RAM; recommend Download for large selections.
- **Print architecture decision deferred** until optimization milestone; evaluate Option 1 vs Option 2
  with mixed-orientation test files (portrait + landscape + rotated pages).

---

## 6. Future work checklist (when picked up)

- [ ] Add Print-mode multi-select warning in `batch-export.js` / `index.blade.php` modal.
- [ ] Decide ETag policy for `DocumentController::viewFile()`.
- [ ] Build mixed-orientation fixture PDFs (portrait, landscape, mixed, rotated) for comparison tests.
- [ ] Prototype Option 1 vs Option 2 on 46 / 100 / 501 info-sheet batches; measure time and peak RAM.
- [ ] If moving to bulk: chunked/lazyById processing in export job, column projection, dedupe
      `getAvailableFileTypes`, skip JSON/TXT for info-sheet-only exports.
- [ ] Decide whether to normalize page sizes to A4 or preserve originals.
- [ ] Add memory/time budget checks and progress UI for long operations.
