<?php

namespace Tests\Feature;

use App\Livewire\AdminRecords\Show;
use App\Models\FileGroup;
use App\Models\FileType;
use App\Models\Folder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AdminRecordDocumentUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_allows_users_to_upload_admin_documents_with_uuid_hashing()
    {
        // Avoid Storage::fake('local') — it breaks Livewire temporary upload metadata (LW4 + Flysystem).
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Admin');
        $file_group = FileGroup::firstOrCreate(['name' => 'Administrative Records', 'slug' => 'administrative_records']);
        $fileType = FileType::firstOrCreate(
            ['name' => 'Memorandum Circular', 'file_group_id' => $file_group->id]
        );

        $record = Folder::create([
            'record_type' => 'Memorandum',
            'series_number' => 'Memo-2023-12',
            'title' => 'Guidelines on Scholarship Grants',
            'recipient' => 'All Regional Coordinators',
            'year' => 2023,
            'quarter' => 'Q3',
            'created_by' => $user->id,
        ]);

        $file = UploadedFile::fake()->create('admin_memo.pdf', 100, 'application/pdf');

        Livewire::actingAs($user)
            ->test(Show::class, ['record' => $record])
            ->set('file', $file)
            ->set('file_type_id', $fileType->id)
            ->call('uploadDocument')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('documents', [
            'documentable_id' => $record->uuid,
            'documentable_type' => Folder::class,
        ]);
        $this->assertDatabaseHas('document_versions', [
            'original_filename' => 'admin_memo.pdf',
        ]);

        $document = $record->fresh()->documents()->first();

        // Stored filename must be a UUID (ADR-005)
        $this->assertNotEquals('admin_memo.pdf', $document->stored_filename);
        $this->assertTrue(Str::isUuid(pathinfo($document->stored_filename, PATHINFO_FILENAME)));

        // File must be stored correctly
        Storage::disk('local')->assertExists('documents/'.$document->stored_filename);
        Storage::disk('local')->delete('documents/'.$document->stored_filename);
    }
}
