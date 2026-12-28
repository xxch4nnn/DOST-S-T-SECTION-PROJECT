<?php

namespace Tests\Feature;

use App\Jobs\BuildScholarExportZip;
use App\Livewire\Scholars\Index as ScholarsIndex;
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
use App\Services\Scholar\ScholarExportStatus;
use App\Services\Scholar\ScholarZipAssembler;
use Illuminate\Contracts\Broadcasting\Broadcaster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use RuntimeException;
use Tests\TestCase;

/**
 * Covers the cache-backed batch export status and the polling fallback used
 * when Reverb (the realtime socket) is unavailable or no queue worker runs.
 */
class BatchExportStatusTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Scholar $scholar;

    private FileType $infoSheetType;

    private FileType $noticeType;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->actingAs($this->user = User::factory()->create());

        $fileGroup = FileGroup::create(['name' => 'Scholarly Documents', 'slug' => 'scholarly-documents']);

        $this->infoSheetType = FileType::create(['file_group_id' => $fileGroup->id, 'name' => 'Information Sheet']);
        $this->noticeType = FileType::create(['file_group_id' => $fileGroup->id, 'name' => 'Notice of Award']);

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

    /**
     * Register a broadcast driver that throws like an unreachable Reverb server.
     */
    private function breakReverb(): void
    {
        Broadcast::extend('broken-reverb', function () {
            return new class implements Broadcaster
            {
                public function auth($request)
                {
                    return true;
                }

                public function validAuthenticationResponse($request, $result)
                {
                    return $result;
                }

                public function broadcast(array $channels, $event, array $payload = [])
                {
                    throw new RuntimeException('Reverb server is unreachable.');
                }
            };
        });

        config([
            'broadcasting.default' => 'broken-reverb',
            'broadcasting.connections.broken-reverb' => ['driver' => 'broken-reverb'],
        ]);
    }

    private function createDocument(Scholar $scholar, FileType $fileType, string $fileName): Document
    {
        $relativePath = 'documents/'.uniqid('doc_', true).'_'.$fileName;
        Storage::disk('local')->put($relativePath, 'file-bytes');

        $uuid = (string) Str::uuid();
        $now = now();

        // Insert through the query builder so the test is independent of
        // model observers / metadata columns that are being refactored.
        DB::table('documents')->insert([
            'uuid' => $uuid,
            'documentable_type' => Scholar::class,
            'documentable_id' => (string) $scholar->id,
            'date_issued' => $now->toDateString(),
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $versionId = DB::table('document_versions')->insertGetId([
            'document_uuid' => $uuid,
            'file_type_id' => $fileType->id,
            'file_path' => $relativePath,
            'original_filename' => $fileName,
            'stored_filename' => basename($relativePath),
            'mime_type' => 'application/pdf',
            'file_size_bytes' => strlen('file-bytes'),
            'version_number' => 1,
            'uploaded_by' => auth()->id(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if (Schema::hasColumn('documents', 'latest_version_id')) {
            DB::table('documents')->where('uuid', $uuid)->update(['latest_version_id' => $versionId]);
        }

        return Document::query()->findOrFail($uuid);
    }

    /**
     * Stub the grouped-document query so these export tests do not depend on
     * document-metadata columns that are currently being refactored.
     */
    private function fakeDocumentQueryService(Document $document): void
    {
        $filePath = (string) DB::table('document_versions')
            ->where('document_uuid', $document->uuid)
            ->value('file_path');

        $grouped = [
            'Notice of Award' => [[
                'file_name' => 'Notice of Award.pdf',
                'file_type_name' => 'Notice of Award',
                'file_path' => $filePath,
                'document_uuid' => $document->uuid,
            ]],
        ];

        $this->mock(DocumentQueryService::class, function ($mock) use ($grouped): void {
            $mock->shouldReceive('getGroupedDocumentsForScholars')
                ->andReturn([(int) $this->scholar->id => $grouped]);
            $mock->shouldReceive('getScholarGroupedDocumentsForDownloading')
                ->andReturn($grouped);
            $mock->shouldReceive('getAvailableFileTypes')
                ->andReturn([(object) ['File Type Name' => 'Notice of Award']]);
        });
    }

    public function test_download_completes_and_is_pollable_when_reverb_is_down(): void
    {
        $this->breakReverb();
        $document = $this->createDocument($this->scholar, $this->noticeType, 'Notice of Award.pdf');
        $this->fakeDocumentQueryService($document);

        $exportId = 'reverb-down-export';

        // QUEUE_CONNECTION=sync in tests, so the job runs inside this call.
        Livewire::test(ScholarsIndex::class)
            ->call('downloadScholars', $exportId, [(int) $this->scholar->id], ['Notice of Award'], false, false)
            ->assertReturned(fn (array $ack): bool => $ack['queued'] === true && $ack['exportId'] === $exportId);

        // Even though every broadcast threw, the status cache has the signed URL.
        $status = null;
        Livewire::test(ScholarsIndex::class)
            ->call('getExportStatus', $exportId)
            ->assertReturned(function (array $result) use (&$status): bool {
                $status = $result;

                return $result['status'] === ScholarExportStatus::STATUS_READY
                    && $result['percent'] === 100
                    && ! empty($result['download_url']);
            });

        // A client polling only (no Reverb) can now download the ZIP.
        $response = $this->get($status['download_url']);
        $response->assertOk();
        $this->assertSame('application/zip', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('Scholar_Information.zip', (string) $response->headers->get('Content-Disposition'));

        $content = $response->streamedContent();
        $this->assertNotSame('', $content);
        $this->assertStringStartsWith('PK', $content);

        // The streaming route deletes the temp archive after sending it.
        Storage::disk('local')->assertMissing("temp/Scholar_Information_{$exportId}.zip");
    }

    public function test_processing_progress_is_persisted_when_reverb_is_down(): void
    {
        $this->breakReverb();
        $exportId = 'progress-only-export';

        app(ScholarZipAssembler::class)->reportExportProgress(
            $this->user->id,
            $exportId,
            42,
            'Compiling documents 4 of 10...'
        );

        $status = app(ScholarExportStatus::class)->present($this->user->id, $exportId);

        $this->assertSame(ScholarExportStatus::STATUS_PROCESSING, $status['status']);
        $this->assertSame(42, $status['percent']);
        $this->assertSame('Compiling documents 4 of 10...', $status['label']);
        $this->assertNotNull($status['started_at']);
    }

    public function test_queued_export_is_pollable_when_no_worker_runs(): void
    {
        Queue::fake();
        $this->createDocument($this->scholar, $this->noticeType, 'Notice of Award.pdf');
        $exportId = 'worker-not-running';

        Livewire::test(ScholarsIndex::class)
            ->call('downloadScholars', $exportId, [(int) $this->scholar->id], ['Notice of Award'], false, false)
            ->assertReturned(fn (array $ack): bool => $ack['queued'] === true);

        Queue::assertPushed(BuildScholarExportZip::class);

        $status = app(ScholarExportStatus::class)->present($this->user->id, $exportId);
        $this->assertSame(ScholarExportStatus::STATUS_QUEUED, $status['status']);
        $this->assertSame(0, $status['percent']);
        $this->assertNull($status['started_at']);

        // Double-queueing the same export ID is rejected while it is still active.
        Livewire::test(ScholarsIndex::class)
            ->call('downloadScholars', $exportId, [(int) $this->scholar->id], ['Notice of Award'], false, false)
            ->assertReturned(fn (array $ack): bool => $ack['queued'] === false && str_contains((string) $ack['error'], 'already been queued'));
    }

    public function test_status_lookup_is_scoped_to_the_authenticated_user(): void
    {
        $exportStatus = app(ScholarExportStatus::class);
        $exportStatus->markReady($this->user->id, 'private-export', 'https://example.test/signed.zip');

        Livewire::test(ScholarsIndex::class)
            ->call('getExportStatus', 'private-export')
            ->assertReturned(fn (array $status): bool => $status['status'] === ScholarExportStatus::STATUS_READY);

        $otherUser = User::factory()->create();
        $this->actingAs($otherUser);

        Livewire::test(ScholarsIndex::class)
            ->call('getExportStatus', 'private-export')
            ->assertReturned(fn (array $status): bool => $status['status'] === ScholarExportStatus::STATUS_MISSING
                && $status['download_url'] === null);

        Livewire::test(ScholarsIndex::class)
            ->call('getExportStatus', 'unknown-export')
            ->assertReturned(fn (array $status): bool => $status['status'] === ScholarExportStatus::STATUS_MISSING);
    }

    public function test_scholar_drawer_download_returns_a_working_url_when_reverb_is_down(): void
    {
        $this->breakReverb();
        $document = $this->createDocument($this->scholar, $this->noticeType, 'Notice of Award.pdf');
        $this->fakeDocumentQueryService($document);

        $exportId = 'drawer-reverb-down';
        $fileIndices = ['folder_name' => ['Notice of Award'], 'index' => [0]];

        $response = Volt::test('dashboard.scholar-drawer')
            ->call('openDrawer', (int) $this->scholar->id)
            ->call('downloadScholar', $exportId, $fileIndices, false, false);

        $downloadUrl = null;
        $response->assertReturned(function (?array $result) use (&$downloadUrl): bool {
            $downloadUrl = $result['download_url'] ?? null;

            return is_array($result) && ! empty($downloadUrl);
        });

        // The drawer's polling endpoint still reports the persisted ready state.
        Volt::test('dashboard.scholar-drawer')
            ->call('openDrawer', (int) $this->scholar->id)
            ->call('getExportStatus', $exportId)
            ->assertReturned(fn (array $status): bool => $status['status'] === ScholarExportStatus::STATUS_READY
                && $status['percent'] === 100
                && ! empty($status['download_url']));

        $zipResponse = $this->get($downloadUrl);
        $zipResponse->assertOk();
        $this->assertSame('application/zip', $zipResponse->headers->get('Content-Type'));

        $content = $zipResponse->streamedContent();
        $this->assertNotSame('', $content);
        $this->assertStringStartsWith('PK', $content);
    }

    public function test_scholar_drawer_get_export_status_is_scoped_to_the_authenticated_user(): void
    {
        app(ScholarExportStatus::class)->markReady($this->user->id, 'drawer-private', 'https://example.test/drawer.zip');

        Volt::test('dashboard.scholar-drawer')
            ->call('getExportStatus', 'drawer-private')
            ->assertReturned(fn (array $status): bool => $status['status'] === ScholarExportStatus::STATUS_READY);

        $this->actingAs(User::factory()->create());

        Volt::test('dashboard.scholar-drawer')
            ->call('getExportStatus', 'drawer-private')
            ->assertReturned(fn (array $status): bool => $status['status'] === ScholarExportStatus::STATUS_MISSING
                && $status['download_url'] === null);
    }

    public function test_failed_hook_marks_status_failed_and_deletes_archive_even_when_reverb_is_down(): void
    {
        $this->breakReverb();
        $exportId = 'failed-export';

        Storage::disk('local')->put("temp/Scholar_Information_{$exportId}.zip", 'partial-zip');

        $job = new BuildScholarExportZip(
            $exportId,
            $this->user->id,
            [(int) $this->scholar->id],
            ['Notice of Award']
        );

        $job->failed(new RuntimeException('Worker crashed.'));

        $status = app(ScholarExportStatus::class)->present($this->user->id, $exportId);
        $this->assertSame(ScholarExportStatus::STATUS_FAILED, $status['status']);
        $this->assertSame('Worker crashed.', $status['error']);
        $this->assertNull($status['download_url']);
        Storage::disk('local')->assertMissing("temp/Scholar_Information_{$exportId}.zip");
    }
}
