<?php

namespace Tests\Feature;

use App\Actions\Scholar\BuildBatchScholarZipAction;
use App\Actions\Scholar\BuildSingleScholarZipAction;
use App\Actions\Scholar\DeleteScholarAction;
use App\Actions\Scholar\DeleteScholarsAction;
use App\Http\Controllers\DocumentController;
use App\Models\ClearanceStatus;
use App\Models\Course;
use App\Models\Document;
use App\Models\FileGroup;
use App\Models\FileType;
use App\Models\Region;
use App\Models\Scholar;
use App\Models\Scholarship;
use App\Models\ScholarshipType;
use App\Models\School;
use App\Models\User;
use App\Services\Scholar\DocumentQueryService;
use App\Services\Scholar\InfoSheetService;
use App\Services\Scholar\ScholarProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class ScholarRefactorTest extends TestCase
{
    use RefreshDatabase;

    private Scholar $scholar;

    private FileType $infoSheetType;

    private FileType $noticeType;

    private FileType $gradesType;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->actingAs(User::factory()->create());

        $fileGroup = FileGroup::create(['name' => 'Scholarly Documents', 'slug' => 'scholarly-documents']);

        // Created first so its id is deterministic across tests that share the
        // process-wide infoSheetFileTypeId memo.
        $this->infoSheetType = FileType::create([
            'file_group_id' => $fileGroup->id,
            'name' => 'Information Sheet',
        ]);

        $this->noticeType = FileType::create([
            'file_group_id' => $fileGroup->id,
            'name' => 'Notice of Award',
        ]);

        $this->gradesType = FileType::create([
            'file_group_id' => $fileGroup->id,
            'name' => 'Certificate of Grades',
        ]);

        $scholarship = Scholarship::create(['name' => 'RA 7687', 'is_available' => true]);
        $scholarshipType = ScholarshipType::create(['name' => 'Undergraduate', 'is_available' => true]);
        $school = School::create(['name' => 'Test University', 'campus' => 'Main', 'is_available' => true]);
        $course = Course::create(['name' => 'BS Computer Science', 'abbreviation' => 'BSCS', 'is_available' => true]);
        $region = Region::create(['name' => 'Davao Region', 'abbreviation' => 'XI', 'is_available' => true]);
        $status = ClearanceStatus::create(['name' => 'Cleared', 'is_available' => true]);

        $this->scholar = Scholar::create([
            'first_name' => 'Ana',
            'middle_name' => 'B.',
            'last_name' => 'Reyes',
            'generational_suffix' => 'Jr',
            'year_of_award' => 2024,
            'scholarship_id' => $scholarship->id,
            'scholarship_type_id' => $scholarshipType->id,
            'spas_no' => '2024-TEST-0001',
            'sex' => 'Female',
            'birthdate' => '2000-01-02',
            'contact_number' => '09171234567',
            'email_address' => 'ana@example.com',
            'school_id' => $school->id,
            'course_id' => $course->id,
            'home_address' => '123 Street',
            'region_id' => $region->id,
            'clearance_status_id' => $status->id,
            'clearance_date' => '2024-06-01',
        ]);
    }

    private function createScholar(string $firstName, string $contactNumber, string $spasNo): Scholar
    {
        $template = $this->scholar;

        return Scholar::create([
            'first_name' => $firstName,
            'middle_name' => 'B.',
            'last_name' => 'Santos',
            'generational_suffix' => null,
            'year_of_award' => 2023,
            'scholarship_id' => $template->scholarship_id,
            'scholarship_type_id' => $template->scholarship_type_id,
            'spas_no' => $spasNo,
            'sex' => 'Male',
            'birthdate' => '1999-05-06',
            'contact_number' => $contactNumber,
            'email_address' => strtolower($firstName).'@example.com',
            'school_id' => $template->school_id,
            'course_id' => $template->course_id,
            'home_address' => '456 Street',
            'region_id' => $template->region_id,
            'clearance_status_id' => $template->clearance_status_id,
            'clearance_date' => '2023-06-01',
        ]);
    }

    private function createDocument(Scholar $scholar, FileType $fileType, string $fileName, string $contents = 'file-bytes'): Document
    {
        $relativePath = 'documents/'.uniqid('doc_', true).'_'.$fileName;
        Storage::disk('local')->put($relativePath, $contents);

        return Document::createWithInitialVersion(
            [
                'documentable_type' => Scholar::class,
                'documentable_id' => (string) $scholar->id,
            ],
            [
                'file_type_id' => $fileType->id,
                'file_path' => $relativePath,
                'original_filename' => $fileName,
                'stored_filename' => basename($relativePath),
                'mime_type' => 'application/pdf',
                'version_number' => 1,
                'uploaded_by' => auth()->id(),
            ]
        );
    }

    /**
     * @return array<int, string>
     */
    private function zipEntryNames(string $zipPath): array
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath) === true);

        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = (string) $zip->getNameIndex($i);
        }

        $zip->close();

        return $names;
    }

    public function test_info_sheet_service_looks_up_type_and_detects_uploaded_sheet(): void
    {
        $service = app(InfoSheetService::class);

        $this->assertSame((int) $this->infoSheetType->id, $service->infoSheetFileTypeId());
        $this->assertFalse($service->hasInfoSheet($this->scholar->fresh()));

        $this->createDocument($this->scholar, $this->infoSheetType, 'Information Sheet.pdf');

        $this->assertTrue($service->hasInfoSheet($this->scholar->fresh()));
    }

    public function test_info_sheet_service_renders_pdf_and_adds_temporary_sheet_to_zip(): void
    {
        $service = app(InfoSheetService::class);
        $scholar = $this->scholar->fresh();

        $pdfBytes = $service->generateInfoSheetStream($scholar);
        $this->assertStringStartsWith('%PDF', $pdfBytes);

        $fileName = $service->defaultInfoSheetFilename($scholar);
        $this->assertStringEndsWith('_temporary_info_sheet.pdf', $fileName);
        $this->assertStringContainsString('reyes_ana', $fileName);

        $zipPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('scholar-info-test-', true).'.zip';

        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
            $service->appendTemporaryInfoSheetToZip($scholar, $zip, '2024/Reyes_Ana/');
            $zip->close();

            $entries = $this->zipEntryNames($zipPath);
            $this->assertContains('2024/Reyes_Ana/documents/Information_Sheet/'.$fileName, $entries);
        } finally {
            @unlink($zipPath);
        }
    }

    public function test_info_sheet_service_skips_temporary_sheet_when_uploaded_sheet_exists(): void
    {
        $this->createDocument($this->scholar, $this->infoSheetType, 'Information Sheet.pdf');
        $scholar = $this->scholar->fresh();

        $zipPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('scholar-info-skip-', true).'.zip';

        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
            app(InfoSheetService::class)->appendTemporaryInfoSheetToZip($scholar, $zip);
            $this->assertSame(0, $zip->numFiles);
            $zip->close();
        } finally {
            @unlink($zipPath);
        }
    }

    public function test_controller_streams_temporary_info_sheet_inline(): void
    {
        $scholar = $this->scholar->fresh();

        $response = app(DocumentController::class)->viewTemporaryInfoSheet(
            $scholar,
            app(InfoSheetService::class)
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('must-revalidate, no-cache, no-store, private', $response->headers->get('Cache-Control'));
        $this->assertSame('no-cache', $response->headers->get('Pragma'));
        $this->assertSame('0', $response->headers->get('Expires'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));

        $expectedName = app(InfoSheetService::class)->defaultInfoSheetFilename($scholar);
        $this->assertSame('inline; filename="'.$expectedName.'"', $response->headers->get('Content-Disposition'));

        ob_start();
        try {
            $response->sendContent();
            $body = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $this->assertStringStartsWith('%PDF', $body);
        $this->assertSame((string) strlen($body), $response->headers->get('Content-Length'));
    }

    public function test_document_query_service_returns_file_types_counts_and_groups(): void
    {
        $notice = $this->createDocument($this->scholar, $this->noticeType, 'Notice of Award.pdf');
        $this->createDocument($this->scholar, $this->gradesType, 'grades.pdf');

        $service = app(DocumentQueryService::class);
        $scholarId = (int) $this->scholar->id;

        $rows = $service->getAvailableFileTypes([$scholarId]);
        $names = array_map(static fn ($row): string => (string) ($row->{'File Type Name'} ?? ''), $rows);
        $this->assertSame(['Certificate of Grades', 'Notice of Award'], $names);

        $this->assertSame(2, $service->getNumberOfFilesLinkedToScholar($scholarId));
        $this->assertSame(-1, $service->getNumberOfFilesLinkedToScholar(999999));
        $this->assertSame(2, $service->getNumberOfFilesLinkedToScholars([$scholarId]));
        $this->assertSame(-1, $service->getNumberOfFilesLinkedToScholars([$scholarId, 999999]));

        $grouped = $service->getGroupedDocumentsForScholars([$scholarId]);
        $this->assertArrayHasKey('Notice of Award', $grouped[$scholarId]);
        $this->assertSame('Notice of Award.pdf', $grouped[$scholarId]['Notice of Award'][0]['file_name']);
        $this->assertSame($notice->uuid, $grouped[$scholarId]['Notice of Award'][0]['document_uuid']);

        $filtered = $service->getGroupedDocumentsForScholars([$scholarId], ['Notice of Award']);
        $this->assertSame(['Notice of Award'], array_keys($filtered[$scholarId]));

        $single = $service->getScholarGroupedDocumentsForDownloading($this->scholar->fresh());
        $this->assertSame(['Certificate of Grades', 'Notice of Award'], collect(array_keys($single))->sort()->values()->all());
        $this->assertSame('grades.pdf', $single['Certificate of Grades'][0]['file_name']);
    }

    public function test_profile_service_builds_json_and_txt_from_model(): void
    {
        $service = app(ScholarProfileService::class);
        $scholar = $this->scholar->fresh();

        $json = $service->getScholarProfileAsJSON($scholar);
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('Reyes, Ana B.', $data['basic_information']['full_name']);
        $this->assertSame('2024-TEST-0001', $data['scholarship_details']['spas_number']);
        $this->assertSame('RA 7687', $data['scholarship_details']['scholarship']);
        $this->assertSame('Undergraduate', $data['scholarship_details']['program_type']);
        $this->assertStringContainsString('Test University', (string) $data['scholarship_details']['university_school']);
        $this->assertSame('BS Computer Science', $data['scholarship_details']['degree_program']);
        $this->assertSame('Cleared', $data['scholarship_details']['clearance_status']);
        $this->assertSame('Davao Region (XI)', $data['demographic_and_contact_information']['region']);

        $txt = $service->getScholarProfileAsTXT($scholar);
        $this->assertStringContainsString('Reyes, Ana B.', $txt);
        $this->assertStringContainsString('2024-TEST-0001', $txt);
        $this->assertStringContainsString('RA 7687', $txt);
        $this->assertStringContainsString('Test University', $txt);
    }

    public function test_single_zip_action_builds_all_and_selected_archives(): void
    {
        $this->createDocument($this->scholar, $this->noticeType, 'Notice of Award.pdf');
        $grades = $this->createDocument($this->scholar, $this->gradesType, 'grades.pdf');

        $action = app(BuildSingleScholarZipAction::class);
        $scholar = $this->scholar->fresh();

        $allZip = $action->downloadAllScholarDocuments($scholar, 'single-all', 1);

        try {
            $entries = $this->zipEntryNames($allZip);

            $this->assertContains('Reyes_Ana.json', $entries);
            $this->assertContains('Reyes_Ana.txt', $entries);
            $this->assertContains('documents/Notice_of_Award/Notice_of_Award.pdf', $entries);
            $this->assertContains('documents/Certificate_of_Grades/grades.pdf', $entries);
            $this->assertTrue(collect($entries)->contains(
                static fn (string $name): bool => str_starts_with($name, 'documents/Information_Sheet/')
                    && str_ends_with($name, '_temporary_info_sheet.pdf')
            ));
        } finally {
            @unlink($allZip);
        }

        $selectedZip = $action->downloadSelectedScholarDocuments(
            $this->scholar->fresh(),
            'single-selected',
            1,
            ['Certificate of Grades'],
            [],
            false
        );

        try {
            $entries = $this->zipEntryNames($selectedZip);

            $this->assertContains('documents/Certificate_of_Grades/grades.pdf', $entries);
            $this->assertNotContains('documents/Notice_of_Award/Notice_of_Award.pdf', $entries);
            $this->assertNotContains('Reyes_Ana.json', $entries);
        } finally {
            @unlink($selectedZip);
        }

        $emptyScholar = $this->createScholar('Empty', '09170000001', '2023-TEST-0002');

        try {
            $action->downloadSelectedScholarDocuments($emptyScholar, 'single-empty', 1, ['Notice of Award'], [], false);
            $this->fail('Expected RuntimeException for scholar without documents.');
        } catch (RuntimeException $e) {
            $this->assertSame('No documents found for this scholar.', $e->getMessage());
        }
    }

    public function test_batch_zip_action_builds_all_and_selected_archives(): void
    {
        $this->createDocument($this->scholar, $this->noticeType, 'Notice of Award.pdf');
        $this->createDocument($this->scholar, $this->gradesType, 'grades.pdf');

        $action = app(BuildBatchScholarZipAction::class);
        $scholarId = (int) $this->scholar->id;

        $allZip = $action->downloadAllScholarsDocuments('batch-all', [$scholarId], 1);

        try {
            $entries = $this->zipEntryNames($allZip);

            $this->assertContains('2024/Reyes_Ana/Reyes_Ana.json', $entries);
            $this->assertContains('2024/Reyes_Ana/Reyes_Ana.txt', $entries);
            $this->assertContains('2024/Reyes_Ana/documents/Notice_of_Award/Notice_of_Award.pdf', $entries);
            $this->assertContains('2024/Reyes_Ana/documents/Certificate_of_Grades/grades.pdf', $entries);
            $this->assertTrue(collect($entries)->contains(
                static fn (string $name): bool => str_starts_with($name, '2024/Reyes_Ana/documents/Information_Sheet/')
                    && str_ends_with($name, '_temporary_info_sheet.pdf')
            ));
        } finally {
            @unlink($allZip);
        }

        $selectedZip = $action->downloadSelectedScholarsDocuments(
            1,
            'batch-selected',
            [$scholarId],
            ['Notice of Award', 'Information Sheet']
        );

        try {
            $entries = $this->zipEntryNames($selectedZip);

            $this->assertContains('2024/Reyes_Ana/Reyes_Ana.json', $entries);
            $this->assertContains('2024/Reyes_Ana/Reyes_Ana.txt', $entries);
            $this->assertContains('2024/Reyes_Ana/documents/Notice_of_Award/Notice_of_Award.pdf', $entries);
            $this->assertNotContains('2024/Reyes_Ana/documents/Certificate_of_Grades/grades.pdf', $entries);
            $this->assertTrue(collect($entries)->contains(
                static fn (string $name): bool => str_starts_with($name, '2024/Reyes_Ana/documents/Information_Sheet/')
                    && str_ends_with($name, '_temporary_info_sheet.pdf')
            ));
        } finally {
            @unlink($selectedZip);
        }
    }

    public function test_delete_actions_delete_single_and_multiple_scholars(): void
    {
        $singleAction = app(DeleteScholarAction::class);
        $manyAction = app(DeleteScholarsAction::class);

        $this->assertTrue($singleAction->deleteScholar((int) $this->scholar->id));
        $this->assertDatabaseMissing('scholars', ['id' => $this->scholar->id]);

        try {
            $singleAction->deleteScholar(999999);
            $this->fail('Expected exception for missing scholar.');
        } catch (\Exception $e) {
            $this->assertSame('Unable to find scholar. (ID: 999999)', $e->getMessage());
        }

        $first = $this->createScholar('First', '09170000002', '2023-TEST-0003');
        $second = $this->createScholar('Second', '09170000003', '2023-TEST-0004');

        $this->assertTrue($manyAction->deleteScholars([$first->id, 999999, $second->id]));
        $this->assertDatabaseMissing('scholars', ['id' => $first->id]);
        $this->assertDatabaseMissing('scholars', ['id' => $second->id]);
    }
}
