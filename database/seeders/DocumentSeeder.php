<?php

namespace Database\Seeders;

use App\Models\Document;
use App\Models\FileType;
use App\Models\Scholar;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DocumentSeeder extends Seeder
{
    public function run(): void
    {
        $seeder_file_path = database_path('sample_pdfs');
        $groups = [
            [
                'file_path' => $seeder_file_path.'/Certificate_Of_Registration/MACLANG_COR 3rd Year 2nd Sem.pdf',
                'scholar_id' => 1,
                'file_type' => 'Certificate of Registration',
                'date_issued' => '2026-01-12',
                'date_received' => '2026-01-12',
                'metadata' => [
                    'semester' => '2nd Semester',
                    'year' => 2026,
                ],
            ],
            [
                'file_path' => $seeder_file_path.'/Certificate_Of_Registration/MACLANG_COR 3rd Year 3rd Sem.pdf',
                'scholar_id' => 1,
                'file_type' => 'Certificate of Registration',
                'date_issued' => '2026-06-10',
                'date_received' => '2026-01-12',
                'metadata' => [
                    'semester' => 'Off-Semester',
                    'year' => 2026,
                ],
            ],
            [
                'file_path' => $seeder_file_path.'/Certificate_Of_Grades/MACLANG_COG_1st Year 1st Sem.pdf',
                'scholar_id' => 1,
                'file_type' => 'Certificate of Grades',
                'date_issued' => '2026-07-28',
                'date_received' => '2026-01-12',
                'metadata' => [
                    'semester' => '1st Semester',
                    'year' => 2023,
                ],
            ],
            [
                'file_path' => $seeder_file_path.'/Certificate_Of_Grades/MACLANG_COG_3rd Year 2nd Sem.pdf',
                'scholar_id' => 1,
                'file_type' => 'Certificate of Grades',
                'date_issued' => '2026-07-28',
                'date_received' => '2026-01-12',
                'metadata' => [
                    'semester' => '2nd Semester',
                    'year' => 2026,
                ],
            ],
            [
                'file_path' => $seeder_file_path.'/Certificate_Of_Grades/Memo-20260508-02-Conduct-of-Special-Internal-Elections-for-Clubs-and-Organizations (1).pdf',
                'scholar_id' => 1,
                'file_type' => 'Memorandums',
                'date_issued' => '2026-05-08',
                'date_received' => '2026-01-12',
                'metadata' => [
                    'series_number' => '20260508',
                    'subject' => 'Conduct of Special Internal Elections for Clubs and Organizations',
                ],
            ],
            [
                'file_path' => $seeder_file_path.'/Certificate_Of_Grades/TestToDelete.pdf',
                'scholar_id' => 1,
                'file_type' => 'Certificate of Grades',
                'date_issued' => '2026-07-28',
                'date_received' => '2026-01-12',
                'metadata' => [
                    'semester' => '2nd Semester',
                    'year' => 2026,
                ],
            ],
        ];

        foreach ($groups as $group) {
            $sourcePath = $group['file_path'];
            if (! file_exists($sourcePath)) {
                continue;
            }

            $fileName = basename($sourcePath);
            $fileSize = filesize($sourcePath);
            $mimeType = 'application/pdf';

            $typeName = $group['file_type'];

            $extension = pathinfo($sourcePath, PATHINFO_EXTENSION);
            $uuid = (string) Str::uuid();
            $uuidName = $uuid.'.'.$extension;
            $destinationRelativePath = 'documents/'.str_replace(' ', '_', $typeName).'/'.$uuidName;
            Storage::disk('local')->put($destinationRelativePath, file_get_contents($sourcePath));

            $fileType = FileType::where('name', $typeName)->first();
            $fileTypeId = $fileType ? $fileType->id : 1;

            $user = User::where('email', 'a@a')->first() ?? User::first();
            $uploaderId = $user ? $user->id : 1;

            Document::createWithInitialVersion(
                [
                    'uuid' => $uuid,
                    'documentable_type' => Scholar::class,
                    'documentable_id' => (string) $group['scholar_id'],
                    'date_issued' => $group['date_issued'],
                    'date_received' => $group['date_received'],
                    'status' => 'active',
                ],
                [
                    'file_type_id' => $fileTypeId,
                    'original_filename' => $fileName,
                    'stored_filename' => $uuidName,
                    'file_path' => $destinationRelativePath,
                    'mime_type' => $mimeType,
                    'file_size_bytes' => $fileSize,
                    'version_number' => 1,
                    'uploaded_by' => $uploaderId,
                    'metadata' => $group['metadata'] ?? [],
                ]
            );
        }
    }
}
