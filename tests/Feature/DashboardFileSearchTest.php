<?php

namespace Tests\Feature;

use App\Models\ClearanceStatus;
use App\Models\Course;
use App\Models\Document;
use App\Models\FileGroup;
use App\Models\FileType;
use App\Models\Folder;
use App\Models\Region;
use App\Models\Scholar;
use App\Models\Scholarship;
use App\Models\ScholarshipType;
use App\Models\School;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Volt\Volt;
use Tests\TestCase;

class DashboardFileSearchTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Creates an authenticated Encoder, the lookup rows a scholar needs, and the
     * scholar itself. Keeps every test focused on the search behaviour.
     *
     * @param  array<string, mixed>  $overrides
     * @return array{user: User, scholar: Scholar, fileType: FileType}
     */
    private function createScholarWithRelations(array $overrides = []): array
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole('Encoder');

        $scholarship = Scholarship::create(['name' => 'RA 7687', 'is_available' => true]);
        $scholarshipType = ScholarshipType::create(['name' => 'Undergrad', 'is_available' => true]);
        $school = School::create(['name' => 'Search U', 'is_available' => true]);
        $course = Course::create(['name' => 'BS CS', 'abbreviation' => 'BSCS', 'is_available' => true]);
        $region = Region::create(['name' => 'XI', 'abbreviation' => 'R11', 'is_available' => true]);
        $status = ClearanceStatus::create(['name' => 'Active', 'is_available' => true]);
        $fileGroup = FileGroup::create(['name' => 'Scholarly Documents', 'slug' => 'scholarly_documents']);
        $fileType = FileType::create([
            'name' => 'Notice of Award',
            'file_group_id' => $fileGroup->id,
        ]);

        $scholar = Scholar::create(array_merge([
            'first_name' => 'Luna',
            'last_name' => 'Cruz',
            'middle_name' => 'Santos',
            'year_of_award' => 2024,
            'scholarship_id' => $scholarship->id,
            'scholarship_type_id' => $scholarshipType->id,
            'school_id' => $school->id,
            'course_id' => $course->id,
            'region_id' => $region->id,
            'clearance_status_id' => $status->id,
            'spas_no' => '2024-SEARCH-1',
            'contact_number' => '09123456789',
        ], $overrides));

        return ['user' => $user, 'scholar' => $scholar, 'fileType' => $fileType];
    }

    public function test_search_matches_scholars_by_name_and_returns_card_payload(): void
    {
        ['user' => $user, 'scholar' => $scholar] = $this->createScholarWithRelations();

        $results = Volt::actingAs($user)
            ->test('dashboard.file-search')
            ->instance()
            ->searchInScholars('cruz');

        $this->assertCount(1, $results);
        $this->assertSame((int) $scholar->id, $results[0]['id']);
        $this->assertSame('Cruz', $results[0]['last_name']);
        $this->assertSame('Luna', $results[0]['first_name']);
        $this->assertSame('2024-SEARCH-1', $results[0]['spas_no']);
        $this->assertSame('RA 7687', $results[0]['program_type']);
        $this->assertSame('Undergrad', $results[0]['program_level']);
        $this->assertSame('Active', $results[0]['status']);
        $this->assertSame('badge-status-not-cleared', $results[0]['status_class']);
        $this->assertSame('scholars', $results[0]['result_type']);
    }

    public function test_search_returns_no_results_for_blank_query(): void
    {
        ['user' => $user] = $this->createScholarWithRelations();

        $component = Volt::actingAs($user)
            ->test('dashboard.file-search')
            ->instance();

        $this->assertSame([], $component->searchInScholars(''));
        $this->assertSame([], $component->searchInScholars('   '));
    }

    public function test_search_does_not_match_document_filenames_but_the_full_search_does(): void
    {
        ['user' => $user, 'scholar' => $scholar, 'fileType' => $fileType] = $this->createScholarWithRelations();

        // Authenticate first: DocumentVersionObserver logs an audit entry using
        // Auth::id(), which falls back to a fixed user id when nobody is signed in.
        $this->actingAs($user);

        Document::createWithInitialVersion(
            [
                'documentable_type' => Scholar::class,
                'documentable_id' => $scholar->id,
                'status' => 'active',
            ],
            [
                'file_type_id' => $fileType->id,
                'original_filename' => 'unique_award_packet.pdf',
                'stored_filename' => 'unique_award_packet.pdf',
                'file_path' => 'documents/unique_award_packet.pdf',
                'mime_type' => 'application/pdf',
                'file_size_bytes' => 2048,
                'uploaded_by' => $user->id,
            ]
        );

        $component = Volt::actingAs($user)
            ->test('dashboard.file-search')
            ->instance();

        // The wired endpoint only searches scholar columns.
        $this->assertSame([], $component->searchInScholars('unique_award_packet'));

        // The experimental, uncached endpoint also matches document versions.
        $fullResults = $component->searchInScholarsFull('unique_award_packet');

        $this->assertCount(1, $fullResults);
        $this->assertSame((int) $scholar->id, $fullResults[0]['id']);
        $this->assertSame('Cruz', $fullResults[0]['last_name']);
    }

    public function test_search_results_are_cached_for_six_minutes(): void
    {
        ['user' => $user] = $this->createScholarWithRelations();

        $component = Volt::actingAs($user)
            ->test('dashboard.file-search')
            ->instance();

        $first = $component->searchInScholars('Cruz');
        $this->assertNotEmpty($first);

        DB::enableQueryLog();
        $second = $component->searchInScholars('Cruz');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame($first, $second);
        $this->assertSame([], $queries, 'The second identical search should be served from the cache.');
    }

    public function test_administrative_search_finds_folders_by_uuid(): void
    {
        ['user' => $user] = $this->createScholarWithRelations();

        $folder = Folder::create([
            'record_type' => 'Memorandum',
            'series_number' => 'Memo-2024-7',
            'title' => 'Searchable Memorandum',
            'year' => 2024,
            'created_by' => $user->id,
        ]);

        $results = Volt::actingAs($user)
            ->test('dashboard.file-search')
            ->instance()
            ->searchInAdministrativeRecords('Searchable');

        $this->assertCount(1, $results);
        $this->assertSame($folder->uuid, $results[0]['record_id']);
        $this->assertSame('admin', $results[0]['result_type']);
        $this->assertSame('Memorandum', $results[0]['record_type']);
        $this->assertSame([], Volt::actingAs($user)->test('dashboard.file-search')->instance()->searchInAdministrativeRecords('nonexistent-term'));
    }

    public function test_recent_searches_start_empty_and_clear_methods_work(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole('Encoder');

        Volt::actingAs($user)
            ->test('dashboard.file-search')
            ->assertSet('recentSearches', [])
            ->assertDontSee('Fernandez')
            ->assertDontSee('2023-00855-9102')
            ->set('recentSearches', [
                [
                    'id' => 1,
                    'last_name' => 'Sample',
                    'first_name' => 'Test',
                    'spas_no' => '0000-00000-0000',
                    'program_type' => 'RA 10612',
                    'program_level' => 'Undergrad',
                    'status' => 'Not Cleared',
                ],
            ])
            ->call('clearRecentSearch', 1)
            ->assertSet('recentSearches', [])
            ->set('recentSearches', [
                [
                    'id' => 2,
                    'last_name' => 'Sample',
                    'first_name' => 'Two',
                    'spas_no' => '0000-00000-0001',
                    'program_type' => 'RA 10612',
                    'program_level' => 'Undergrad',
                    'status' => 'Not Cleared',
                ],
            ])
            ->call('clearAllRecentSearches')
            ->assertSet('recentSearches', []);
    }
}
