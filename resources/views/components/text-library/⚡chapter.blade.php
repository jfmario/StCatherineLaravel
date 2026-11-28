<?php

use App\Enums\PermissionName;
use App\Models\MusicLibraryChapter;
use App\Models\TextComponent;
use App\Models\TextLibraryEntry;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    public int $chapterId;
    public string $name;
    public string $sortKey;
    public bool $open = false;

    public string $editName = '';
    public string $editSortKey = '';
    public string $editDescription = '';

    public string $entryName = '';
    public string $entrySortKey = '';
    public ?int $copyFromEntryId = null;

    /**
     * Entries are only queried once the chapter is open.
     *
     * @return Collection<int, TextLibraryEntry>
     */
    #[Computed]
    public function entries(): Collection
    {
        return TextLibraryEntry::query()
            ->where('music_library_chapter_id', $this->chapterId)
            ->orderBy('sort_key')
            ->orderBy('name')
            ->get(['id', 'name', 'sort_key']);
    }

    /**
     * Open or close the chapter.
     */
    public function toggle(): void
    {
        $this->open = ! $this->open;
    }

    /**
     * Load the chapter into the form and open the edit modal.
     */
    public function edit(): void
    {
        $this->authorizeManage();

        $chapter = MusicLibraryChapter::findOrFail($this->chapterId);

        $this->editName = $chapter->name;
        $this->editSortKey = $chapter->sort_key;
        $this->editDescription = $chapter->description ?? '';
        $this->resetValidation();

        Flux::modal('edit-chapter-'.$this->chapterId)->show();
    }

    /**
     * Save changes to the chapter.
     */
    public function updateChapter(): void
    {
        $this->authorizeManage();

        $validated = $this->validate([
            'editName' => ['required', 'string', 'max:255'],
            'editSortKey' => ['required', 'string', 'max:255'],
            'editDescription' => ['nullable', 'string'],
        ]);

        $chapter = MusicLibraryChapter::findOrFail($this->chapterId);
        $chapter->update([
            'name' => $validated['editName'],
            'sort_key' => $validated['editSortKey'],
            'description' => $validated['editDescription'] ?: null,
        ]);

        $this->name = $chapter->name;
        $this->sortKey = $chapter->sort_key;

        Flux::modal('edit-chapter-'.$this->chapterId)->close();
        Flux::toast(variant: 'success', text: __('Chapter updated.'));
    }

    /**
     * Delete the chapter along with its entries.
     */
    public function deleteChapter(): void
    {
        $this->authorizeManage();

        MusicLibraryChapter::findOrFail($this->chapterId)->delete();

        Flux::modal('delete-chapter-'.$this->chapterId)->close();
        Flux::toast(variant: 'success', text: __('Chapter deleted.'));

        $this->dispatch('chapter-deleted');
    }

    /**
     * Add an entry to this chapter.
     */
    public function addEntry(): void
    {
        $this->authorizeManage();

        $validated = $this->validate([
            'entryName' => ['required', 'string', 'max:255'],
            'entrySortKey' => ['required', 'string', 'max:255'],
            'copyFromEntryId' => ['nullable', 'integer', 'exists:text_library_entries,id'],
        ]);

        $source = $validated['copyFromEntryId']
            ? TextLibraryEntry::with('components')->findOrFail($validated['copyFromEntryId'])
            : null;

        DB::transaction(function () use ($validated, $source): void {
            $entry = MusicLibraryChapter::findOrFail($this->chapterId)->textEntries()->create([
                'name' => $validated['entryName'],
                'sort_key' => $validated['entrySortKey'],
                'pdf_display_name' => $source?->pdf_display_name,
            ]);

            if ($source) {
                $entry->components()->createMany(
                    $source->components->map(fn (TextComponent $component): array => $component->only([
                        'position', 'type', 'text', 'speaker', 'response_speaker', 'response_text',
                    ]))->all()
                );
            }
        });

        unset($this->entries);
        $this->reset('entryName', 'entrySortKey', 'copyFromEntryId');

        Flux::modal('add-entry-'.$this->chapterId)->close();
        Flux::toast(variant: 'success', text: $source ? __('Entry copied.') : __('Entry added.'));
    }

    /**
     * Existing entries (any chapter) that a new entry can be copied from.
     *
     * @return Collection<int, TextLibraryEntry>
     */
    #[Computed]
    public function copySourceOptions(): Collection
    {
        return TextLibraryEntry::query()
            ->with('chapter:id,name,sort_key')
            ->get(['id', 'name', 'sort_key', 'music_library_chapter_id'])
            ->sortBy([
                fn ($a, $b) => strcmp($a->chapter->sort_key, $b->chapter->sort_key),
                fn ($a, $b) => strcmp($a->sort_key, $b->sort_key),
                fn ($a, $b) => strcmp($a->name, $b->name),
            ])
            ->values();
    }

    /**
     * Refresh the entry list after an entry is deleted.
     */
    #[On('entry-deleted')]
    public function refreshEntries(): void
    {
        unset($this->entries);
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can(PermissionName::ManageTextLibrary->value), 403);
    }
}; ?>

<div class="py-1">
    <div class="flex items-baseline gap-3">
        <flux:heading level="3">
            <button type="button" wire:click="toggle" aria-expanded="{{ $open ? 'true' : 'false' }}" class="flex cursor-pointer items-center gap-2 text-left font-semibold">
                <flux:icon.chevron-right class="size-4 shrink-0 transition-transform {{ $open ? 'rotate-90' : '' }}" />
                {{ $name }}
            </button>
        </flux:heading>
        @can(PermissionName::ManageTextLibrary->value)
            <flux:text size="sm" class="font-mono opacity-60">{{ $sortKey }}</flux:text>
            <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="edit" aria-label="Edit chapter" />
            <flux:modal.trigger :name="'delete-chapter-'.$chapterId">
                <flux:button size="xs" variant="ghost" icon="trash" aria-label="Delete chapter" />
            </flux:modal.trigger>
        @endcan
    </div>

    @can(PermissionName::ManageTextLibrary->value)
        <flux:modal :name="'edit-chapter-'.$chapterId" class="md:w-96">
            <form wire:submit="updateChapter" class="space-y-6">
                <flux:heading size="lg">Edit {{ $name }}</flux:heading>
                <flux:input wire:model="editName" label="Name" required />
                <flux:input wire:model="editSortKey" label="Sort key" required />
                <flux:textarea wire:model="editDescription" label="Description" />
                <div class="flex">
                    <flux:spacer />
                    <flux:button type="submit" variant="primary">Save</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal :name="'delete-chapter-'.$chapterId" class="md:w-96">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">Delete {{ $name }}?</flux:heading>
                    <flux:text class="mt-2">This permanently deletes the chapter and all of its entries, including the Music Library's. This cannot be undone.</flux:text>
                </div>
                <div class="flex gap-2">
                    <flux:spacer />
                    <flux:modal.close>
                        <flux:button variant="ghost">Cancel</flux:button>
                    </flux:modal.close>
                    <flux:button variant="danger" wire:click="deleteChapter">Delete chapter</flux:button>
                </div>
            </div>
        </flux:modal>
    @endcan

    @if ($open)
        <div class="mt-1 ml-6 space-y-1">
            @php($canManage = auth()->user()?->can(PermissionName::ManageTextLibrary->value) ?? false)
            @forelse ($this->entries as $entry)
                <livewire:text-library.entry
                    :key="'entry-'.$entry->id"
                    :entry-id="$entry->id"
                    :name="$entry->name"
                    :sort-key="$canManage ? $entry->sort_key : ''"
                />
            @empty
                <flux:text>No entries yet.</flux:text>
            @endforelse

            @can(PermissionName::ManageTextLibrary->value)
                <flux:modal.trigger :name="'add-entry-'.$chapterId">
                    <flux:button size="sm" icon="plus" class="mt-2">Add entry</flux:button>
                </flux:modal.trigger>

                <flux:modal :name="'add-entry-'.$chapterId" class="md:w-96">
                    <form wire:submit="addEntry" class="space-y-6">
                        <flux:heading size="lg">Add entry to {{ $name }}</flux:heading>
                        <flux:input wire:model="entryName" label="Name" required />
                        <flux:input wire:model="entrySortKey" label="Sort key" required />
                        <flux:select wire:model="copyFromEntryId" label="Copy from existing entry (optional)" placeholder="Start blank">
                            <flux:select.option value="">Start blank</flux:select.option>
                            @foreach ($this->copySourceOptions as $option)
                                <flux:select.option :value="$option->id">{{ $option->chapter->name }} — {{ $option->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <div class="flex">
                            <flux:spacer />
                            <flux:button type="submit" variant="primary">Save</flux:button>
                        </div>
                    </form>
                </flux:modal>
            @endcan
        </div>
    @endif
</div>
