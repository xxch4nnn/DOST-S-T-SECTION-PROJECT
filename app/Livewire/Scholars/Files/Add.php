<?php

namespace App\Livewire\Scholars\Files;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\FileType;
use App\Models\Scholar;
use App\Services\Documents\FileTypeMetadataService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class Add extends Component
{
    use WithFileUploads;

    #[Url]
    public $return_url = '/scholars';

    public $file_type_id = '';

    public $file_name = '';

    public ?TemporaryUploadedFile $compiledPdf = null;

    public ?string $date_issued = null;

    public ?string $date_received = null;

    public array $metadata = [];

    public ?Scholar $scholar;

    public function mount(Scholar $scholar): void
    {
        $this->date_issued = null;
        $this->date_received = null;
        $this->metadata = [];
        $this->compiledPdf = null;
        $this->file_type_id = -1;
        $this->file_name = '';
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

    public function saveCompiledPdf(string $file_name = '')
    {
        @ini_set('memory_limit', '512M');

        if ($file_name !== '' && blank($this->file_name)) {
            $this->file_name = $file_name;
        }

        $this->date_issued = $this->date_issued === '' ? null : $this->date_issued;
        $this->date_received = $this->date_received === '' ? null : $this->date_received;

        $this->validate([
            'compiledPdf' => ['required', 'file', 'mimes:pdf', 'max:51200'],
            'file_type_id' => 'required|exists:file_types,id',
            'file_name' => [
                'required',
                'string',
                'max:255',
                function ($attribute, $value, $fail) {
                    $exists = DocumentVersion::whereHas('document', function ($query) {
                        $query->where('documentable_type', Scholar::class)
                            ->where('documentable_id', $this->scholar->id);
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

        $storedFilename = (string) Str::uuid().'.pdf';
        $typeFolder = $fileType ? Str::slug($fileType->name, '_') : '';
        $folderPath = 'documents'.($typeFolder ? '/'.$typeFolder : '');
        $relativePath = $folderPath.'/'.$storedFilename;

        $stream = $this->compiledPdf->readStream();
        if (! is_resource($stream)) {
            session()->flash('error', 'Failed to read uploaded PDF stream.');

            return;
        }

        try {
            $written = Storage::disk('local')->writeStream($relativePath, $stream);
            if (! $written) {
                session()->flash('error', '[ERROR] Failed to write PDF Stream to storage');
            }
        } catch (\Throwable $e) {
            session()->flash('error', $e->getMessage());

            return;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        $fileSizeBytes = Storage::disk('local')->size($relativePath) ?: $this->compiledPdf->getSize();

        $saved = Document::createWithInitialVersion(
            [
                'uuid' => (string) Str::uuid(),
                'documentable_type' => Scholar::class,
                'documentable_id' => $this->scholar->id,
                'date_issued' => $this->date_issued,
                'date_received' => $this->date_received,
                'status' => 'active',
            ],
            [
                'file_type_id' => $this->file_type_id,
                'original_filename' => $this->file_name,
                'stored_filename' => $storedFilename,
                'file_path' => $relativePath,
                'mime_type' => 'application/pdf',
                'file_size_bytes' => $fileSizeBytes,
                'version_number' => 1,
                'uploaded_by' => Auth::id(),
                'metadata' => $validatedMetadata,
            ]
        );

        if (! $saved) {
            Storage::disk('local')->delete($relativePath);
            session()->flash('error', 'Failed to save document record in the database.');

            return;
        }

        $this->reset('compiledPdf', 'date_issued', 'date_received', 'metadata', 'file_name', 'file_type_id');

        session()->flash('success', 'Document updated and saved successfully!');

        return redirect($this->return_url.'?open_scholar='.$this->scholar->id);
    }

    public function render()
    {
        return view('livewire.scholars.files.add')->layout('layouts.app');
    }
}
