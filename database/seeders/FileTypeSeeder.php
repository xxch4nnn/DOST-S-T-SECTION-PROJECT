<?php

namespace Database\Seeders;

use App\Models\FileGroup;
use App\Models\FileType;
use App\Services\Documents\FileTypeMetadataService;
use Illuminate\Database\Seeder;

class FileTypeSeeder extends Seeder
{
    public function run(): void
    {
        $groupIds = FileGroup::query()
            ->pluck('id', 'slug')
            ->all();

        $scholarly = $groupIds['scholarly_documents'] ?? null;
        $admin = $groupIds['administrative_records'] ?? null;
        $financial = $groupIds['financial_reports'] ?? $admin;

        $types = [
            ['file_group_id' => $scholarly, 'name' => 'Scholarship Agreement'],
            ['file_group_id' => $scholarly, 'name' => 'Amendatory Agreement'],
            ['file_group_id' => $scholarly, 'name' => 'Information Sheet'],
            ['file_group_id' => $scholarly, 'name' => 'Prospectus'],
            ['file_group_id' => $scholarly, 'name' => 'Certificate of Registration'],
            ['file_group_id' => $scholarly, 'name' => 'Certificate of Grades'],
            ['file_group_id' => $scholarly, 'name' => 'PTP Documents'],
            ['file_group_id' => $scholarly, 'name' => 'Transcript of Records'],
            ['file_group_id' => $scholarly, 'name' => 'Graduate Data File'],
            ['file_group_id' => $scholarly, 'name' => 'Leave of Absence (LOA)'],
            ['file_group_id' => $scholarly, 'name' => 'Shifting or Transfer'],
            ['file_group_id' => $scholarly, 'name' => 'Clearance'],
            ['file_group_id' => $admin, 'name' => 'Memorandums'],
            ['file_group_id' => $financial, 'name' => 'Financial Reports'],
            ['file_group_id' => $admin, 'name' => 'Payrolls'],
            ['file_group_id' => $admin, 'name' => 'Endorsements'],
            ['file_group_id' => $admin, 'name' => 'Communications'],
        ];

        foreach ($types as $type) {
            FileType::updateOrCreate(
                ['name' => $type['name']],
                [
                    'file_group_id' => $type['file_group_id'],
                    'file_type_class' => FileTypeMetadataService::classForName($type['name']),
                ]
            );
        }
    }
}
