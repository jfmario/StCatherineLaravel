<?php

use App\Concerns\ManagesFileUploads;
use App\Enums\FileType;
use App\Models\File;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new class extends Component {
    use ManagesFileUploads, WithFileUploads, WithPagination;

    public $upload = null;
    public ?string $filterType = null;
    public string $search = '';
    public bool $selectionMode = false;

    public function updatedUpload(): void
    {
        $this->validate([
            'upload' => $this->getFileValidationRules(),
        ]);

        try {
            $file = $this->uploadFile($this->upload);
            $this->upload = null;
            $this->dispatch('file-uploaded', fileId: $file->id);
            Flux::toast('File uploaded successfully');
        } catch (\Exception $e) {
            Flux::toast('Failed to upload file: '.$e->getMessage(), variant: 'danger');
        }
    }

    #[Computed]
    public function files(): Collection
    {
        return File::query()
            ->when($this->filterType, fn ($query) => $query->where('type', $this->filterType))
            ->when($this->search, fn ($query) => $query->where('name', 'like', '%'.$this->search.'%'))
            ->latest()
            ->limit(50)
            ->get();
    }

    public function selectFile(int $fileId): void
    {
        if ($this->selectionMode) {
            $this->dispatch('file-selected', fileId: $fileId);
            $this->dispatch('file-selected-for-editor', fileId: $fileId);
        }
    }

    public function deleteFile(int $fileId): void
    {
        $file = File::findOrFail($fileId);

        if ($this->deleteFile($file)) {
            Flux::toast('File deleted successfully');
        } else {
            Flux::toast('Failed to delete file', variant: 'danger');
        }
    }

    public function filterByType(?string $type): void
    {
        $this->filterType = $type;
    }
}; ?>

<div class="space-y-6">
    <div class="flex items-center justify-between gap-4">
        <flux:heading size="lg">File Library</flux:heading>
        
        <div class="flex items-center gap-2">
            <flux:input wire:model.live="search" placeholder="Search files..." />
            
            <flux:button variant="ghost" wire:click="filterByType(null)" size="sm">
                All
            </flux:button>
            <flux:button variant="ghost" wire:click="filterByType('{{ FileType::Image->value }}')" size="sm">
                Images
            </flux:button>
            <flux:button variant="ghost" wire:click="filterByType('{{ FileType::Pdf->value }}')" size="sm">
                PDFs
            </flux:button>
        </div>
    </div>

    <div class="rounded-lg border p-4">
        <flux:input 
            type="file" 
            wire:model="upload" 
            label="Upload file"
            hint="Images (10MB max) or PDFs (50MB max)"
        />
    </div>

    @if ($this->files->isNotEmpty())
        <div class="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-4">
            @foreach ($this->files as $file)
                <div 
                    class="relative rounded-lg border p-4 hover:bg-zinc-50 dark:hover:bg-zinc-800 {{ $selectionMode ? 'cursor-pointer' : '' }}"
                    wire:click="selectFile({{ $file->id }})"
                >
                    <div class="mb-2 flex items-center justify-center h-32">
                        @if ($file->isImage())
                            <img 
                                src="{{ $file->url }}" 
                                alt="{{ $file->name }}"
                                class="max-h-full max-w-full object-contain"
                            />
                        @else
                            <flux:icon.document-text variant="outline" class="size-16 text-zinc-400" />
                        @endif
                    </div>
                    
                    <div class="space-y-1">
                        <flux:text size="sm" class="truncate font-medium">{{ $file->name }}</flux:text>
                        <flux:text size="xs" class="text-zinc-500">
                            {{ $file->getHumanReadableSize() }}
                        </flux:text>
                    </div>

                    @if (!$selectionMode)
                        <div class="absolute top-2 right-2">
                            <flux:button 
                                variant="ghost" 
                                size="sm" 
                                icon="trash"
                                wire:click.stop="deleteFile({{ $file->id }})"
                                wire:confirm="Are you sure you want to delete this file?"
                            />
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @else
        <div class="text-center py-12">
            <flux:icon.folder-open class="mx-auto size-12 text-zinc-400" />
            <flux:text class="mt-2">No files found</flux:text>
        </div>
    @endif
</div>
