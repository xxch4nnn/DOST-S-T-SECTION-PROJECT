<?php

namespace App\Services\Documents;

use App\Models\DocumentMetadata\AmendatoryAgreementMetadata;
use App\Models\DocumentMetadata\CertificateOfGradesMetadata;
use App\Models\DocumentMetadata\CertificateOfRegistrationMetadata;
use App\Models\DocumentMetadata\ClearanceMetadata;
use App\Models\DocumentMetadata\CommunicationsMetadata;
use App\Models\DocumentMetadata\DocumentMetadata;
use App\Models\DocumentMetadata\EndorsementsMetadata;
use App\Models\DocumentMetadata\FinancialReportsMetadata;
use App\Models\DocumentMetadata\GraduateDataFileMetadata;
use App\Models\DocumentMetadata\InformationSheetMetadata;
use App\Models\DocumentMetadata\LeaveOfAbsenceMetadata;
use App\Models\DocumentMetadata\MemorandumsMetadata;
use App\Models\DocumentMetadata\PayrollsMetadata;
use App\Models\DocumentMetadata\ProspectusMetadata;
use App\Models\DocumentMetadata\PtpDocumentsMetadata;
use App\Models\DocumentMetadata\ScholarshipAgreementMetadata;
use App\Models\DocumentMetadata\ShiftingOrTransferMetadata;
use App\Models\DocumentMetadata\TranscriptOfRecordsMetadata;
use App\Models\DocumentVersion;
use App\Models\FileType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class FileTypeMetadataService
{
    public const TYPE_CLASSES = [
        'Scholarship Agreement' => ScholarshipAgreementMetadata::class,
        'Amendatory Agreement' => AmendatoryAgreementMetadata::class,
        'Information Sheet' => InformationSheetMetadata::class,
        'Prospectus' => ProspectusMetadata::class,
        'Certificate of Registration' => CertificateOfRegistrationMetadata::class,
        'Certificate of Grades' => CertificateOfGradesMetadata::class,
        'PTP Documents' => PtpDocumentsMetadata::class,
        'Transcript of Records' => TranscriptOfRecordsMetadata::class,
        'Graduate Data File' => GraduateDataFileMetadata::class,
        'Leave of Absence (LOA)' => LeaveOfAbsenceMetadata::class,
        'Shifting or Transfer' => ShiftingOrTransferMetadata::class,
        'Clearance' => ClearanceMetadata::class,
        'Memorandums' => MemorandumsMetadata::class,
        'Financial Reports' => FinancialReportsMetadata::class,
        'Payrolls' => PayrollsMetadata::class,
        'Endorsements' => EndorsementsMetadata::class,
        'Communications' => CommunicationsMetadata::class,
    ];

    public static function registry(): array
    {
        return [
            ScholarshipAgreementMetadata::class => [
                'table' => 'scholarship_agreement_metadata',
                'fields' => [],
            ],
            AmendatoryAgreementMetadata::class => [
                'table' => 'amendatory_agreement_metadata',
                'fields' => [],
            ],
            InformationSheetMetadata::class => [
                'table' => 'information_sheet_metadata',
                'fields' => [],
            ],
            ProspectusMetadata::class => [
                'table' => 'prospectus_metadata',
                'fields' => [],
            ],
            CertificateOfRegistrationMetadata::class => [
                'table' => 'certificate_of_registration_metadata',
                'fields' => [
                    ['field_name' => 'semester', 'datatype' => 'enum', 'values' => ['1st Semester', '2nd Semester', '3rd Semester', 'Off-Semester'], 'label' => 'Semester'],
                    ['field_name' => 'year', 'datatype' => 'int', 'label' => 'Year'],
                ],
            ],
            CertificateOfGradesMetadata::class => [
                'table' => 'certificate_of_grades_metadata',
                'fields' => [
                    ['field_name' => 'semester', 'datatype' => 'enum', 'values' => ['1st Semester', '2nd Semester', '3rd Semester', 'Off-Semester'], 'label' => 'Semester'],
                    ['field_name' => 'year', 'datatype' => 'int', 'label' => 'Year'],
                ],
            ],
            PtpDocumentsMetadata::class => [
                'table' => 'ptp_documents_metadata',
                'fields' => [],
            ],
            TranscriptOfRecordsMetadata::class => [
                'table' => 'transcript_of_records_metadata',
                'fields' => [],
            ],
            GraduateDataFileMetadata::class => [
                'table' => 'graduate_data_file_metadata',
                'fields' => [],
            ],
            LeaveOfAbsenceMetadata::class => [
                'table' => 'leave_of_absence_metadata',
                'fields' => [],
            ],
            ShiftingOrTransferMetadata::class => [
                'table' => 'shifting_or_transfer_metadata',
                'fields' => [],
            ],
            ClearanceMetadata::class => [
                'table' => 'clearance_metadata',
                'fields' => [],
            ],
            MemorandumsMetadata::class => [
                'table' => 'memorandums_metadata',
                'fields' => [
                    ['field_name' => 'series_number', 'datatype' => 'string', 'label' => 'Series Number'],
                    ['field_name' => 'subject', 'datatype' => 'string', 'label' => 'Subject'],
                ],
            ],
            FinancialReportsMetadata::class => [
                'table' => 'financial_reports_metadata',
                'fields' => [
                    ['field_name' => 'financial_report_type', 'datatype' => 'enum', 'values' => ['Annual', 'Semi-Annual', 'Quarterly', 'Monthly'], 'label' => 'Financial Report Type'],
                    ['field_name' => 'report_number', 'datatype' => 'string', 'label' => 'Report Number'],
                    ['field_name' => 'implementing_agency', 'datatype' => 'string', 'label' => 'Implementing Agency'],
                    ['field_name' => 'project', 'datatype' => 'string', 'label' => 'Project'],
                    ['field_name' => 'start_date', 'datatype' => 'date', 'label' => 'Start Date'],
                    ['field_name' => 'end_date', 'datatype' => 'date', 'label' => 'End Date'],
                ],
            ],
            PayrollsMetadata::class => [
                'table' => 'payrolls_metadata',
                'fields' => [
                    ['field_name' => 'payroll_number', 'datatype' => 'string', 'label' => 'Payroll Number'],
                    ['field_name' => 'cheque_number', 'datatype' => 'string', 'label' => 'Cheque Number'],
                ],
            ],
            EndorsementsMetadata::class => [
                'table' => 'endorsements_metadata',
                'fields' => [
                    ['field_name' => 'academic_year', 'datatype' => 'text', 'label' => 'Academic Year'],
                    ['field_name' => 'semester', 'datatype' => 'enum', 'values' => ['1st Semester', '2nd Semester', '3rd Semester', 'Off-Semester'], 'label' => 'Semester'],
                    ['field_name' => 'school_id', 'datatype' => 'int', 'label' => 'School', 'foreign_key' => 'schools'],
                ],
            ],
            CommunicationsMetadata::class => [
                'table' => 'communications_metadata',
                'fields' => [
                    ['field_name' => 'title', 'datatype' => 'string', 'label' => 'Title'],
                    ['field_name' => 'communication_type', 'datatype' => 'enum', 'values' => ['Outgoing', 'Incoming', 'Inter-office'], 'label' => 'Communication Type'],
                    ['field_name' => 'recipient_agency', 'datatype' => 'string', 'label' => 'Agency (Recipient)'],
                    ['field_name' => 'recipient_person', 'datatype' => 'string', 'label' => 'Recipient Person'],
                    ['field_name' => 'sender', 'datatype' => 'string', 'label' => 'Sender'],
                ],
            ],
        ];
    }

    public static function classForName(string $name): ?string
    {
        return self::TYPE_CLASSES[$name] ?? null;
    }

    public function classForFileType(FileType|int|string|null $fileType): ?string
    {
        $resolved = $this->resolveFileType($fileType);

        if (! $resolved) {
            return null;
        }

        $class = $resolved->file_type_class;

        return is_string($class) && $class !== '' ? $class : null;
    }

    public function isRegisteredFileType(FileType|int|string|null $fileType): bool
    {
        $class = $this->classForFileType($fileType);

        return $class !== null && array_key_exists($class, self::registry());
    }

    public function assertRegisteredFileType(FileType|int|string|null $fileType): string
    {
        $class = $this->classForFileType($fileType);

        if ($class === null || $class === '') {
            throw new InvalidArgumentException('The file type is not registered for typed metadata.');
        }

        if (! array_key_exists($class, self::registry())) {
            throw new InvalidArgumentException("The metadata class [{$class}] is not registered.");
        }

        $definition = self::registry()[$class];
        $table = $definition['table'];

        if (! Schema::hasTable($table)) {
            throw new InvalidArgumentException("The metadata table [{$table}] does not exist.");
        }

        if (! Schema::hasColumn($table, 'document_version_id')) {
            throw new InvalidArgumentException("The metadata table [{$table}] is missing its document_version_id column.");
        }

        foreach ($definition['fields'] as $field) {
            if (! Schema::hasColumn($table, $field['field_name'])) {
                throw new InvalidArgumentException("The metadata table [{$table}] is missing the [{$field['field_name']}] column.");
            }
        }

        return $class;
    }

    public function fields(FileType|int|string|null $fileType): array
    {
        $class = $this->classForFileType($fileType);

        if ($class === null) {
            return [];
        }

        $this->assertRegisteredFileType($fileType);

        return self::registry()[$class]['fields'];
    }

    public function schemasForFileTypes(iterable $fileTypes): array
    {
        $schemas = [];

        foreach ($fileTypes as $fileType) {
            $class = $this->classForFileType($fileType);

            if ($class === null || ! array_key_exists($class, self::registry())) {
                continue;
            }

            $this->assertRegisteredFileType($fileType);

            $fields = array_map(function (array $field): array {
                if (isset($field['foreign_key'])) {
                    $field['options'] = $this->optionsForField($field);
                }

                return $field;
            }, self::registry()[$class]['fields']);

            $schemas[$fileType->id] = [
                'class' => $class,
                'fields' => $fields,
            ];
        }

        return $schemas;
    }

    public function optionsForField(array $field): array
    {
        $table = $field['foreign_key'] ?? null;

        if (! is_string($table) || ! Schema::hasTable($table)) {
            return [];
        }

        $columns = ['id', 'name'];

        if (Schema::hasColumn($table, 'campus')) {
            $columns[] = 'campus';
        }

        return DB::table($table)
            ->orderBy('name')
            ->get($columns)
            ->map(static function ($row): array {
                $label = (string) $row->name;

                if (isset($row->campus) && $row->campus !== null && $row->campus !== '') {
                    $label .= ' ('.$row->campus.')';
                }

                return [
                    'id' => (int) $row->id,
                    'name' => $label,
                ];
            })
            ->all();
    }

    public function rulesForFileType(FileType|int|string|null $fileType, string $prefix = 'metadata'): array
    {
        $fields = $this->fields($fileType);
        $rules = [];

        foreach ($fields as $field) {
            $name = $field['field_name'];
            $key = $prefix === '' ? $name : $prefix.'.'.$name;
            $rules[$key] = $this->fieldRules($field);
        }

        return $rules;
    }

    public function validateMetadata(FileType|int|string $fileType, array $metadata): array
    {
        $fields = $this->fields($fileType);
        $allowed = array_column($fields, 'field_name');
        $unknown = array_values(array_diff(array_keys($metadata), $allowed));

        if (! empty($unknown)) {
            throw new InvalidArgumentException('Unknown metadata fields: '.implode(', ', $unknown).'.');
        }

        if (empty($fields)) {
            foreach ($metadata as $value) {
                if ($value !== null && $value !== '') {
                    throw new InvalidArgumentException('This file type does not accept metadata fields.');
                }
            }

            return [];
        }

        $validated = Validator::make($metadata, $this->rulesForFileType($fileType, ''))->validate();

        return $validated;
    }

    public function save(DocumentVersion $version, FileType|int|string $fileType, array $metadata = []): DocumentMetadata
    {
        $class = $this->assertRegisteredFileType($fileType);
        $definition = self::registry()[$class];
        $values = $this->validateMetadata($fileType, $metadata);

        $attributes = ['document_version_id' => $version->getKey()];

        foreach ($definition['fields'] as $field) {
            $name = $field['field_name'];
            $attributes[$name] = $values[$name] ?? null;
        }

        return $class::query()->updateOrCreate(
            ['document_version_id' => $version->getKey()],
            $attributes
        )->refresh();
    }

    public function saveForFileTypeId(DocumentVersion $version, int $fileTypeId, array $metadata = []): ?DocumentMetadata
    {
        $fileType = FileType::find($fileTypeId);

        if (! $fileType) {
            return null;
        }

        $class = $this->classForFileType($fileType);

        if ($class === null) {
            return null;
        }

        $this->assertRegisteredFileType($fileType);
        $fields = self::registry()[$class]['fields'];

        if (empty($fields)) {
            if ($this->hasMeaningfulMetadata($metadata)) {
                $this->validateMetadata($fileType, $metadata);
            }

            return $this->save($version, $fileType, []);
        }

        if (! $this->hasMeaningfulMetadata($metadata)) {
            return null;
        }

        return $this->save($version, $fileType, $metadata);
    }

    public function loadForVersion(DocumentVersion|int $version): ?DocumentMetadata
    {
        $versionModel = $version instanceof DocumentVersion
            ? $version
            : DocumentVersion::with('fileType')->find($version);

        if (! $versionModel) {
            return null;
        }

        $versionModel->loadMissing('fileType');
        $fileType = $versionModel->fileType;

        if (! $fileType) {
            return null;
        }

        $class = $this->classForFileType($fileType);

        if ($class === null || ! array_key_exists($class, self::registry())) {
            return null;
        }

        $this->assertRegisteredFileType($fileType);

        return $class::query()
            ->where('document_version_id', $versionModel->getKey())
            ->first();
    }

    public function values(DocumentVersion|int $version): array
    {
        $record = $this->loadForVersion($version);

        if (! $record) {
            return [];
        }

        $values = [];

        foreach (self::registry()[get_class($record)]['fields'] as $field) {
            $values[$field['field_name']] = $record->getAttribute($field['field_name']);
        }

        return $values;
    }

    public function loadForVersions(array $versionIds): array
    {
        $versionIds = array_values(array_unique(array_map('intval', $versionIds)));
        $versionIds = array_values(array_filter($versionIds, static fn (int $id): bool => $id > 0));

        if (empty($versionIds)) {
            return [];
        }

        $versions = DocumentVersion::with('fileType')
            ->whereIn('id', $versionIds)
            ->get();

        $byClass = [];

        foreach ($versions as $version) {
            $fileType = $version->fileType;

            if (! $fileType) {
                continue;
            }

            $class = $this->classForFileType($fileType);

            if ($class === null || ! array_key_exists($class, self::registry())) {
                continue;
            }

            $this->assertRegisteredFileType($fileType);
            $byClass[$class][] = (int) $version->getKey();
        }

        $results = [];

        foreach ($byClass as $class => $ids) {
            $records = $class::query()
                ->whereIn('document_version_id', $ids)
                ->get();

            foreach ($records as $record) {
                $values = [];

                foreach (self::registry()[$class]['fields'] as $field) {
                    $values[$field['field_name']] = $record->getAttribute($field['field_name']);
                }

                $results[(int) $record->document_version_id] = $values;
            }
        }

        return $results;
    }

    public function deleteForVersion(DocumentVersion|int $version): void
    {
        $record = $this->loadForVersion($version);

        if ($record) {
            $record->delete();
        }
    }

    public function replaceType(DocumentVersion $version, FileType|int|string $newFileType, array $metadata = []): ?DocumentMetadata
    {
        $newType = $this->resolveFileType($newFileType);

        if (! $newType) {
            throw new InvalidArgumentException('The new file type does not exist.');
        }

        $this->assertRegisteredFileType($newType);
        $this->deleteForVersion($version);
        $version->update(['file_type_id' => $newType->id]);

        return $this->save($version, $newType, $metadata);
    }

    private function resolveFileType(FileType|int|string|null $fileType): ?FileType
    {
        if ($fileType instanceof FileType) {
            return $fileType;
        }

        if ($fileType === null || $fileType === '') {
            return null;
        }

        if (! is_numeric($fileType)) {
            throw new InvalidArgumentException('The file type identifier is invalid.');
        }

        return FileType::find((int) $fileType);
    }

    private function fieldRules(array $field): array
    {
        return match ($field['datatype']) {
            'enum' => ['required', Rule::in($field['values'] ?? [])],
            'int', 'integer', 'number' => isset($field['foreign_key'])
                ? ['required', 'integer', Rule::exists($field['foreign_key'], 'id')]
                : ['required', 'integer'],
            'date' => ['required', 'date'],
            'text' => ['required', 'string'],
            default => ['required', 'string', 'max:255'],
        };
    }

    private function hasMeaningfulMetadata(array $metadata): bool
    {
        foreach ($metadata as $key => $value) {
            if ($value !== null && $value !== '') {
                return true;
            }
        }

        return false;
    }
}
