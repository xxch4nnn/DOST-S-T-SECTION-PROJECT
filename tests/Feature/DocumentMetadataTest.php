<?php

namespace Tests\Feature;

use App\Livewire\Scholars\Files\Add;
use App\Livewire\Scholars\Files\Edit;
use App\Models\ClearanceStatus;
use App\Models\Course;
use App\Models\Document;
use App\Models\DocumentMetadata\CertificateOfRegistrationMetadata;
use App\Models\DocumentMetadata\MemorandumsMetadata;
use App\Models\FileType;
use App\Models\Folder;
use App\Models\Region;
use App\Models\Scholar;
use App\Models\Scholarship;
use App\Models\ScholarshipType;
use App\Models\School;
use App\Models\User;
use App\Services\Documents\FileTypeMetadataService;
use Database\Seeders\FileGroupSeeder;
use Database\Seeders\FileTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class DocumentMetadataTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private FileType $corType;

    private FileType $informationSheetType;

    private FileType $memorandumType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);

        $this->seed(FileGroupSeeder::class);
        $this->seed(FileTypeSeeder::class);

        $this->corType = FileType::where('name', 'Certificate of Registration')->firstOrFail();
        $this->informationSheetType = FileType::where('name', 'Information Sheet')->firstOrFail();
        $this->memorandumType = FileType::where('name', 'Memorandums')->firstOrFail();
    }

    private function service(): FileTypeMetadataService
    {
        return app(FileTypeMetadataService::class);
    }

    private function createFolder(): Folder
    {
        return Folder::create([
            'record_type' => 'Memorandum',
            'title' => 'Folder '.uniqid(),
            'created_by' => $this->user->id,
        ]);
    }

    private function createDocument(Folder $folder, FileType $fileType, string $name, array $metadata = []): Document
    {
        $version = [
            'file_type_id' => $fileType->id,
            'original_filename' => $name,
            'stored_filename' => $name,
            'file_path' => 'documents/'.$name,
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'uploaded_by' => $this->user->id,
        ];

        if ($metadata !== []) {
            $version['metadata'] = $metadata;
        }

        return Document::createWithInitialVersion([
            'documentable_type' => Folder::class,
            'documentable_id' => $folder->uuid,
            'status' => 'active',
        ], $version);
    }

    private function createScholar(string $contactNumber): Scholar
    {
        $scholarship = Scholarship::firstOrCreate(['name' => 'RA 7687', 'is_available' => true]);
        $scholarshipType = ScholarshipType::firstOrCreate(['name' => 'Undergraduate', 'is_available' => true]);
        $school = School::firstOrCreate(['name' => 'Test University', 'campus' => 'Main', 'is_available' => true]);
        $course = Course::firstOrCreate(['name' => 'BS Computer Science', 'abbreviation' => 'BSCS', 'is_available' => true]);
        $region = Region::firstOrCreate(['name' => 'Region XI', 'abbreviation' => 'R11', 'is_available' => true]);
        $status = ClearanceStatus::firstOrCreate(['name' => 'Cleared', 'is_available' => true]);

        return Scholar::create([
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'spas_no' => '2024-'.uniqid(),
            'contact_number' => $contactNumber,
            'year_of_award' => 2024,
            'scholarship_id' => $scholarship->id,
            'scholarship_type_id' => $scholarshipType->id,
            'school_id' => $school->id,
            'course_id' => $course->id,
            'region_id' => $region->id,
            'clearance_status_id' => $status->id,
        ]);
    }

    public function test_seeded_file_types_are_registered_with_expected_schemas(): void
    {
        $types = FileType::orderBy('name')->get();
        $schemas = $this->service()->schemasForFileTypes($types);

        $this->assertCount(17, FileTypeMetadataService::TYPE_CLASSES);
        $this->assertCount(17, FileTypeMetadataService::registry());
        $this->assertSame(17, FileType::whereNotNull('file_type_class')->count());
        $this->assertCount(17, $schemas);

        $corSchema = $schemas[$this->corType->id];
        $this->assertSame(CertificateOfRegistrationMetadata::class, $corSchema['class']);
        $corFields = collect($corSchema['fields'])->keyBy('field_name');
        $this->assertSame(
            ['1st Semester', '2nd Semester', '3rd Semester', 'Off-Semester'],
            $corFields['semester']['values']
        );
        $this->assertSame('int', $corFields['year']['datatype']);
        $this->assertSame([], $schemas[$this->informationSheetType->id]['fields']);

        $financialReports = FileType::where('name', 'Financial Reports')->firstOrFail();
        $this->assertCount(6, $schemas[$financialReports->id]['fields']);

        $communications = FileType::where('name', 'Communications')->firstOrFail();
        $communicationTypes = collect($schemas[$communications->id]['fields'])
            ->firstWhere('field_name', 'communication_type');
        $this->assertSame(['Outgoing', 'Incoming', 'Inter-office'], $communicationTypes['values']);
    }

    public function test_endorsement_foreign_key_field_exposes_school_options(): void
    {
        School::create(['name' => 'Alpha University', 'campus' => 'Main', 'is_available' => true]);

        $endorsements = FileType::where('name', 'Endorsements')->firstOrFail();
        $schema = $this->service()->schemasForFileTypes([$endorsements])[$endorsements->id];
        $schoolField = collect($schema['fields'])->firstWhere('field_name', 'school_id');

        $this->assertSame('int', $schoolField['datatype']);
        $this->assertSame('schools', $schoolField['foreign_key']);
        $this->assertNotEmpty($schoolField['options']);
        $this->assertSame('Alpha University (Main)', $schoolField['options'][0]['name']);
    }

    public function test_validation_enforces_required_enum_types_and_rejects_unknown_fields(): void
    {
        $service = $this->service();

        $this->assertSame(
            ['semester' => '1st Semester', 'year' => '2024'],
            $service->validateMetadata($this->corType, ['semester' => '1st Semester', 'year' => '2024'])
        );

        try {
            $service->validateMetadata($this->corType, ['semester' => 'Invalid', 'year' => 2024]);
            $this->fail('Expected ValidationException for invalid enum.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('semester', $e->errors());
        }

        try {
            $service->validateMetadata($this->corType, ['semester' => '1st Semester']);
            $this->fail('Expected ValidationException for missing required field.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('year', $e->errors());
        }

        try {
            $service->validateMetadata($this->corType, [
                'semester' => '1st Semester',
                'year' => 2024,
                'unexpected' => 'value',
            ]);
            $this->fail('Expected InvalidArgumentException for unknown metadata field.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Unknown metadata fields', $e->getMessage());
        }

        $this->assertSame([], $service->validateMetadata($this->informationSheetType, []));

        try {
            $service->validateMetadata($this->informationSheetType, ['unexpected' => 'value']);
            $this->fail('Expected InvalidArgumentException for fieldless metadata.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Unknown metadata fields', $e->getMessage());
        }
    }

    public function test_metadata_is_saved_per_document_version_and_old_versions_keep_their_values(): void
    {
        $folder = $this->createFolder();
        $document = $this->createDocument($folder, $this->corType, 'cor.pdf', [
            'semester' => '1st Semester',
            'year' => 2024,
        ]);

        $v1 = $document->currentVersion;
        $record = $this->service()->loadForVersion($v1);

        $this->assertInstanceOf(CertificateOfRegistrationMetadata::class, $record);
        $this->assertSame(2024, $record->year);
        $this->assertSame(
            ['semester' => '1st Semester', 'year' => 2024],
            $this->service()->values($v1)
        );

        $v2 = $document->versions()->create([
            'file_type_id' => $this->corType->id,
            'original_filename' => 'cor-v2.pdf',
            'stored_filename' => 'cor-v2.pdf',
            'file_path' => 'documents/cor-v2.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'version_number' => 2,
            'uploaded_by' => $this->user->id,
        ]);

        $this->service()->save($v2, $this->corType, [
            'semester' => '2nd Semester',
            'year' => 2025,
        ]);

        $this->assertSame(
            ['semester' => '1st Semester', 'year' => 2024],
            $this->service()->values($v1->fresh())
        );
        $this->assertSame(
            ['semester' => '2nd Semester', 'year' => 2025],
            $this->service()->values($v2)
        );
        $this->assertSame(
            [
                $v1->id => ['semester' => '1st Semester', 'year' => 2024],
                $v2->id => ['semester' => '2nd Semester', 'year' => 2025],
            ],
            $this->service()->loadForVersions([$v1->id, $v2->id])
        );
    }

    public function test_delete_and_replace_type_update_metadata_rows(): void
    {
        $folder = $this->createFolder();
        $document = $this->createDocument($folder, $this->corType, 'cor.pdf', [
            'semester' => '1st Semester',
            'year' => 2024,
        ]);
        $version = $document->currentVersion;
        $service = $this->service();

        $service->deleteForVersion($version);
        $this->assertNull($service->loadForVersion($version->fresh()));

        $service->save($version, $this->corType, [
            'semester' => '2nd Semester',
            'year' => 2025,
        ]);

        $newRecord = $service->replaceType($version, $this->memorandumType, [
            'series_number' => 'Memo-1',
            'subject' => 'Subject',
        ]);

        $this->assertInstanceOf(MemorandumsMetadata::class, $newRecord);
        $this->assertSame((int) $this->memorandumType->id, (int) $version->fresh()->file_type_id);
        $this->assertNull(
            CertificateOfRegistrationMetadata::query()
                ->where('document_version_id', $version->id)
                ->first()
        );
        $this->assertSame(
            ['series_number' => 'Memo-1', 'subject' => 'Subject'],
            $service->values($version->fresh())
        );
    }

    public function test_save_for_file_type_id_guards_unregistered_and_empty_metadata(): void
    {
        $folder = $this->createFolder();
        $service = $this->service();

        $fieldlessDocument = $this->createDocument($folder, $this->informationSheetType, 'info.pdf');
        $fieldlessVersion = $fieldlessDocument->currentVersion;

        $runtimeType = FileType::create([
            'name' => 'Runtime Type',
            'file_group_id' => $this->corType->file_group_id,
            'file_type_class' => null,
        ]);

        $this->assertNull($service->saveForFileTypeId($fieldlessVersion, $runtimeType->id, ['anything' => 'value']));
        $this->assertNull($service->saveForFileTypeId($fieldlessVersion, 999999, []));

        $emptyRow = $service->saveForFileTypeId($fieldlessVersion, $this->informationSheetType->id, []);
        $this->assertNotNull($emptyRow);
        $this->assertDatabaseHas('information_sheet_metadata', [
            'document_version_id' => $fieldlessVersion->id,
        ]);

        $typedDocument = $this->createDocument($folder, $this->corType, 'cor-empty.pdf');
        $typedVersion = $typedDocument->currentVersion;

        $this->assertNull($service->saveForFileTypeId($typedVersion, $this->corType->id, []));
        $this->assertNull($service->loadForVersion($typedVersion));

        $saved = $service->saveForFileTypeId($typedVersion, $this->corType->id, [
            'semester' => '1st Semester',
            'year' => 2024,
        ]);

        $this->assertInstanceOf(CertificateOfRegistrationMetadata::class, $saved);
        $this->assertSame(
            ['semester' => '1st Semester', 'year' => 2024],
            $service->values($typedVersion)
        );
    }

    public function test_assert_registered_file_type_rejects_unregistered_and_missing_types(): void
    {
        $runtimeType = FileType::create([
            'name' => 'Runtime Unregistered',
            'file_group_id' => $this->corType->file_group_id,
            'file_type_class' => null,
        ]);

        $this->assertFalse($this->service()->isRegisteredFileType($runtimeType));
        $this->assertTrue($this->service()->isRegisteredFileType($this->corType));

        foreach ([$runtimeType, 999999, null] as $badType) {
            try {
                $this->service()->assertRegisteredFileType($badType);
                $this->fail('Expected InvalidArgumentException for unregistered file type.');
            } catch (InvalidArgumentException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
    }

    public function test_document_creation_ignores_legacy_shell_metadata(): void
    {
        $folder = $this->createFolder();

        $document = Document::createWithInitialVersion([
            'documentable_type' => Folder::class,
            'documentable_id' => $folder->uuid,
            'status' => 'active',
            'metadata' => ['category' => 'Legacy Category'],
        ], [
            'file_type_id' => $this->corType->id,
            'original_filename' => 'legacy.pdf',
            'stored_filename' => 'legacy.pdf',
            'file_path' => 'documents/legacy.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 512,
            'uploaded_by' => $this->user->id,
        ]);

        $this->assertNull($this->service()->loadForVersion($document->currentVersion));
        $this->assertDatabaseCount('certificate_of_registration_metadata', 0);
    }

    public function test_scholar_add_livewire_saves_typed_metadata(): void
    {
        $scholar = $this->createScholar('09171234561');

        Livewire::actingAs($this->user)
            ->test(Add::class, ['scholar' => $scholar])
            ->set('file_type_id', $this->corType->id)
            ->set('file_name', 'cor.pdf')
            ->set('metadata', ['semester' => '1st Semester', 'year' => 2024])
            ->set('compiledPdf', UploadedFile::fake()->create('upload.pdf', 100, 'application/pdf'))
            ->call('saveCompiledPdf')
            ->assertHasNoErrors()
            ->assertRedirect(route('scholars.index', ['open_scholar' => $scholar->id]));

        $document = $scholar->documents()->firstOrFail();
        $version = $document->currentVersion;

        $this->assertSame(
            ['semester' => '1st Semester', 'year' => 2024],
            $this->service()->values($version)
        );
        Storage::disk('local')->assertExists($version->file_path);
        Storage::disk('local')->delete($version->file_path);
    }

    public function test_scholar_add_livewire_rejects_missing_typed_metadata(): void
    {
        $scholar = $this->createScholar('09171234562');

        Livewire::actingAs($this->user)
            ->test(Add::class, ['scholar' => $scholar])
            ->set('file_type_id', $this->corType->id)
            ->set('file_name', 'cor.pdf')
            ->set('metadata', ['semester' => '1st Semester'])
            ->set('compiledPdf', UploadedFile::fake()->create('upload.pdf', 100, 'application/pdf'))
            ->call('saveCompiledPdf')
            ->assertHasErrors(['metadata.year']);

        $this->assertSame(0, $scholar->documents()->count());
    }

    public function test_scholar_edit_livewire_retains_old_version_metadata_and_saves_new_version(): void
    {
        $scholar = $this->createScholar('09171234563');

        $document = Document::createWithInitialVersion([
            'documentable_type' => Scholar::class,
            'documentable_id' => $scholar->id,
            'status' => 'active',
        ], [
            'file_type_id' => $this->corType->id,
            'original_filename' => 'cor-v1.pdf',
            'stored_filename' => 'cor-v1.pdf',
            'file_path' => 'documents/cor-v1.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'uploaded_by' => $this->user->id,
            'metadata' => ['semester' => '1st Semester', 'year' => 2024],
        ]);

        $v1 = $document->currentVersion;

        Livewire::actingAs($this->user)
            ->test(Edit::class, ['scholar' => $scholar, 'document' => $document])
            ->assertSet('metadata.semester', '1st Semester')
            ->assertSet('metadata.year', 2024)
            ->set('metadata', ['semester' => '2nd Semester', 'year' => 2025])
            ->call('saveCompiledPdf', 'data:application/pdf;base64,'.base64_encode('%PDF-1.4 test'))
            ->assertHasNoErrors()
            ->assertRedirect(route('scholars.index', ['open_scholar' => $scholar->id]));

        $document->refresh();
        $versions = $document->versions()->orderBy('version_number')->get();

        $this->assertCount(2, $versions);
        $v2 = $versions->last();
        $this->assertSame(
            ['semester' => '1st Semester', 'year' => 2024],
            $this->service()->values($v1->fresh())
        );
        $this->assertSame(
            ['semester' => '2nd Semester', 'year' => 2025],
            $this->service()->values($v2)
        );
        $this->assertSame((int) $v2->id, (int) $document->latest_version_id);
        Storage::disk('local')->delete($v2->file_path);
    }
}
