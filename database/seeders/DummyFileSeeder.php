<?php

namespace Database\Seeders;

use App\Models\Document;
use App\Models\FileType;
use App\Models\Scholar;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DummyFileSeeder extends Seeder
{
    /**
     * The two documents every scholar receives, using the same fixture PDFs as
     * DocumentSeeder (resolved through database_path('sample_pdfs')).
     *
     * @var array<string, array{directory: string, code: string, sources: array<int, string>}>
     */
    private const DOCUMENTS = [
        'Certificate of Registration' => [
            'directory' => 'Certificate_Of_Registration',
            'code' => 'COR',
            'sources' => [
                'MACLANG_COR 3rd Year 2nd Sem.pdf',
                'MACLANG_COR 3rd Year 3rd Sem.pdf',
            ],
        ],
        'Certificate of Grades' => [
            'directory' => 'Certificate_Of_Grades',
            'code' => 'COG',
            'sources' => [
                'MACLANG_COG_1st Year 1st Sem.pdf',
                'MACLANG_COG_3rd Year 2nd Sem.pdf',
            ],
        ],
    ];

    private const SEMESTERS = ['1st Semester', '2nd Semester'];

    /**
     * Keep full-seed runs light after the scholar stress fixture grew to
     * 50,000 rows (two PDFs per scholar would otherwise copy ~15 GB). The
     * earliest scholars (the original fixtures and any real seed rows) still
     * receive their documents.
     */
    private const MAX_SCHOLARS_WITH_FILES = 200;

    /**
     * Run the database seeds.
     *
     * Gives the first MAX_SCHOLARS_WITH_FILES scholars a Certificate of
     * Registration and a Certificate of Grades. The sample PDF bytes are copied
     * into local storage under a fresh UUID (ADR-005), exactly like
     * DocumentSeeder, and the metadata is varied per scholar so the rows are not
     * identical.
     *
     * Re-runs are safe: a scholar that already owns a document of a given type
     * is skipped instead of duplicated.
     */
    public function run(): void
    {
        $samplePdfPath = database_path('sample_pdfs');

        $scholars = Scholar::query()
            ->orderBy('id')
            ->limit(self::MAX_SCHOLARS_WITH_FILES)
            ->get(['id', 'last_name', 'year_of_award']);

        if ($scholars->isEmpty()) {
            return;
        }

        $fileTypes = FileType::query()
            ->whereIn('name', array_keys(self::DOCUMENTS))
            ->pluck('id', 'name');

        // FileTypeSeeder has not run yet.
        if ($fileTypes->count() !== count(self::DOCUMENTS)) {
            return;
        }

        $uploaderId = User::query()->where('email', 'a@a')->value('id')
            ?? User::query()->value('id');

        // One query instead of one per scholar/document pair.
        $alreadySeeded = $this->existingDocumentKeys();

        foreach ($scholars->values() as $scholarIndex => $scholar) {
            foreach (self::DOCUMENTS as $fileTypeName => $config) {
                $fileTypeId = (int) $fileTypes[$fileTypeName];

                if (isset($alreadySeeded[$scholar->id.':'.$fileTypeId])) {
                    continue;
                }

                $sourcePath = $samplePdfPath.'/'
                    .$config['directory'].'/'
                    .$config['sources'][$scholarIndex % count($config['sources'])];

                if (! file_exists($sourcePath)) {
                    continue;
                }

                $semester = self::SEMESTERS[$scholarIndex % count(self::SEMESTERS)];
                $documentYear = min(
                    (int) now()->format('Y'),
                    (int) $scholar->year_of_award + 1 + ($scholarIndex % 3)
                );

                $uuid = (string) Str::uuid();
                $storedFilename = $uuid.'.pdf';
                $destinationRelativePath = 'documents/'.str_replace(' ', '_', $fileTypeName).'/'.$storedFilename;

                Storage::disk('local')->put($destinationRelativePath, file_get_contents($sourcePath));

                Document::createWithInitialVersion(
                    [
                        'uuid' => $uuid,
                        'documentable_type' => Scholar::class,
                        'documentable_id' => (string) $scholar->id,
                        'date_issued' => sprintf('%d-%02d-15', $documentYear, $semester === '1st Semester' ? 8 : 1),
                        'date_received' => sprintf('%d-%02d-20', $documentYear, $semester === '1st Semester' ? 8 : 1),
                        'status' => 'active',
                        'metadata' => [
                            'semester' => $semester,
                            'year' => $documentYear,
                        ],
                    ],
                    [
                        'file_type_id' => $fileTypeId,
                        'original_filename' => $this->originalFilename($scholar, $config['code'], $semester, $documentYear),
                        'stored_filename' => $storedFilename,
                        'file_path' => $destinationRelativePath,
                        'mime_type' => 'application/pdf',
                        'file_size_bytes' => filesize($sourcePath),
                        'version_number' => 1,
                        'uploaded_by' => $uploaderId,
                    ]
                );
            }
        }
    }

    /**
     * Human-readable filename, e.g. "VILLANUEVA_COR_1st Semester 2024.pdf".
     */
    private function originalFilename(Scholar $scholar, string $code, string $semester, int $year): string
    {
        $lastName = strtoupper((string) preg_replace('/[^A-Za-z]/', '', (string) $scholar->last_name));

        return sprintf('%s_%s_%s %d.pdf', $lastName !== '' ? $lastName : 'SCHOLAR', $code, $semester, $year);
    }

    /**
     * Active documents keyed as "scholarId:fileTypeId", so a re-run does not
     * duplicate what DocumentSeeder or a previous run already attached.
     *
     * @return array<string, bool>
     */
    private function existingDocumentKeys(): array
    {
        return DB::table('documents')
            ->join('document_versions', 'document_versions.document_uuid', '=', 'documents.uuid')
            ->where('documents.documentable_type', Scholar::class)
            ->whereNull('documents.deleted_at')
            ->get(['documents.documentable_id', 'document_versions.file_type_id'])
            ->mapWithKeys(static fn ($row): array => [
                $row->documentable_id.':'.$row->file_type_id => true,
            ])
            ->all();
    }
}
