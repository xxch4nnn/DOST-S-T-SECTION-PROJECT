<?php

namespace App\Livewire\Scholars;

use App\Models\ClearanceStatus;
use App\Models\Course;
use App\Models\Document;
use App\Models\FileType;
use App\Models\Region;
use App\Models\Scholar;
use App\Models\Scholarship;
use App\Models\ScholarshipType;
use App\Models\School;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Auth;

class Edit extends Component
{
    use AuthorizesRequests;
    use WithFileUploads;

    public $scholar;

    public $pendingUpload = null;

    public $pendingUploads = [];

    // Scholar form fields
    public string $first_name = '';

    public ?string $middle_name = '';

    public string $last_name = '';

    public ?string $generational_suffix = '';

    public string $year_of_award = '2023';

    public $scholarship_id = '';

    public $scholarship_type_id = '';

    public string $spas_no = '';

    public string $sex = 'Male';

    public ?string $birthdate = '';

    public string $contact_number = '';

    public string $email_address = '';

    public $school_id = '';

    public $course_id = '';

    public string $barangay = '';

    public string $municipality = '';

    public string $district = '';

    public string $province = '';
    
    public $home_address = '';

    public $region_id = '';
    public $province_id = '';
    public $municipality_id = '';
    public $barangay_id = '';


    public $clearance_status_id = '';

    public ?string $clearance_date = '';

    public function mount(int|string|Scholar $scholar): void
    {
        if ($scholar instanceof Scholar) {
            $this->scholar = $scholar;
        } else {
            $this->scholar = Scholar::findOrFail($scholar);
        }

        $array = $this->scholar->toArray();
        foreach ($array as $key => $value) {
            $array[$key] = $value ?? '';
        }

        $this->fill($array);

        // Auto-resolve dropdown IDs if string names exist
        if ($this->region_id && $this->province) {
            $p = \App\Models\Province::where('region_id', $this->region_id)->where('name', $this->province)->first();
            if ($p) {
                $this->province_id = $p->id;
                if ($this->municipality) {
                    $m = \App\Models\Municipality::where('province_id', $p->id)->where('name', $this->municipality)->first();
                    if ($m) {
                        $this->municipality_id = $m->id;
                        if ($this->barangay) {
                            $b = \App\Models\Barangay::where('municipality_id', $m->id)->where('name', $this->barangay)->first();
                            if ($b) {
                                $this->barangay_id = $b->id;
                            }
                        }
                    }
                }
            }
        }
    }

    public function updatedRegionId($value): void
    {
        $this->updateProvince();
    }

    public function updatedProvinceId($value): void
    {
        $this->updateMunicipality();
    }

    public function updatedMunicipalityId($value): void
    {
        $this->updateBarangay();
    }

    public function updatedBarangayId($value): void
    {
        if ($this->barangay_id) {
            $b = \App\Models\Barangay::find($this->barangay_id);
            if ($b) {
                $this->barangay = $b->name;
            }
        }
    }

    public function updateProvince(): void
    {
        if (!$this->region_id) {
            $this->province_id = '';
            $this->province = '';
            $this->municipality_id = '';
            $this->municipality = '';
            $this->barangay_id = '';
            $this->barangay = '';
            return;
        }

        $availableProvinces = \App\Models\Province::where('region_id', $this->region_id)->get();
        if ($this->province_id && !$availableProvinces->contains('id', (int) $this->province_id)) {
            $this->province_id = '';
            $this->province = '';
        } elseif ($this->province_id) {
            $p = $availableProvinces->firstWhere('id', (int) $this->province_id);
            if ($p) {
                $this->province = $p->name;
            }
        }
        $this->updateMunicipality();
    }

    public function updateMunicipality(): void
    {
        if (!$this->province_id) {
            $this->municipality_id = '';
            $this->municipality = '';
            $this->barangay_id = '';
            $this->barangay = '';
            return;
        }

        $p = \App\Models\Province::find($this->province_id);
        if ($p) {
            $this->province = $p->name;
        }

        $availableMunicipalities = \App\Models\Municipality::where('province_id', $this->province_id)->get();
        if ($this->municipality_id && !$availableMunicipalities->contains('id', (int) $this->municipality_id)) {
            $this->municipality_id = '';
            $this->municipality = '';
        } elseif ($this->municipality_id) {
            $m = $availableMunicipalities->firstWhere('id', (int) $this->municipality_id);
            if ($m) {
                $this->municipality = $m->name;
            }
        }
        $this->updateBarangay();
    }

    public function updateBarangay(): void
    {
        if (!$this->municipality_id) {
            $this->barangay_id = '';
            $this->barangay = '';
            return;
        }

        $m = \App\Models\Municipality::find($this->municipality_id);
        if ($m) {
            $this->municipality = $m->name;
        }

        $availableBarangays = \App\Models\Barangay::where('municipality_id', $this->municipality_id)->get();
        if ($this->barangay_id && !$availableBarangays->contains('id', (int) $this->barangay_id)) {
            $this->barangay_id = '';
            $this->barangay = '';
        } elseif ($this->barangay_id) {
            $b = $availableBarangays->firstWhere('id', (int) $this->barangay_id);
            if ($b) {
                $this->barangay = $b->name;
            }
        }
    }

    public function save()
    {
        if ($this->birthdate === '' || (is_string($this->birthdate) && trim($this->birthdate) === '')) {
            $this->birthdate = null;
        }

        if ($this->clearance_date === '' || (is_string($this->clearance_date) && trim($this->clearance_date) === '')) {
            $this->clearance_date = null;
        }

        $validationArray = [
            // Basic Information
            'first_name' => 'required|string|max:100',
            'middle_name' => 'nullable|string|max:100',
            'last_name' => 'required|string|max:100',
            'generational_suffix' => 'nullable|string|max:5',
            
            // Scholarship Details
            'spas_no' => 'nullable|string|max:50|unique:scholars,spas_no,'.$this->scholar->id,
            'scholarship_id' => 'required|exists:scholarships,id',
            'scholarship_type_id' => 'required|exists:scholarship_types,id',
            'year_of_award' => 'required|integer',
            'school_id' => 'required|exists:schools,id',
            'course_id' => 'nullable|exists:courses,id',
            'clearance_status_id' => 'required|exists:clearance_statuses,id',

            // Demographic and Contact Information
            'region_id' => 'required|exists:regions,id',
            'province_id' => 'nullable|exists:provinces,id',
            'municipality_id' => 'nullable|exists:municipalities,id',
            'barangay_id' => 'nullable|exists:barangays,id',
            'home_address' => 'nullable|string|max:200',

            'birthdate' => 'nullable|date',
            'sex' => 'nullable|string|in:Male,Female',
            'contact_number' => 'required|string|max:11|unique:scholars,contact_number,'.$this->scholar->id,
            'email_address' => 'nullable|email|max:70|unique:scholars,email_address,'.$this->scholar->id,
        ];

        if ($this->clearance_status_id == 2){
            $validationArray['clearance_date'] = 'sometimes|nullable|date';
        } 

        $validated = $this->validate($validationArray);

        // Clean up empty optional fields (convert "" or empty strings to null for MySQL)
        foreach ($validated as $key => $value) {
            if ($value === '' || (is_string($value) && trim($value) === '')) {
                $validated[$key] = null;
            }
        }

        // Updates the information of a scholar
        if ($this->scholar->exists) {
            $this->scholar->update($validated);
        } else {
            $this->scholar = Scholar::create($validated);
        }

        session()->flash('swal_success', 'Scholar updated successfully.');

        // dd($this->scholar);

        return $this->redirect(route('scholars.index', ['open_scholar' => $this->scholar->id]), navigate: true);
    }

    public function render()
    {
        $provinces = $this->region_id
            ? \App\Models\Province::where('region_id', $this->region_id)->orderBy('name')->get()
            : collect();

        $municipalities = $this->province_id
            ? \App\Models\Municipality::where('province_id', $this->province_id)->orderBy('name')->get()
            : collect();

        $barangays = $this->municipality_id
            ? \App\Models\Barangay::where('municipality_id', $this->municipality_id)->orderBy('name')->get()
            : collect();

        return view('livewire.scholars.edit', [
            'scholarships' => Scholarship::all(),
            'scholarshipTypes' => ScholarshipType::all(),
            'schools' => School::orderBy('name')->get(),
            'courses' => Course::orderBy('name')->get(),
            'regions' => Region::orderBy('abbreviation')->get(),
            'provinces' => $provinces,
            'municipalities' => $municipalities,
            'barangays' => $barangays,
            'clearanceStatuses' => ClearanceStatus::all(),
            'availableFileTypes' => FileType::orderBy('name')->get(),
        ])->layout('layouts.app');
    }
}
