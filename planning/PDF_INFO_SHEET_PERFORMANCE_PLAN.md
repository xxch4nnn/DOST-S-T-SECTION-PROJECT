# PDF Information Sheet — Performance Plan

> **Status:** Landed baseline fix shipped 2026-12-14. The four optimisations in §5 are **documented only — not implemented**, and are owned by `@WakenMac` to build himself (same approach used for the export jobs / broadcast / backend logic work).
> **Owner:** Waks (`@WakenMac`) · **Reviewer:** Chan (`@xxch4nnn`)
> **Surface:** `Scholar::generateInfoSheetStream()`, `Scholar::buildScholarZip()`, `Scholar::downloadSelectedScholarsDocuments()`, `resources/views/pdfs/temporary-info-sheet.blade.php`
> **Last updated:** 2026-12-14 23:31:20 +08:00

---

## 1. Hard constraints

These were fixed before the investigation and still apply to §5:

| # | Constraint |
|---|---|
| C1 | The generated PDF **must never be persisted to disk** — not as a stored artifact, not as a query source, not as a cache. |
| C2 | A single Information Sheet render **must stay under 500 ms**. |
| C3 | No PDF-stamper approach (**FPDI**, **AcroForm**, overlay/stamping) unless it independently clears C1 and C2. |
| C4 | The Blade template stays the single source of truth for the sheet's layout (singular view/print and bulk ZIP must not diverge). |

`storage/fonts` writes are exempt from C1: that is DomPDF's shared font-metric cache, not generated document data.

---

## 2. Measured baseline

Measured on this workstation — Windows, WAMP PHP 8.3.6, CLI, bootstrapped Laravel app, template rendered against an in-memory `Scholar` (no DB), `hrtime()` around `Pdf::…->output()`, `memory_reset_peak_usage()` per iteration. Production Linux/AWS should be faster.

### 2.1 Headline

| Metric | Before (2026-12-14 AM) | After (landed) | Improvement |
|---|---|---|---|
| Render latency | **1787 ms** | **101.6 ms** avg (86.8 min / 161.2 max) | ~17.6× |
| Peak RAM per render | **51.6 MB** | **11.1 MB** | ~4.6× |
| PDF size | 169,623 B | 19,880 B | ~8.5× |
| 30-scholar bulk export | **40 s+** | **under 7 s** | ~6× |

### 2.2 What each factor costs (isolation runs)

| Variant | Latency | PDF size | Peak delta |
|---|---|---|---|
| Blade render only | 3.7 ms | — | — |
| Full render, current code | 1787 ms | 169,623 B | +51.6 MB |
| Same, `<img>` removed | 51 ms | 7,846 B | +3.4 MB |
| Same logo at 1875², **RGB (alpha stripped)** | 265 ms | 28,346 B | +46.9 MB |
| Same logo at 128², **RGBA** | 68 ms | 9,382 B | +3.4 MB |
| Same logo at 128², **RGB** | 55 ms | 8,892 B | +3.4 MB |
| Small logo, but `DejaVu Sans` kept | 220 ms | **1,277,683 B** | +8.5 MB |
| 12 sheets, one render + split | 603 ms (~50 ms/page) | — | — |
| Reused `Dompdf` instance × 10 | 51 ms/scholar | — | +4.9 MB |
| Fresh wrapper × 10 | 60 ms/scholar | — | +8.3 MB |

---

## 3. Root cause (what was actually slow)

The intuition going in was “DomPDF is expensive and we re-initialise it per scholar.” The measurements disprove that framing:

1. **~97 % of the cost was one image.** The Blade `@php` block read `public/DostSEILogo.svg` (223 KB) and regex-extracted an embedded **1875×1875 RGBA PNG** data URI, inlining it into every render. Because the PNG carries an alpha channel, DomPDF routes it through `Cpdf::addImagePngAlpha()` — a GD decode of ~14 MB, an alpha-mask split into two temp PNGs, and a full-resolution re-encode — **per scholar**. Alpha removal alone (1875² RGB) recovered 1787 → 265 ms; size reduction recovered the rest.
2. **~150 ms and a 1.28 MB PDF came from the font.** `'DejaVu Sans'` sat first in the `font-family` stack, so DomPDF parsed the TTF, embedded it and subset it. Core fonts (Helvetica family) need no parsing, embedding or subsetting.
3. **Instance re-initialisation was never the problem.** A fresh `Dompdf` costs ~9 ms (60 → 51 ms/scholar when reused). The 40–50 MB was image decoding, paid over and over because it sat inside the per-scholar loop.

Corollary worth keeping: CSS-level micro-tuning is a dead end here. Removing `letter-spacing`, the `*` universal selector and the `@media print` block changed latency by **0 ms** (47.6 → 47.7) and was deliberately left alone.

---

## 4. What already shipped (2026-12-14)

| Change | Detail |
|---|---|
| Logo asset | New `public/DostSEILogo.png` — 256×256, 11,554 B, 8-bit RGBA. |
| Logo reference | `<img>` now points at `public_path('DostSEILogo.png')` (absolute filesystem path, resolved inside DomPDF's `chroot`) instead of an inline base64 data URI. |
| Font stack | `'Helvetica Neue', Helvetica, Arial, sans-serif` — first resolvable family is the core font, so nothing is embedded. |
| Template | No layout change; the sheet renders identically. Web views keep using the SVG, untouched. |

**Encoding safety note:** the core font uses WinAnsi/cp1252. Every special character in the sheet (em dash, bullet, curly quotes, `ñ`/`é`) is inside that range, so output is unchanged. A name containing a glyph **outside** cp1252 would need the DéjàVu fallback described in §5.5 — currently **not implemented**, and the only latent regression risk from this change.

---

## 5. Deferred work — the four optimisations

Not implemented. Each entry gives the evidence, the direction, the expected effect and the acceptance criteria; the implementation is the owner's.

Current residual is arithmetic: a real 30-scholar batch at ~7 s ≈ **230 ms/scholar**, of which ~102 ms is the render. So roughly **~130 ms/scholar of non-PDF overhead** remains, and the four items below account for most of it. Unlike the render, these get *worse* as `document_versions` grows.

### 5.1 Grouped-document query runs per scholar, over the whole table

| | |
|---|---|
| **Where** | `Scholar::getScholarSelectedGroupedDocumentsForDownloading()`, called once per scholar inside `downloadSelectedScholarsDocuments()` (and `downloadAllScholarsDocuments()`). |
| **Evidence** | The `WITH RankedVersions AS (…)` CTE has **no predicate** — it computes `ROW_NUMBER() OVER (PARTITION BY document_uuid …)` across every row in `document_versions`, and only the outer query narrows to `documentable_id = ?`. SQL engines cannot push that predicate into a windowed CTE, so it is a full scan + sort **per scholar**. `getAvailableFileTypes()` avoids this by using `IN (…)`, which is why it never showed up in profiling. |
| **Direction** | Fetch grouped documents for the whole selection in **one** statement — narrow the CTE itself to the selected scholar set (join `documents` inside the CTE, or filter on the id list), then group the flat result by scholar in PHP and index it by scholar id for the loop. |
| **Expected** | ~60–100 ms/scholar recovered on a populated DB; scales with table size rather than flat. |
| **Accept** | One grouped-document query per export regardless of scholar count (assert via query log), identical per-scholar arrays, ZIP contents unchanged. |

### 5.2 `withExists` parity in the selected-scholars path

| | |
|---|---|
| **Where** | `Scholar::downloadSelectedScholarsDocuments()` vs `Scholar::downloadAllScholarsDocuments()`. |
| **Evidence** | The plural `downloadAllScholarsDocuments()` eager-loads `withExists(['documents as has_uploaded_info_sheet' => …])`; the selected path does not. So `hasUploadedInfoSheet()` falls through to a live `FileType` lookup **plus** an `exists()` query **per scholar** — two extra round-trips each. |
| **Direction** | Bring the selected path up to parity with the existing `withExists` eager load, and resolve the `'Information Sheet'` file-type id once per export (memoise it rather than re-querying). |
| **Expected** | ~10–20 ms/scholar recovered; removes 2 × N queries. |
| **Accept** | Zero `FileType` queries inside the loop; `has_uploaded_info_sheet` honoured from the eager load; scholars with a real uploaded Information Sheet still skip the temporary PDF. |

### 5.3 Every document file is stat'ed twice

| | |
|---|---|
| **Where** | `buildScholarZip()` / `countExportableFiles()` + the copy loop in both bulk methods. |
| **Evidence** | `countExportableFiles()` calls `Storage::disk('local')->exists()` for every file, then the copy loop calls it again for the same files. Each `Storage::exists()` costs 2–3 stats through Flysystem path normalisation, and on Windows/WAMP a stat is not free. |
| **Direction** | Resolve existence **once** (a single `file_exists()` on the absolute path is one stat) and memoise it — either as a key on the grouped-document rows or as a local path→bool map shared by the count pass and the copy pass. |
| **Expected** | ~20–40 ms per 30-scholar batch; grows linearly with file count. |
| **Accept** | Each file stat'ed at most once per export; missing files still skipped silently; ZIP manifest identical. |

### 5.4 One synchronous Reverb request per scholar

| | |
|---|---|
| **Where** | `ScholarExportProgressUpdated::dispatch(...)` inside both bulk loops. |
| **Evidence** | The event implements `ShouldBroadcastNow`, i.e. a **synchronous HTTP POST** to Reverb at dispatch time. It is dispatched once per scholar, not on percent change. 500 scholars = 500 HTTP round-trips, all blocking the export. |
| **Direction** | Emit only when the integer percent actually changes (bounded to ≤101 events for any export), or every N scholars. Keep the final `ready` broadcast exactly as-is — the signed-URL holder owns it. `buildScholarZip()` already dedupes by percent; the two bulk loops don't. |
| **Expected** | ~5–15 ms/scholar recovered; caps broadcast volume instead of scaling with N. |
| **Accept** | Progress bar still reaches every visible integer step; ≥1 event per export; no regression in the `ready`/`failed` contract; total events ≤ ~101 regardless of scholar count. |

### 5.5 Not part of the four (optional)

- Unicode fallback for the core font: detect characters outside cp1252 in the rendered HTML and fall back to the DéjàVu path for that scholar only. Cheap guard (~1 ms) against the §4 encoding risk; the slow path is still well under C2.
- Micro-hygiene: `$currentFile` in `downloadSelectedScholarsDocuments()` is incremented twice and never read — dead code. `json_decode(json_encode($rows))` can be a simple array cast, and `flatten(1)->count()` can be a `sum()` over groups.

---

## 6. Rejected alternatives (decision log)

Recorded so this is not re-litigated. All rejected against C1–C4 and the §2 numbers.

| Option | Verdict | Why |
|---|---|---|
| Fix asset pipeline first | **Adopt** | 96 % of available gain, zero new dependencies, no architecture change. |
| Core font + cp1252 guard | **Adopt** | 220 → ~55 ms, 1.28 MB → 8.9 KB. |
| Reuse one `Dompdf` across the ZIP loop | **Optional** | Measured ~9 ms/scholar. `Dompdf` exposes no documented full reset, so state bleed between scholars must be proven out before adopting. Low priority at 102 ms. |
| Batch render (one HTML, N pages) + in-memory page split via FPDI | **Reject** | Only ~20 % amortisation (50 ms/page vs 55 ms standalone) because DomPDF has almost no fixed per-document cost; costs a new dependency and a “every sheet is exactly one page” invariant that long addresses can break — and it drags in the splitter library C3 discourages. |
| TCPDF / FPDF programmatic layout | **Hold** | ~15–30 ms/doc and ~2–4 MB, genuinely fastest PHP-only route, but duplicates the sheet layout and breaks C4 (two sources of truth, preview ≠ export). Escape hatch only if C2 is ever breached again. |
| Headless Chromium (Browsershot), Gotenberg, wkhtmltopdf | **Reject** | Warm Chrome ≈ 80–250 ms/page at 150 MB+ RSS, plus a Node sidecar or Docker service; wkhtmltopdf is unmaintained; Gotenberg is an infra component. All are **slower or far heavier** than the fixed DomPDF at 102 ms. |
| mPDF | **Reject** | Heavier and slower than DomPDF for this workload. |
| FPDI / AcroForm / flat-template stamping | **Reject** | Excluded by C3, and structurally wrong: ~25 variable fields whose values wrap into fixed-width cells (school + campus, course, home address, region). Stamping needs hand-measured coordinates and a re-implemented line-wrapper, and breaks whenever a value grows. Only sane for a fixed form with single-line fields. |
| Pre-generate at write time / cache PDFs | **Reject** | Theoretically ideal — killed by C1. |
| Parallelise across queue workers (chunked ZIPs) | **Reject** | Merging partial archives is complex; unnecessary once a sheet renders in ~102 ms (500 scholars ≈ 50 s of PDF work on one worker). |

---

## 7. Open decisions

1. **DomPDF is now load-bearing, and that contradicts a locked decision.** `planning/STITCH_IMPLEMENTATION_PLAN.md` Q8 records **“Drop DomPDF entirely”** and `planning/FINAL_SETTLED_IMPLEMENTATION_PLAN.md` states the scaffolding is “completely eliminated … no DomPDF”. Meanwhile `composer.json` ships `barryvdh/laravel-dompdf` and the entire temporary Information Sheet path — singular view, bulk ZIP, child docs — depends on it, newly tuned. The 2026-08-04 changelog line (“do not reintroduce”) is also contradicted. **Needs an explicit product call** (Chan / PM), not an agent assumption. Options: (a) formally supersede Q8 and keep DomPDF, (b) scope the jsPDF client-side route for this sheet too, which reopens C4 because the server still has to produce the bulk ZIP unattended.
2. **Logo alpha.** The shipped asset is still RGBA. Flattening alpha onto white is visually identical on this sheet (it sits on a white header) and removes the remaining `addImagePngAlpha()` path — measured as 68 → 55 ms at 128². Worth a look if the last few ms matter; not worth it otherwise.
3. **C2 headroom.** At ~102 ms the sheet holds C2 with ~5× margin on Windows dev. If the render ever creeps past ~250 ms, revisit §6 row 4 (TCPDF) rather than re-tuning CSS.

---

## 8. How to re-measure

Methodology only — keep it repeatable so regressions surface immediately:

1. Bootstrap the app in a CLI script (no HTTP, no Livewire), render the template against an in-memory `Scholar` with all nine relations set so `loadMissing()` never touches the DB. Isolates render cost from query cost.
2. Warm once (discard the first iteration) so the blade cache and font cache are not counted.
3. Per iteration: `gc_collect_cycles()`, `memory_reset_peak_usage()`, snapshot `memory_get_usage()`, time `output()` with `hrtime()`, then record the peak delta — not process peak, or the first run poisons every average.
4. Take ≥6 iterations, report avg / min / max plus the PDF byte length.
5. Measure the DB side separately by instrumenting the query count per export, since §5.1–5.3 are invisible to a render benchmark.

---

## 9. Verification checklist (for §5)

- [ ] Query count per export is constant, not linear in scholar count.
- [ ] 30-scholar batch under 4 s; 100-scholar batch under 12 s (targets, measured the same way as §2).
- [ ] Rendered sheet is byte-comparable to today's aside from metadata/timestamps.
- [ ] ZIP manifest identical: `{year}/{last}_{first}/` + `.json` + `.txt` + `documents/{Type}/{file}` + `Information_Sheet/*.pdf`.
- [ ] Scholars with an uploaded Information Sheet still receive **no** temporary PDF.
- [ ] Progress bar reaches 100 and the signed-URL `ready` event still fires exactly once.
- [ ] Real name containing non-cp1252 characters renders (or §5.5 fallback is in place).
- [ ] `CHANGELOG.md` `[Unreleased]` and this file updated in the same turn as any §5 change.
