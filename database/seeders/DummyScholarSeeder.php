<?php

namespace Database\Seeders;

use App\Models\ClearanceStatus;
use App\Models\Course;
use App\Models\Scholar;
use App\Models\Scholarship;
use App\Models\ScholarshipType;
use App\Models\School;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DummyScholarSeeder extends Seeder
{
    /**
     * How many experimental dummy scholars this seeder keeps in the database.
     */
    private const TOTAL_SCHOLARS = 150;

    /**
     * Award years are drawn from this closed range.
     */
    private const FIRST_AWARD_YEAR = 2000;

    private const LAST_AWARD_YEAR = 2026;

    /**
     * Fixed seed so every run produces the same 150 rows (stable fixtures for
     * pagination/filtering work) while still looking randomly distributed.
     * Later award years carry heavier weights, so the spread stays uneven.
     */
    private const RANDOM_SEED = 20261215;

    private const MALE_FIRST_NAMES = [
        'Mateo', 'Rafael', 'Gabriel', 'Lorenzo', 'Miguel', 'Adrian', 'Joshua', 'Daniel',
        'Nathaniel', 'Jericho', 'Juan', 'Jose', 'Mark', 'John', 'Paul', 'Carlo',
        'Angelo', 'Francis', 'Emmanuel', 'Ramon', 'Eduardo', 'Rogelio', 'Armando', 'Benjamin',
        'Dominic', 'Elijah', 'Ferdinand', 'Gregorio', 'Harvey', 'Ivan', 'Joaquin', 'Kier',
        'Lester', 'Marlon', 'Noel', 'Oliver', 'Patrick', 'Quentin', 'Rico', 'Samuel',
    ];

    private const FEMALE_FIRST_NAMES = [
        'Clarissa', 'Bianca', 'Patricia', 'Hannah', 'Camille', 'Andrea', 'Sophia', 'Isabela',
        'Katrina', 'Ysabelle', 'Maria', 'Ana', 'Rosa', 'Liza', 'Grace', 'Angelica',
        'Bea', 'Cristina', 'Divina', 'Elena', 'Faith', 'Gemma', 'Helena', 'Irene',
        'Jasmine', 'Karen', 'Lorraine', 'Mikaela', 'Nicole', 'Olivia', 'Pauline', 'Queenie',
        'Rowena', 'Sabrina', 'Theresa', 'Ursula', 'Valerie', 'Wendy', 'Xyza', 'Zara',
    ];

    private const MIDDLE_NAMES = [
        'Santos', 'Gomez', 'Torres', 'Lim', 'Aquino', 'Diaz', 'Cruz', 'Ramos',
        'Flores', 'Morales', 'Velasco', 'Ocampo', 'Perez', 'Castillo', 'Natividad', 'Bautista',
        'De Leon', 'Padilla', 'Marquez', 'Reyes', 'Villanueva', 'Navarro', 'Alvarez', 'Soriano',
        'Mercado', 'Ramirez', 'Evangelista', 'Tolentino', 'Pascual', 'Aguilar',
    ];

    private const LAST_NAMES = [
        'Villanueva', 'Bautista', 'Navarro', 'Alvarez', 'Castillo', 'Soriano', 'Mercado', 'Ramirez',
        'Evangelista', 'Tolentino', 'Pascual', 'Aguilar', 'Salazar', 'Gutierrez', 'Hernandez', 'Cabrera',
        'Miranda', 'Santiago', 'Corpuz', 'Valdez', 'Dela Cruz', 'Garcia', 'Mendoza', 'Domingo',
        'Fajardo', 'Gonzales', 'Ilagan', 'Jimenez', 'Lopez', 'Macaraeg', 'Nolasco', 'Panganiban',
        'Quinto', 'Rosales', 'Sarmiento', 'Tuazon', 'Uy', 'Vargas', 'Yap', 'Zamora',
    ];

    /**
     * Values are stored in a VARCHAR(5) column, so keep every suffix short.
     */
    private const SUFFIXES = [null, null, null, null, null, 'Jr.', 'II', 'III', 'Sr.'];

    private const STREET_NAMES = [
        'Mabini', 'Rizal', 'Bonifacio', 'Sampaguita', 'Narra', 'Molave', 'Acacia', 'Kalachuchi',
        'Ilang-Ilang', 'Mahogany', 'Camia', 'Rosal', 'Dahlia', 'Orchid', 'Gumamela',
    ];

    /**
     * Run the database seeds.
     *
     * Generates 150 dummy scholars spread across all 17 Philippine regions
     * (province, city/municipality and barangay are always a consistent chain),
     * the seeded scholarships/programs, schools, courses, award years 2000-2026,
     * and clearance statuses. Re-runs are idempotent: rows are matched by
     * `spas_no` through firstOrCreate().
     */
    public function run(): void
    {
        $scholarships = Scholarship::pluck('id', 'name');
        $scholarshipTypes = ScholarshipType::pluck('id', 'name');
        $clearanceStatuses = ClearanceStatus::pluck('id', 'name');
        $schools = School::query()->orderBy('id')->get(['id']);
        $courses = Course::query()->orderBy('id')->get(['id']);

        // Reference data comes from earlier DatabaseSeeder entries; bail out
        // instead of inserting rows with dangling foreign keys.
        if ($schools->isEmpty() || $courses->isEmpty() || $scholarshipTypes->isEmpty() || $clearanceStatuses->isEmpty()) {
            return;
        }

        mt_srand(self::RANDOM_SEED);

        $locations = $this->locationPicks(self::TOTAL_SCHOLARS);

        // region_id is NOT NULL, so the PSGC tables must be seeded first.
        if ($locations === []) {
            return;
        }

        $programs = $this->scholarshipPrograms($scholarships, $scholarshipTypes);
        $yearPool = $this->awardYearPool(self::TOTAL_SCHOLARS);
        $existingNames = $this->existingNamesByFullName();

        $usedNames = [];
        $cursor = 0;

        for ($index = 0; $index < self::TOTAL_SCHOLARS; $index++) {
            $year = $yearPool[$index];
            $program = $this->weightedPick($programs);

            // J- prefix for Junior Level Science Scholarships, U- otherwise.
            $spasNo = sprintf(
                '%s-%d-11-%05d',
                $program['is_junior_level'] ? 'J' : 'U',
                $year,
                91000 + $index + 1
            );

            $name = $this->buildName($cursor, $usedNames, $existingNames, $spasNo);
            $location = $locations[$index];
            $isCleared = $year <= self::LAST_AWARD_YEAR - 3
                ? mt_rand(1, 10) <= 8
                : mt_rand(1, 10) <= 3;

            $clearanceYear = min(self::LAST_AWARD_YEAR, max($year + 1, mt_rand(2025, 2026)));

            $entry = [
                'first_name' => $name['first'],
                'middle_name' => $name['middle'],
                'last_name' => $name['last'],
                'generational_suffix' => $name['suffix'],
                'year_of_award' => $year,
                'scholarship_id' => $program['scholarship_id'],
                'scholarship_type_id' => $program['scholarship_type_id'],
                'spas_no' => $spasNo,
                'sex' => $name['sex'],
                'birthdate' => sprintf('%d-%02d-%02d', $year - mt_rand(17, 19), mt_rand(1, 12), mt_rand(1, 28)),
                'contact_number' => '0917'.str_pad((string) (9200000 + $index), 7, '0', STR_PAD_LEFT),
                'email_address' => 'dummy.'.strtolower(substr($name['first'], 0, 1).$name['last']).($index + 1).'@example.test',
                'school_id' => $schools[$index % $schools->count()]->id,
                'course_id' => $courses[$index % $courses->count()]->id,
                'home_address' => sprintf(
                    'Blk %d Lot %d, %s Street',
                    ($index % 40) + 1,
                    (($index * 3) % 60) + 2,
                    self::STREET_NAMES[$index % count(self::STREET_NAMES)]
                ),
                'barangay_id' => $location->barangay_id,
                'municipality_id' => $location->municipality_id,
                'province_id' => $location->province_id,
                'region_id' => $location->region_id,
                'clearance_status_id' => $isCleared
                    ? ($clearanceStatuses['Cleared'] ?? $clearanceStatuses->first())
                    : ($clearanceStatuses['Not Cleared'] ?? $clearanceStatuses->first()),
                'clearance_date' => $isCleared
                    ? sprintf('%d-%02d-%02d', $clearanceYear, mt_rand(1, 12), mt_rand(1, 28))
                    : null,
            ];

            Scholar::firstOrCreate(['spas_no' => $spasNo], $entry);
        }
    }

    /**
     * Award-year weights: 2000 -> 1, 2010 -> 5, 2020 -> 17, 2026 -> 29.
     *
     * @return array<int, int>
     */
    private function awardYearWeights(): array
    {
        $weights = [];

        for ($year = self::FIRST_AWARD_YEAR; $year <= self::LAST_AWARD_YEAR; $year++) {
            $offset = $year - self::FIRST_AWARD_YEAR;
            $weights[$year] = 1 + intdiv($offset * $offset, 24);
        }

        return $weights;
    }

    /**
     * One guaranteed draw per award year, so 2000-2026 are all represented,
     * plus weighted filler draws so recent batches dominate the population.
     *
     * @return array<int, int>
     */
    private function awardYearPool(int $total): array
    {
        $pool = range(self::FIRST_AWARD_YEAR, self::LAST_AWARD_YEAR);
        $weights = $this->awardYearWeights();

        while (count($pool) < $total) {
            $pool[] = $this->pickAwardYear($weights);
        }

        shuffle($pool);

        return $pool;
    }

    /**
     * @param  array<int, int>  $weights
     */
    private function pickAwardYear(array $weights): int
    {
        $roll = mt_rand(1, array_sum($weights));

        foreach ($weights as $year => $weight) {
            $roll -= $weight;

            if ($roll <= 0) {
                return $year;
            }
        }

        return self::LAST_AWARD_YEAR;
    }

    /**
     * Scholarship + program-type pairs, weighted so RA 7687 is the bulk of the
     * population, Merit is common and RA 10612 (Junior Level) is the rarest.
     *
     * @param  \Illuminate\Support\Collection<string, int>  $scholarships
     * @param  \Illuminate\Support\Collection<string, int>  $scholarshipTypes
     * @return array<int, array{scholarship_id: int, scholarship_type_id: int, is_junior_level: bool, weight: int}>
     */
    private function scholarshipPrograms($scholarships, $scholarshipTypes): array
    {
        $definitions = [
            ['name' => 'DOST-SEI RA 7687', 'type' => 'DOST-SEI Undergraduate Scholarship', 'weight' => 5],
            ['name' => 'DOST-SEI Merit', 'type' => 'DOST-SEI Undergraduate Scholarship', 'weight' => 3],
            ['name' => 'DOST-SEI RA 10612', 'type' => 'Junior Level Science Scholarship', 'weight' => 2],
        ];

        $programs = [];

        foreach ($definitions as $definition) {
            $scholarshipId = $scholarships[$definition['name']] ?? null;
            $scholarshipTypeId = $scholarshipTypes[$definition['type']] ?? null;

            if ($scholarshipId === null || $scholarshipTypeId === null) {
                continue;
            }

            $programs[] = [
                'scholarship_id' => $scholarshipId,
                'scholarship_type_id' => $scholarshipTypeId,
                'is_junior_level' => $definition['type'] === 'Junior Level Science Scholarship',
                'weight' => $definition['weight'],
            ];
        }

        // Keeps the seeder usable against a partially seeded reference table.
        if ($programs === []) {
            $programs[] = [
                'scholarship_id' => $scholarships->first(),
                'scholarship_type_id' => $scholarshipTypes->first(),
                'is_junior_level' => false,
                'weight' => 1,
            ];
        }

        return $programs;
    }

    /**
     * Pick one location chain (barangay -> municipality -> province -> region)
     * per scholar.
     *
     * Every province is visited once before any province repeats, and the
     * municipality/barangay indexes rotate, so the 150 rows spread over all 17
     * regions and most of the 82 provinces instead of clustering in Region XI.
     *
     * @return array<int, object>
     */
    private function locationPicks(int $total): array
    {
        $rows = DB::table('barangays')
            ->join('municipalities', 'municipalities.id', '=', 'barangays.municipality_id')
            ->join('provinces', 'provinces.id', '=', 'municipalities.province_id')
            ->orderBy('provinces.id')
            ->orderBy('municipalities.id')
            ->orderBy('barangays.id')
            ->get([
                'barangays.id as barangay_id',
                'municipalities.id as municipality_id',
                'provinces.id as province_id',
                'provinces.region_id as region_id',
            ]);

        if ($rows->isEmpty()) {
            return [];
        }

        $provinceCities = $rows
            ->groupBy('province_id')
            ->shuffle()
            ->values()
            ->map(static fn ($provinceRows) => $provinceRows
                ->groupBy('municipality_id')
                ->shuffle()
                ->values());

        $picks = [];

        for ($index = 0; $index < $total; $index++) {
            $cities = $provinceCities[$index % $provinceCities->count()];
            $barangays = $cities[$index % $cities->count()]->shuffle()->values();

            $picks[] = $barangays[$index % $barangays->count()];
        }

        return $picks;
    }

    /**
     * Existing scholar names, so generated rows never collide with the
     * `unique_scholar_name` composite index.
     *
     * @return array<string, string> lower-cased full name => spas_no
     */
    private function existingNamesByFullName(): array
    {
        return Scholar::query()
            ->get(['first_name', 'middle_name', 'last_name', 'generational_suffix', 'spas_no'])
            ->mapWithKeys(fn (Scholar $scholar): array => [
                $this->fullNameKey(
                    (string) $scholar->first_name,
                    (string) $scholar->middle_name,
                    (string) $scholar->last_name,
                    $scholar->generational_suffix,
                ) => (string) $scholar->spas_no,
            ])
            ->all();
    }

    /**
     * Walk the name pools until a full name that is unused (in this run and in
     * the database under a different SPAS number) is found.
     *
     * @param  array<string, bool>  $usedNames
     * @param  array<string, string>  $existingNames
     * @return array{sex: string, first: string, middle: string, last: string, suffix: ?string}
     */
    private function buildName(int &$cursor, array &$usedNames, array $existingNames, string $spasNo): array
    {
        do {
            $sex = mt_rand(0, 1) === 0 ? 'Male' : 'Female';
            $firstNames = $sex === 'Male' ? self::MALE_FIRST_NAMES : self::FEMALE_FIRST_NAMES;

            $first = $firstNames[$cursor % count($firstNames)];
            $middle = self::MIDDLE_NAMES[intdiv($cursor, 5) % count(self::MIDDLE_NAMES)];
            $last = self::LAST_NAMES[intdiv($cursor, 3) % count(self::LAST_NAMES)];
            $suffix = self::SUFFIXES[$cursor % count(self::SUFFIXES)];

            $cursor++;
            $key = $this->fullNameKey($first, $middle, $last, $suffix);

            $takenByAnotherScholar = isset($existingNames[$key]) && $existingNames[$key] !== $spasNo;
        } while (isset($usedNames[$key]) || $takenByAnotherScholar);

        $usedNames[$key] = true;

        return [
            'sex' => $sex,
            'first' => $first,
            'middle' => $middle,
            'last' => $last,
            'suffix' => $suffix,
        ];
    }

    /**
     * Mirror the `unique_scholar_name` index (case-insensitive, trimmed).
     */
    private function fullNameKey(string $first, string $middle, string $last, ?string $suffix): string
    {
        return strtolower(implode('|', array_map(
            static fn (?string $part): string => trim((string) $part),
            [$first, $middle, $last, $suffix]
        )));
    }

    /**
     * @template T of array{weight: int}
     *
     * @param  array<int, T>  $items
     * @return T
     */
    private function weightedPick(array $items): array
    {
        $roll = mt_rand(1, array_sum(array_column($items, 'weight')));

        foreach ($items as $item) {
            $roll -= $item['weight'];

            if ($roll <= 0) {
                return $item;
            }
        }

        return $items[array_key_last($items)];
    }
}
