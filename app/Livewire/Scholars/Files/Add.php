<?php

namespace App\Livewire\Scholars\Files;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\FileType;
use App\Models\Scholar;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use \Illuminate\Support\Facades\Log;

class Add extends Component
{
    use WithFileUploads;

    #[Url]
    public $return_url = '/scholars';

    // Form fields
    public $file_type_id = '';

    public $file_name = '';

    public ?TemporaryUploadedFile $compiledPdf = null;

    public ?string $date_issued;

    public array|null $metadata = [];

    public Scholar|null $scholar;


    public function mount(Scholar $scholar): void   
    {
        $this->date_issued = null;
        $this->metadata = null;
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

    public function saveCompiledPdf(string $file_name = '')
    {
        Log::info('saveCompiledPdf entered', [
            'arg_file_name' => $file_name,
            'prop_file_name' => $this->file_name ?? null,
            'file_type_id' => $this->file_type_id ?? null,
            'has_compiledFile' => isset($this->compiledFile),
            'has_compiledPdf' => isset($this->compiledPdf),
        ]);

        @ini_set('memory_limit', '512M');

        if ($file_name !== '' && blank($this->file_name))
            $this->file_name = $file_name;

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
        ]);

        $uploaded = $this->compiledPdf ?? $this->compiledPdf ?? null;
        Log::info('Compiled PDF upload state', [
            'has_uploaded' => (bool) $uploaded,
            'class' => $uploaded ? get_class($uploaded) : null,
            'real_path' => method_exists($uploaded, 'getRealPath') ? $uploaded->getRealPath() : null,
            'exists_on_disk' => method_exists($uploaded, 'exists') ? $uploaded->exists() : null,
        ]);

        // Create the file name
        // Read the PDF
        // Add in the storage
        // Add in the database
        // If errors in the databaase, rebase.

        // Creating the file paths
        $storedFilename = (string) Str::uuid() . '.pdf';
        $fileType = FileType::find($this->file_type_id);
        $typeFolder = $fileType ? Str::slug($fileType->name, '_') : '';
        $folderPath = 'documents' . ($typeFolder ? '/' . $typeFolder : "");
        $relativePath = $folderPath . '/' . $storedFilename;
        
        // Read the PDF file & save it to the disk.
        $stream = $this->compiledPdf->readStream();
        if (! is_resource($stream)){
            session()->flash('error', 'Failed to read uploaded PDF stream.');
            return;
        }
                
        try {
            $written = Storage::disk('local')->writeStream($relativePath, $stream);
            if (!$written){
                session()->flash('error', '[ERROR] Failed to write PDF Stream to storage');
            }
        } catch (\Throwable $e) {
            session()->flash('error', $e->getMessage());
            return;
        } finally {
            if (is_resource($stream))
                fclose($stream);
        }
        
        $fileSizeBytes = Storage::disk('local')->size($relativePath) ?: $this->compiledPdf->getSize();
        $dateIssued = $this->metadata['date_issued'] ?? $this->date_issued;

        $saved = Document::createWithInitialVersion(
            [
                'uuid' => (string) Str::uuid(),
                'documentable_type' => Scholar::class,
                'documentable_id' => $this->scholar->id,
                'date_issued' => $dateIssued,
                'status' => 'active',
                'metadata' => $this->metadata,
            ],
            [
                'file_type_id' => $this->file_type_id,
                'original_filename' => $this->file_name,
                'stored_filename' => $storedFilename,
                'file_path' => $relativePath,
                'mime_type' => 'application/pdf',
                'file_size_bytes' => $fileSizeBytes,
                'version_number' => 1,
                'uploaded_by' => auth()->id(),
            ]
        );

        if (! $saved) {
            Storage::disk('local')->delete($relativePath);
            session()->flash('error', 'Failed to save document record in the database.');
            return;
        }

        $this->reset("compiledPdf", "date_issued", "metadata", "file_name", "file_type_id");

        session()->flash('success', 'Document updated and saved successfully!');

        return redirect($this->return_url ?? route('scholars.show', $this->scholar->id));
    }

    // Runs every time a component is updated
    public function render()
    {
       Log::info('Web PHP temp diagnostics', [
            'loaded_ini' => php_ini_loaded_file(),
            'sys_temp_dir_ini' => ini_get('sys_temp_dir'),
            'sys_get_temp_dir' => sys_get_temp_dir(),
            'is_writable' => is_writable(sys_get_temp_dir()),
            'tmpfile_ok' => is_resource(tmpfile()),
        ]);

        return view('livewire.scholars.files.add')->layout('layouts.app');
    }
}
