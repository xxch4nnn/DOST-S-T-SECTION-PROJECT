<?php

namespace App\Livewire\AdminRecords;

use App\Models\Folder;
use Livewire\Component;

class Edit extends Component
{
    public Folder $record;

    public $record_type = '';

    public $series_number = '';

    public $title = '';

    public $recipient = '';

    public $year = '';

    public $quarter = '';

    public $for_disposal = false;

    public function mount(Folder $record)
    {
        $this->record = $record;
        $this->record_type = $record->record_type ?? '';
        $this->series_number = $record->series_number ?? '';
        $this->title = $record->title ?? '';
        $this->recipient = $record->recipient ?? '';
        $this->year = $record->year ?? '';
        $this->quarter = $record->quarter ?? '';
        $this->for_disposal = (bool) $record->for_disposal;
    }

    public function save()
    {
        $validated = $this->validate([
            'record_type' => 'required|string|max:100',
            'series_number' => 'nullable|string|max:100',
            'title' => 'required|string|max:255',
            'recipient' => 'nullable|string|max:150',
            'year' => 'nullable|integer',
            'quarter' => 'nullable|string|max:10',
            'for_disposal' => 'boolean',
        ]);

        foreach ($validated as $key => $value) {
            if ($value === '') {
                $validated[$key] = null;
            }
        }

        $this->record->update($validated);

        return redirect()->route('admin-records.show', $this->record->uuid);
    }

    public function render()
    {
        return view('livewire.admin-records.edit', [
            'recordTypes' => ['Memorandum', 'Special Order', 'Financial Report', 'Payroll', 'Endorsement', 'Communications'],
        ])->layout('layouts.app');
    }
}
