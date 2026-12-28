<?php

namespace App\Services\Scholar;

use App\Models\Scholar;
use Carbon\Carbon;

class ScholarProfileService
{
    public function getScholarProfileAsJSON(Scholar $scholar): string
    {
        $fullName = $scholar->getFullName();
        $school = $scholar->getSchoolAndCampus();

        $data = [
            'basic_information' => [
                'full_name' => $fullName,
                'last_name' => $scholar->last_name ?? null,
                'first_name' => $scholar->first_name ?? null,
                'middle_name' => $scholar->middle_name ?? null,
                'suffix' => $scholar->suffix ?: null,
            ],
            'scholarship_details' => [
                'spas_number' => $scholar->spas_no ?? null,
                'scholarship' => $scholar->scholarship->name ?? null,
                'program_type' => $scholar->scholarshipType->name ?? null,
                'year_of_award' => $scholar->year_of_award ?? null,
                'university_school' => $school ?: null,
                'degree_program' => $scholar->course->name ?? null,
                'clearance_status' => $scholar->clearanceStatus->name ?? 'Not Cleared',
                'clearance_date' => $scholar->clearance_date
                    ? Carbon::parse($scholar->clearance_date)->format('m/d/Y')
                    : null,
            ],
            'demographic_and_contact_information' => [
                'email_address' => $scholar->email_address ?? null,
                'contact_number' => $scholar->contact_number ?? null,
                'birthdate' => $scholar->birthdate
                    ? Carbon::parse($scholar->birthdate)->format('m/d/Y')
                    : null,
                'sex' => $scholar->sex ?? null,
                'region' => isset($scholar->region)
                    ? "{$scholar->region->name} ({$scholar->region->abbreviation})"
                    : null,
                'province' => $scholar->province->name ?? null,
                'municipality_city' => $scholar->municipality->name ?? null,
                'barangay_address' => $scholar->barangay->name ?? null,
                'street_lot' => $scholar->home_address ?: null,
            ],
            'metadata' => [
                'exported_at' => now()->toIso8601String(),
                'note' => 'Scholars on and before the 2010s are prone to have missing entries due to the type of data requested back then.',
            ],
        ];

        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function getScholarProfileAsTXT(Scholar $scholar): string
    {
        $fullName = $scholar->getFullName();
        $school = $scholar->getSchoolAndCampus();

        return implode("\n", [
            '======================================================================',
            '                       SCHOLAR PROFILE SUMMARY                        ',
            '======================================================================',
            '',
            '[ BASIC INFORMATION ]',
            '----------------------------------------------------------------------',
            str_pad('Full Name:', 21).$fullName,
            str_pad('Last Name:', 21).($scholar->last_name ?? 'N/A'),
            str_pad('First Name:', 21).($scholar->first_name ?? 'N/A'),
            str_pad('Middle Name:', 21).($scholar->middle_name ?? 'N/A'),
            str_pad('Suffix:', 21).($scholar->suffix ?: 'N/A'),
            '',
            '[ SCHOLARSHIP DETAILS ]',
            '----------------------------------------------------------------------',
            str_pad('SPAS Number:', 21).($scholar->spas_no ?? 'N/A'),
            str_pad('Scholarship', 21).($scholar->scholarship->name ?? 'N/A'),
            str_pad('Program Type:', 21).($scholar->scholarshipType->name ?? 'N/A'),
            str_pad('Year of Award:', 21).($scholar->year_of_award ?? 'N/A'),
            str_pad('University / School:', 21).($school),
            str_pad('Degree Program:', 21).($scholar->course->name ?? 'N/A'),
            str_pad('Clearance Status:', 21).($scholar->clearanceStatus->name ?? 'Not Cleared'),
            str_pad('Clearance Date:', 21).($scholar->clearance_date ? Carbon::parse($scholar->clearance_date)->format('m/d/Y') : 'N/A'),
            '',
            '[ DEMOGRAPHIC & CONTACT INFORMATION ]',
            '----------------------------------------------------------------------',
            str_pad('Email Address:', 21).($scholar->email_address ?? 'N/A'),
            str_pad('Contact Number:', 21).($scholar->contact_number ?? 'N/A'),
            str_pad('Birthdate:', 21).($scholar->birthdate ? Carbon::parse($scholar->birthdate)->format('m/d/Y') : 'N/A'),
            str_pad('Sex:', 21).($scholar->sex ?? 'N/A'),
            str_pad('Region:', 21).($scholar->region->name.'('.$scholar->region->abbreviation.')' ?? 'N/A'),
            str_pad('Province:', 21).($scholar->province->name ?? 'N/A'),
            str_pad('Municipality / City:', 21).($scholar->municipality->name ?? 'N/A'),
            str_pad('Barangay / Address:', 21).($scholar->barangay->name ?? 'N/A'),
            str_pad('Street / Lot:', 21).($scholar->home_address ?: 'N/A'),
            '',
            '======================================================================',
            str_pad('Exported At:', 21).now()->format('Y-m-d H:i:s T'),
            '======================================================================',
            '',
            'Note: Scholars on and before the 2010s are prone to have missing entries due to the type of data requested back then.',
        ]);
    }
}
