<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Temporary Scholar Information Sheet — {{ $scholar->last_name }}, {{ $scholar->first_name }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 14mm 16mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 11px;
            line-height: 1.4;
            color: #1f2937;
            background-color: #ffffff;
        }

        .sheet-wrapper {
            width: 100%;
        }

        /* Official DOST-SEI Header */
        .dost-header-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2.5px solid #052c65;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }

        .dost-header-table td {
            vertical-align: middle;
            padding-bottom: 10px;
        }

        .logo-cell {
            width: 62px;
            padding-right: 12px;
        }

        .logo-img {
            width: 54px;
            height: 54px;
            display: block;
        }

        .agency-kicker {
            font-size: 8.5px;
            text-transform: uppercase;
            letter-spacing: 0.7px;
            color: #4b5563;
            margin: 0 0 1px 0;
        }

        .agency-title {
            font-size: 13px;
            font-weight: 700;
            color: #052c65;
            letter-spacing: 0.3px;
            margin: 0 0 2px 0;
        }

        .agency-subtitle {
            font-size: 9.5px;
            font-weight: 600;
            color: #0077cc;
            margin: 0;
        }

        .doc-title-cell {
            text-align: right;
            width: 210px;
        }

        .temp-pill {
            display: inline-block;
            background-color: #e6f2ff;
            color: #052c65;
            border: 1px solid #b6d4fe;
            font-size: 8px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            padding: 2px 8px;
            border-radius: 10px;
            margin-bottom: 4px;
        }

        .sheet-main-title {
            font-size: 13px;
            font-weight: 700;
            color: #111827;
            letter-spacing: 0.4px;
            text-transform: uppercase;
            margin: 0;
        }

        /* Scholar Identity Summary Header */
        .scholar-hero-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }

        .scholar-hero-table td {
            vertical-align: middle;
        }

        .scholar-name {
            font-size: 17px;
            font-weight: 700;
            color: #111827;
            margin: 0 0 2px 0;
        }

        .scholar-spas {
            font-size: 10.5px;
            color: #374151;
            margin: 0;
        }

        .scholar-spas strong {
            color: #111827;
        }

        .status-cell {
            text-align: right;
            width: 140px;
        }

        .status-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 999px;
            font-size: 9.5px;
            font-weight: 700;
            letter-spacing: 0.3px;
        }

        .status-badge--cleared {
            background-color: #d1e7dd;
            color: #0f5132;
            border: 1px solid #badbcc;
        }

        .status-badge--not-cleared {
            background-color: #f8d7da;
            color: #842029;
            border: 1px solid #f5c2c7;
        }

        /* Main Boxed Container (Format Inspired by Formal Info Sheet) */
        .info-sheet-box {
            width: 100%;
            border: 1.25px solid #9ca3af;
            border-collapse: collapse;
        }

        .box-banner-row th {
            background-color: #052c65;
            color: #ffffff;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.9px;
            text-align: center;
            padding: 6px 10px;
            border-bottom: 1px solid #052c65;
        }

        .section-header-row th {
            background-color: #e9eff6;
            color: #052c65;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            text-align: left;
            padding: 6px 12px;
            border-top: 1px solid #9ca3af;
            border-bottom: 1px solid #cbd5e1;
        }

        /* 2-Column Data Grid Inside Each Section */
        .section-body-cell {
            padding: 10px 14px 8px 14px;
            background-color: #ffffff;
        }

        .fields-grid-table {
            width: 100%;
            border-collapse: collapse;
        }

        .fields-grid-table td {
            width: 50%;
            vertical-align: top;
            padding: 0 10px 10px 0;
        }

        .fields-grid-table td.col-right {
            padding: 0 0 10px 10px;
        }

        .fields-grid-table tr.last-row td {
            padding-bottom: 2px;
        }

        .field-label {
            display: block;
            font-size: 8.5px;
            font-weight: 600;
            color: #6b7280;
            text-transform: uppercase;
            letter-spacing: 0.35px;
            margin-bottom: 2px;
        }

        .field-value {
            display: block;
            font-size: 11px;
            font-weight: 700;
            color: #111827;
            word-wrap: break-word;
        }

        .field-value--muted {
            color: #6b7280;
            font-weight: 600;
        }

        /* Historical / Temporary Disclaimer Box */
        .notice-box {
            margin-top: 12px;
            padding: 8px 11px;
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-left: 3.5px solid #0099ff;
            font-size: 9px;
            color: #475569;
            line-height: 1.45;
        }

        .notice-box strong {
            color: #052c65;
        }

        /* Footer */
        .sheet-footer-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 14px;
            border-top: 1px solid #d1d5db;
        }

        .sheet-footer-table td {
            padding-top: 6px;
            font-size: 8.5px;
            color: #6b7280;
        }

        .sheet-footer-table td.text-right {
            text-align: right;
        }

        @media print {
            body {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>

<body>
    @php
        // Resolve DOST-SEI logo as an embedded PNG data URI so both DomPDF and browsers render it cleanly.
        $logoDataUri = public_path('DostSEILogo.png');

        $suffix = $scholar->generational_suffix ?? null;
        $givenNames = trim(implode(' ', array_filter([
            $scholar->first_name,
            $scholar->middle_name,
            $suffix,
        ])));
        $fullName = $scholar->last_name
            ? ($givenNames !== '' ? "{$scholar->last_name}, {$givenNames}" : $scholar->last_name)
            : ($givenNames ?: '—');

        $clearanceStatus = $scholar->clearanceStatus?->name ?? 'Not Cleared';
        $isCleared = in_array(strtolower($clearanceStatus), ['clear', 'cleared'], true);

        $birthdateFormatted = $scholar->birthdate
            ? \Carbon\Carbon::parse($scholar->birthdate)->format('m-d-Y')
            : '—';

        $clearanceDateFormatted = $scholar->clearance_date
            ? \Carbon\Carbon::parse($scholar->clearance_date)->format('d-m-Y')
            : ($isCleared ? '—' : 'None (Not Cleared)');

        $schoolDisplay = '—';
        if ($scholar->school) {
            $schoolDisplay = $scholar->school->name;
            if (!empty($scholar->school->campus)) {
                $campus = str_contains($scholar->school->campus, 'Campus')
                    ? $scholar->school->campus
                    : $scholar->school->campus . ' Campus';
                $schoolDisplay .= " ({$campus})";
            }
        }

        $regionDisplay = '—';
        if ($scholar->region) {
            $regionDisplay = $scholar->region->abbreviation
                ? "{$scholar->region->abbreviation} — {$scholar->region->name}"
                : $scholar->region->name;
        }
    @endphp

    <div class="sheet-wrapper">
        {{-- DOST-SEI Official Header --}}
        <table class="dost-header-table">
            <tr>
                @if ($logoDataUri)
                    <td class="logo-cell">
                        <img src="{{ $logoDataUri }}" alt="DOST-SEI Logo" class="logo-img">
                    </td>
                @endif
                <td>
                    <p class="agency-kicker">Republic of the Philippines</p>
                    <p class="agency-title">DEPARTMENT OF SCIENCE AND TECHNOLOGY</p>
                    <p class="agency-subtitle">Science Education Institute &bull; Regional Office XI (Davao Region)</p>
                </td>
                <td class="doc-title-cell">
                    <span class="temp-pill">Temporary Info Sheet</span>
                    <p class="sheet-main-title">Scholar Information Sheet</p>
                </td>
            </tr>
        </table>

        {{-- Scholar Summary Banner (Name, SPAS ID, Clearance Status) --}}
        <table class="scholar-hero-table">
            <tr>
                <td>
                    <h1 class="scholar-name">{{ $fullName }}</h1>
                    <p class="scholar-spas">
                        <strong>SPAS ID:</strong> {{ $scholar->spas_no ?: '—' }}
                    </p>
                </td>
                <td class="status-cell">
                    <span class="status-badge {{ $isCleared ? 'status-badge--cleared' : 'status-badge--not-cleared' }}">
                        {{ $clearanceStatus }}
                    </span>
                </td>
            </tr>
        </table>

        {{-- Structured 3-Group Information Box --}}
        <table c lass="info-sheet-box">
            <tr class="box-banner-row">
                <th>Scholar Information Record</th>
            </tr>

            {{-- Group 1: Personal Information --}}
            <tr class="section-header-row">
                <th>1. Personal Information</th>
            </tr>
            <tr>
                <td class="section-body-cell">
                    <table class="fields-grid-table">
                        <tr>
                            <td>
                                <span class="field-label">First Name</span>
                                <span class="field-value">{{ $scholar->first_name ?: '—' }}</span>
                            </td>
                            <td class="col-right">
                                <span class="field-label">Middle Name</span>
                                <span class="field-value">{{ $scholar->middle_name ?: '—' }}</span>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <span class="field-label">Last Name</span>
                                <span class="field-value">{{ $scholar->last_name ?: '—' }}</span>
                            </td>
                            <td class="col-right">
                                <span class="field-label">Suffix</span>
                                <span class="field-value">{{ $suffix ?: '—' }}</span>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <span class="field-label">Birthdate (MM-DD-YYYY)</span>
                                <span class="field-value">{{ $birthdateFormatted }}</span>
                            </td>
                            <td class="col-right">
                                <span class="field-label">Sex</span>
                                <span class="field-value">{{ $scholar->sex ?: '—' }}</span>
                            </td>
                        </tr>
                        <tr class="last-row">
                            <td>
                                <span class="field-label">Contact Number</span>
                                <span class="field-value">{{ $scholar->contact_number ?: '—' }}</span>
                            </td>
                            <td class="col-right">
                                <span class="field-label">Email Address</span>
                                <span class="field-value">{{ $scholar->email_address ?: '—' }}</span>
                            </td>
                        </tr>
                        </ta ble>
                </td>
            </tr>

            {{-- Group 2: Sc holarship Information --}}
            <tr class="secti   on-header-row">
                <th>2. Scholarsh ip Information</th>
            </tr>
            <tr>
                <td clas s="section-body-cell">
                    <table class="fields-grid-table">
                        <tr>
                            <td>
                                <span class="field-label">Year of Award</span>
                                <span class="field-value">{{ $scholar->year_of_award ?: '—' }}</span>
                            </td>
                            <td class="col-right">
                                <span class="field-label">SPAS ID</span>
                                <span class="field-value">{{ $scholar->spas_no ?: '—' }}</span>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <span class="field-label">Scholarship Program</span>
                                <span class="field-value">{{ $scholar->scholarship?->name ?? '—' }}</span>
                            </td>
                            <td class="col-right">
                                <span class="field-label">Scholarship Program Type</span>
                                <span class="field-value">{{ $scholar->scholarshipType?->name ?? '—' }}</span>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <span class="field-label">School / University</span>
                                <span class="field-value">{{ $schoolDisplay }}</span>
                            </td>
                            <td class="col-right">
                                <span class="field-label">Course / Degree Program</span>
                                <span class="field-value">{{ $scholar->course?->name ?? '—' }}</span>
                            </td>
                        </tr>
                        <tr class="last-row">
                            <td>
                                <span class="field-label">Clearance Status</span>
                                <span class="field-value">{{ $clearanceStatus }}</span>
                            </td>
                            <td class="col-right">
                                <span class="field-label">Clearance Date (DD-MM-YYYY)</span>
                                <span class="field-value {{ $scholar->clearance_date ? '' : 'field-value--muted' }}">
                                    {{ $clearanceDateFormatted }}
                                </span>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>

            {{-- Group 3: Addres s --}}
            <tr class="section-h  eader-row">
                <th>3. Address</th>
            </tr>
            <tr>
                <td class="section-body-cell">
                    <table class="fields-grid-table">
                        <tr>
                            <td>
                                <span class="field-label">Barangay</span>
                                <span class="field-value">{{ $scholar->barangay?->name ?? '—' }}</span>
                            </td>
                            <td class="col-right">
                                <span class="field-label">Municipality / City</span>
                                <span class="field-value">{{ $scholar->municipality?->name ?? '—' }}</span>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <span class="field-label">District / Street / Home Address</span>
                                <span class="field-value">{{ $scholar->home_address ?: '—' }}</span>
                            </td>
                            <td class="col-right">
                                <span class="field-label">Province</span>
                                <span class="field-value">{{ $scholar->province?->name ?? '—' }}</span>
                            </td>
                        </tr>
                        <tr class="last-row">
                            <td colspan="2" style="width: 100%; padding-right: 0;">
                                <span class="field-label">Region</span>
                                <span class="field-value">{{ $regionDisplay }}</span>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        {{-- Note for legacy /pre-2010s records --}}
        <div class="notice-box">
            <strong>Notice:</strong> This temporary Scholar Information Sheet was automatically generated from the
            DOSTorage database because no uploaded Info Sheet document is on file. Scholars awarded on or before the
            2010s may show <em>&ldquo;&mdash;&rdquo;</em> for fields that were not collected in legacy records.
        </div>

        {{-- Footer --}}
        <table c lass="sheet-footer-table">
            <tr>
                <td>Temporary Scholar Information Sheet &bull; DOST-SEI Region XI (DOSTorage)</td>
                <td class="text-right">Generated: {{ now('Asia/Manila')->format('M d, Y h:i A') }} (PHT)</td>
            </tr>
        </table>
    </div>


</body>

</html>