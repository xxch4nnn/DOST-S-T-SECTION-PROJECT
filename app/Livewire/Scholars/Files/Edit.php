<?php

namespace App\Livewire\Scholars\Files;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\FileType;
use App\Models\Scholar;
use App\Services\Documents\FileTypeMetadataService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

class Edit extends Component
{
    use WithFileUploads;

    #[Url]
    public $return_url = '/scholars';

    public $file_type_id = '';

    public $file_name = '';

    public $mime_type = '';

    public $file_size = '';

    public array $metadata = [];

    public ?string $date_issued = null;

    public ?string $date_received = null;

    public Scholar $scholar;

    public Document $document;

    public $compiledFile;

    public function mount(Scholar $scholar, Document $document): void
    {
        $this->scholar = $scholar;
        $this->document = $document;
        $this->document->load('currentVersion.fileType');

        $version = $this->document->currentVersion;
        $this->metadata = $version
            ? app(FileTypeMetadataService::class)->values($version)
            : [];
        $this->date_issued = $this->normalizeDate($this->document->date_issued);
        $this->date_received = $this->normalizeDate($this->document->date_received);

        $this->file_type_id = $version?->file_type_id;
        $this->file_name = $version?->original_filename ?? $version?->stored_filename;
        $this->mime_type = $version?->mime_type;
        $this->file_size = $version?->file_size_bytes;
    }

    #[Computed]
    public function fileTypes()
    {
        return FileType::whereHas('fileGroup', function ($q) {
            $q->where('slug', 'scholarly_documents');
        })->orderBy('name', 'asc')->get();
    }

    #[Computed]
    public function metadataSchemas(): array
    {
        return app(FileTypeMetadataService::class)->schemasForFileTypes($this->fileTypes);
    }

    public function saveCompiledPdf(string $base64Data, string $filename = '')
    {
        @ini_set('memory_limit', '512M');

        $this->date_issued = $this->date_issued === '' ? null : $this->date_issued;
        $this->date_received = $this->date_received === '' ? null : $this->date_received;

        $this->validate([
            'file_type_id' => 'required|exists:file_types,id',
            'file_name' => [
                'required',
                'string',
                'max:255',
                function ($attribute, $value, $fail) {
                    $exists = DocumentVersion::whereHas('document', function ($query) {
                        $query->where('documentable_type', Scholar::class)
                            ->where('documentable_id', $this->scholar->id)
                            ->where('uuid', '!=', $this->document->uuid);
                    })->where('original_filename', $value)->exists();

                    if ($exists) {
                        $fail("The document name '{$value}' is already used by another file for this scholar.");
                    }
                },
            ],
            'date_issued' => ['nullable', 'date'],
            'date_received' => ['nullable', 'date'],
        ]);

        $service = app(FileTypeMetadataService::class);
        $fileType = FileType::find($this->file_type_id);

        try {
            $service->assertRegisteredFileType($fileType);
            $validatedMetadata = $service->validateMetadata($fileType, $this->metadata);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'metadata' => $e->getMessage(),
            ]);
        } catch (ValidationException $e) {
            $errors = [];

            foreach ($e->errors() as $field => $messages) {
                $errors['metadata.'.$field] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }

        if (str_contains($base64Data, ',')) {
            $base64Data = substr($base64Data, strpos($base64Data, ',') + 1);
        }

        $pdfContent = base64_decode($base64Data);
        unset($base64Data);

        if (! $pdfContent || strlen($pdfContent) === 0) {
            session()->flash('error', 'Failed to decode compiled PDF binary payload.');

            return;
        }

        $storedFilename = (string) Str::uuid().'.pdf';
        $typeFolder = Str::slug($fileType->name, '_');
        $relativePath = 'documents/'.$typeFolder.'/'.$storedFilename;

        DB::transaction(function () use ($filename, $storedFilename, $relativePath, &$pdfContent, $service, $fileType, $validatedMetadata) {
            Storage::disk('local')->put($relativePath, $pdfContent);

            $this->document->update([
                'date_issued' => $this->date_issued,
                'date_received' => $this->date_received,
            ]);

            $nextVersion = ((int) $this->document->versions()->max('version_number')) + 1;

            $newVersion = $this->document->versions()->create([
                'file_type_id' => $this->file_type_id,
                'original_filename' => $this->file_name ?: $filename,
                'stored_filename' => $storedFilename,
                'file_path' => $relativePath,
                'mime_type' => 'application/pdf',
                'file_size_bytes' => strlen($pdfContent),
                'version_number' => $nextVersion,
                'uploaded_by' => auth()->id(),
            ]);

            $service->save($newVersion, $fileType, $validatedMetadata);

            $this->document->forceFill(['latest_version_id' => $newVersion->id])->save();
            $this->document->load('currentVersion.fileType');
        });

        unset($pdfContent);

        session()->flash('success', 'Document updated and saved successfully!');

        return redirect($this->return_url.'?open_scholar='.$this->scholar->id);
    }

    private function normalizeDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return substr((string) $value, 0, 10);
    }

    public function render()
    {
        return view('livewire.scholars.files.edit')->layout('layouts.app');
    }
}
