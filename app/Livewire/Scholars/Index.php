<?php

namespace App\Livewire\Scholars;

use Illuminate\Support\Facades\Cache;
use App\Models\ClearanceStatus;
use App\Models\Course;
use App\Models\Scholar;
use App\Models\Scholarship;
use App\Models\ScholarshipType;
use App\Models\School;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use ZipArchive;
use Livewire\Attributes\Renderless;

class Index extends Component
{

    public bool $hasEventListener = false;
    public string $search = '';

    public array $expandedYears = [];

    public function mount(): void
    {
        // $firstYear = Scholar::query()->distinct()->pluck('year_of_award')->sortDesc()->first();
        // if ($firstYear) {
        //     $this->expandedYears[] = (string) $firstYear;
        // }
    }

    public function printScholars(): void{
        /**
         * Get recent info sheet version id of a scholar
         * Call out the route to get file URL with that id
         * Use the file URL to print it instead.
         */
    }

    public function downloadScholars(array $scholarIds){
        $zipPath = Scholar::downloadScholars($scholarIds);

        return response()->download($zipPath)->deleteFileAfterSend(true);
    }

    public function moveScholars(array $scholarIds): void {

    }

    #[Renderless]
    public function getNumberOfFilesLinkedToScholars(array $scholarIds){
        $num_files_linked = Scholar::getNumberOfFilesLinkedToScholars($scholarIds);

        if ($num_files_linked == -1){
            session()->flash('error', 'An error occured. (Invalid Scholar ID was passed)');
            return -1;
        } else {
            return $num_files_linked < 0 ? 0 : $num_files_linked;
        }
    }

    public function deleteScholars(array $scholarIds): void{
        Scholar::deleteScholars($scholarIds);
    }

    // Runs the openDrawer() method of the scholar-drawer blade file
    public function openScholar(int $scholarId): void
    {
        $scholarId = (int) $scholarId;
        $this->dispatch('open-scholar-drawer', scholarId: $scholarId);
    }

    // Re-rendered to support empty strings
    public function render()
    {
        $trimmed = trim(strtolower($this->search));

        /**
         * Columns being used in each query:
         * 
         * Last name
         * First name
         * Middle name
         * Generational suffix (Jr, Sr, II, III, etc.)
         * SPAS Number (SPAS-2023-00855-02236)
         * Scholarship Program (RA 10612, RA 7687, etc.)
         * Scholarship Type (DOST-SEI Undergraduate Scholarship)
         * Clearance Status
         * Year of Award
         */

        // Base SQL query
        $sql = '
            SELECT 
                s.id,
                s.last_name,
                s.first_name,
                s.middle_name,
                s.generational_suffix,
                s.spas_no,
                s.year_of_award,
                clearance_statuses.name as clearance_status,
                scholarships.name as scholarship_program,
                scholarship_types.name as scholarship_program_type
            FROM scholars as s
            INNER JOIN schools ON s.school_id = schools.id
            INNER JOIN scholarship_types ON s.scholarship_type_id = scholarship_types.id
            INNER JOIN scholarships ON s.scholarship_id = scholarships.id
            INNER JOIN courses ON s.course_id = courses.id
            INNER JOIN regions ON s.region_id = regions.id
            INNER JOIN clearance_statuses ON s.clearance_status_id = clearance_statuses.id
        ';

        $bindings = [];

        // Only append the search WHERE clause if actual text was entered
        if ($trimmed !== '') {
            $sql .= '
                WHERE (
                    s.last_name LIKE ? 
                    OR s.first_name LIKE ? 
                    OR s.middle_name LIKE ? 
                    OR s.generational_suffix LIKE ? 
                    OR s.spas_no LIKE ? 
                    OR scholarship_types.name LIKE ? 
                    OR scholarships.name LIKE ? 
                    OR s.contact_number LIKE ? 
                    OR s.email_address LIKE ? 
                    OR schools.name LIKE ? 
                    OR courses.name LIKE ?
                    OR regions.name LIKE ?
                    OR regions.abbreviation LIKE ?
                )
            ';
            $bindings = array_fill(0, 11, '%'.$trimmed.'%');
        }

        $sql .= ' ORDER BY year_of_award DESC, last_name ASC';

        if ($trimmed == ""){
            $cachedArray = Cache::remember("all_scholars", now()->addMinutes(2), function () use ($sql, $bindings) {
                return Scholar::fromQuery($sql, $bindings)->toArray(); 
            });
            $scholars = Scholar::hydrate($cachedArray);
        } else {
            $scholars = Cache::remember("search_scholars::" . $trimmed, now()->addMinutes(2), function () use ($sql, $bindings) {
                return Scholar::fromQuery($sql, $bindings); 
            });
        }
        
        // Group scholars by year_of_award
        $groupedScholars = $scholars->groupBy(function ($scholar) {
            return (string) ($scholar->year_of_award ?? 'Unknown');
        });

        if ($groupedScholars->isEmpty()) {
            $groupedScholars = collect(['2023' => collect([])]);
        }

        // $this->groupedScholars = json_decode(json_encode($groupedScholars), true);
        // dd($this->groupedScholars);

        return view('livewire.scholars.index', [
            'groupedScholars' => $groupedScholars,
            'allYears' => $groupedScholars->keys()->toArray(),
        ])->layout('layouts.app');
    }

    private function getMockScholars()
    {
        $mockNames = [
            ['first' => 'Wakin Cean', 'last' => 'Maclang', 'mid' => 'C'],
            ['first' => 'John Doe', 'last' => 'Smith', 'mid' => 'A'],
            ['first' => 'Jane', 'last' => 'Doe', 'mid' => 'B'],
            ['first' => 'Alice', 'last' => 'Johnson', 'mid' => 'D'],
            ['first' => 'Bob', 'last' => 'Williams', 'mid' => 'E'],
            ['first' => 'Charlie', 'last' => 'Brown', 'mid' => 'F'],
            ['first' => 'David', 'last' => 'Davis', 'mid' => 'G'],
            ['first' => 'Eve', 'last' => 'Miller', 'mid' => 'H'],
            ['first' => 'Frank', 'last' => 'Wilson', 'mid' => 'I'],
        ];

        $mockScholars = collect();
        foreach ($mockNames as $index => $name) {
            $scholar = new Scholar([
                'first_name' => $name['first'],
                'last_name' => $name['last'],
                'middle_name' => $name['mid'],
                'spas_no' => '2023-00855-'.(2235 + $index),
                'year_of_award' => '2023',
            ]);
            $scholar->id = $index + 1;

            $programName = $index % 2 === 0 ? 'RA 10612' : 'RA 7687';
            $statusName = $index % 3 === 0 ? 'Cleared' : 'Not Cleared';

            $scholarship = new Scholarship(['name' => $programName]);
            $scholarshipType = new ScholarshipType(['name' => 'DOST - SEI Undergraduate Scholarship']);
            $clearanceStatus = new ClearanceStatus(['name' => $statusName]);

            $scholar->setRelation('scholarship', $scholarship);
            $scholar->setRelation('scholarshipType', $scholarshipType);
            $scholar->setRelation('clearanceStatus', $clearanceStatus);

            $mockScholars->push($scholar);
        }

        return $mockScholars;
    }
}
