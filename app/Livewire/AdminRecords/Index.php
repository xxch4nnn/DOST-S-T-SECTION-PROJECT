<?php

namespace App\Livewire\AdminRecords;

use App\Models\Folder;
use Livewire\Component;

class Index extends Component
{
    public ?string $selectedCategory = null;

    public string $search = '';

    public array $expandedYears = [];

    public array $selectedYears = [];

    public array $selectedCards = [];

    public array $categories = [
        'Annual Financial Reports',
        'Memorandum',
        'Quarterly Financial Reports',
        'Payrolls',
        'Endorsements',
        'Communications',
    ];

    public function mount(): void
    {
        $this->expandedYears = ['2023'];
    }

    public function selectCategory(?string $category): void
    {
        $this->selectedCategory = $category;
        $this->search = '';
        $this->selectedYears = [];
        $this->selectedCards = [];
    }

    public function clearCategory(): void
    {
        $this->selectedCategory = null;
        $this->selectedYears = [];
        $this->selectedCards = [];
    }

    public function toggleYear(string $year): void
    {
        if (in_array($year, $this->expandedYears, true)) {
            $this->expandedYears = array_values(array_diff($this->expandedYears, [$year]));
        } else {
            $this->expandedYears[] = $year;
        }
    }

    public function toggleSelectYear(string $year): void
    {
        if (in_array($year, $this->selectedYears, true)) {
            $this->selectedYears = array_values(array_diff($this->selectedYears, [$year]));
        } else {
            $this->selectedYears[] = $year;
        }
    }

    public function toggleSelectCard(string $cardId): void
    {
        if (in_array($cardId, $this->selectedCards, true)) {
            $this->selectedCards = array_values(array_diff($this->selectedCards, [$cardId]));
        } else {
            $this->selectedCards[] = $cardId;
        }
    }

    public function selectAllYears(array $years): void
    {
        $this->selectedYears = array_map('strval', $years);
    }

    public function deselectAll(): void
    {
        $this->selectedYears = [];
        $this->selectedCards = [];
    }

    public function openRecord(string $recordId): void
    {
        $this->dispatch('open-admin-file-drawer', recordId: $recordId);
    }

    public function render()
    {
        $records = Folder::query()
            ->when($this->selectedCategory, function ($query) {
                $query->where('record_type', 'like', '%'.$this->selectedCategory.'%');
            })
            ->when($this->search, function ($query) {
                $query->where(function ($sub) {
                    $sub->where('title', 'like', '%'.$this->search.'%')
                        ->orWhere('series_number', 'like', '%'.$this->search.'%')
                        ->orWhere('recipient', 'like', '%'.$this->search.'%')
                        ->orWhere('name', 'like', '%'.$this->search.'%');
                });
            })
            ->orderBy('created_at', 'desc')
            ->get();

        $groupedRecords = $records->groupBy(function ($record) {
            return (string) ($record->year ?? 'No Year');
        });

        return view('livewire.admin-records.index', [
            'groupedRecords' => $groupedRecords,
            'allYears' => $groupedRecords->keys()->toArray(),
        ])->layout('layouts.app');
    }
}
