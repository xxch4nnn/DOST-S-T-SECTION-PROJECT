<?php

namespace App\Services\Scholar;

use App\Models\FileType;
use App\Models\Scholar;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use ZipArchive;

class InfoSheetService
{
    /**
     * Per-process memo for the "Information Sheet" file type id.
     */
    protected static ?int $infoSheetFileTypeIdMemo = null;

    /**
     * Per-instance memo for hasUploadedInfoSheet(), keyed by the Scholar object.
     */
    private static ?\WeakMap $hasUploadedInfoSheetMemo = null;

    public function infoSheetFileTypeId(): int
    {
        if (self::$infoSheetFileTypeIdMemo !== null) {
            return self::$infoSheetFileTypeIdMemo;
        }

        $id = FileType::where('name', 'Information Sheet')->value('id');

        return self::$infoSheetFileTypeIdMemo = (int) ($id ?? 3);
    }

    public function hasInfoSheet(Scholar $scholar): bool
    {
        return $this->hasUploadedInfoSheet($scholar);
    }

    /**
     * Check whether this scholar already has an active Information Sheet document.
     *
     * Memoised per instance: one ZIP build asks up to three times, and a batch
     * export asks again for every scholar it touches.
     */
    public function hasUploadedInfoSheet(Scholar $scholar): bool
    {
        if (self::$hasUploadedInfoSheetMemo === null) {
            self::$hasUploadedInfoSheetMemo = new \WeakMap;
        }

        if (self::$hasUploadedInfoSheetMemo->offsetExists($scholar)) {
            return self::$hasUploadedInfoSheetMemo[$scholar];
        }

        $attributes = $scholar->getAttributes();

        if (array_key_exists('has_uploaded_info_sheet', $attributes)) {
            return self::$hasUploadedInfoSheetMemo[$scholar] = (bool) $attributes['has_uploaded_info_sheet'];
        }

        $infoSheetTypeId = $this->infoSheetFileTypeId();

        return self::$hasUploadedInfoSheetMemo[$scholar] = $scholar->documents()
            ->whereHas('currentVersion', function ($query) use ($infoSheetTypeId) {
                $query->where('file_type_id', $infoSheetTypeId)
                    ->orWhereHas('fileType', fn ($q) => $q->where('name', 'Information Sheet'));
            })
            ->exists();
    }

    /**
     * Generate and add a temporary Information Sheet PDF to the ZIP when none is uploaded.
     */
    public function appendTemporaryInfoSheetToZip(Scholar $scholar, ZipArchive $zip, string $prefix = ''): void
    {
        if ($this->hasUploadedInfoSheet($scholar)) {
            return;
        }

        $pdfBytes = $this->generateInfoSheetStream($scholar);
        $zip->addFromString(
            $prefix.'documents/Information_Sheet/'.$this->defaultInfoSheetFilename($scholar),
            $pdfBytes
        );
    }

    /**
     * Render the temporary scholar Information Sheet Blade view into raw PDF bytes.
     *
     * @throws \RuntimeException When barryvdh/laravel-dompdf is not installed.
     */
    public function generateInfoSheetStream(Scholar $scholar, string $paper = 'a4', string $orientation = 'portrait'): string
    {
        if (! class_exists(Pdf::class)) {
            throw new \RuntimeException(
                'DomPDF is not installed. Run "composer require barryvdh/laravel-dompdf" to generate PDF info sheets.'
            );
        }

        $scholar->loadMissing([
            'scholarship',
            'scholarshipType',
            'school',
            'course',
            'region',
            'province',
            'municipality',
            'barangay',
            'clearanceStatus',
        ]);

        return Pdf::loadView('pdfs.temporary-info-sheet', [
            'scholar' => $scholar,
        ])
            ->setPaper($paper, $orientation)
            ->output();
    }

    public function defaultInfoSheetFilename(Scholar $scholar): string
    {
        $identifier = $scholar->spas_no ?: "scholar_{$scholar->id}";
        $safeName = Str::slug(trim("{$scholar->last_name}_{$scholar->first_name}_{$identifier}"), '_');

        return ($safeName !== '' ? $safeName : 'scholar').'_temporary_info_sheet.pdf';
    }
}
