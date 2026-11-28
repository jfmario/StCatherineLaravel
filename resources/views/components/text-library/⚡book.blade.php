<?php

use App\Enums\PermissionName;
use App\Models\MusicLibraryBook;
use App\Models\MusicLibraryChapter;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    public int $bookId;
    public string $name;
    public string $sortKey;
    public bool $open = false;

    public string $chapterName = '';
    public string $chapterSortKey = '';
    public string $chapterDescription = '';

    public string $editName = '';
    public string $editSortKey = '';
    public string $editDescription = '';

    /**
     * Chapters are only queried once the book is open.
     *
     * @return Collection<int, MusicLibraryChapter>
     */
    #[Computed]
    public function chapters(): Collection
    {
        return MusicLibraryChapter::query()
            ->where('music_library_book_id', $this->bookId)
            ->orderBy('sort_key')
            ->orderBy('name')
            ->get(['id', 'name', 'sort_key']);
    }

    /**
     * Open or close the book.
     */
    public function toggle(): void
    {
        $this->open = ! $this->open;
    }

    /**
     * Refresh the chapter list after a chapter is deleted.
     */
    #[On('chapter-deleted')]
    public function refreshChapters(): void
    {
        unset($this->chapters);
    }

    /**
     * Load the book into the form and open the edit modal.
     */
    public function edit(): void
    {
        $this->authorizeManage();

        $book = MusicLibraryBook::findOrFail($this->bookId);

        $this->editName = $book->name;
        $this->editSortKey = $book->sort_key;
        $this->editDescription = $book->description ?? '';
        $this->resetValidation();

        Flux::modal('edit-book-'.$this->bookId)->show();
    }

    /**
     * Save changes to the book.
     */
    public function updateBook(): void
    {
        $this->authorizeManage();

        $validated = $this->validate([
            'editName' => ['required', 'string', 'max:255'],
            'editSortKey' => ['required', 'string', 'max:255'],
            'editDescription' => ['nullable', 'string'],
        ]);

        $book = MusicLibraryBook::findOrFail($this->bookId);
        $book->update([
            'name' => $validated['editName'],
            'sort_key' => $validated['editSortKey'],
            'description' => $validated['editDescription'] ?: null,
        ]);

        $this->name = $book->name;
        $this->sortKey = $book->sort_key;

        Flux::modal('edit-book-'.$this->bookId)->close();
        Flux::toast(variant: 'success', text: __('Book updated.'));
    }

    /**
     * Delete the book along with its chapters and entries.
     */
    public function deleteBook(): void
    {
        $this->authorizeManage();

        MusicLibraryBook::findOrFail($this->bookId)->delete();

        Flux::modal('delete-book-'.$this->bookId)->close();
        Flux::toast(variant: 'success', text: __('Book deleted.'));

        $this->dispatch('book-deleted');
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can(PermissionName::ManageTextLibrary->value), 403);
    }

    /**
     * Add a chapter to this book.
     */
    public function addChapter(): void
    {
        abort_unless(auth()->user()?->can(PermissionName::ManageTextLibrary->value), 403);

        $validated = $this->validate([
            'chapterName' => ['required', 'string', 'max:255'],
            'chapterSortKey' => ['required', 'string', 'max:255'],
            'chapterDescription' => ['nullable', 'string'],
        ]);

        MusicLibraryBook::findOrFail($this->bookId)->chapters()->create([
            'name' => $validated['chapterName'],
            'sort_key' => $validated['chapterSortKey'],
            'description' => $validated['chapterDescription'] ?: null,
        ]);

        unset($this->chapters);
        $this->reset('chapterName', 'chapterSortKey', 'chapterDescription');

        Flux::modal('add-chapter-'.$this->bookId)->close();
        Flux::toast(variant: 'success', text: __('Chapter added.'));
    }
}; ?>

<div class="border-b border-[var(--liturgical-border)] py-3">
    <div class="flex items-baseline gap-3">
        <flux:heading size="lg" level="2">
            <button type="button" wire:click="toggle" aria-expanded="{{ $open ? 'true' : 'false' }}" class="flex cursor-pointer items-center gap-2 text-left">
                <flux:icon.chevron-right class="size-5 shrink-0 transition-transform {{ $open ? 'rotate-90' : '' }}" />
                {{ $name }}
            </button>
        </flux:heading>
        @can(PermissionName::ManageTextLibrary->value)
            <flux:text size="sm" class="font-mono opacity-60">{{ $sortKey }}</flux:text>
            <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="edit" aria-label="Edit book" />
            <flux:modal.trigger :name="'delete-book-'.$bookId">
                <flux:button size="xs" variant="ghost" icon="trash" aria-label="Delete book" />
            </flux:modal.trigger>
        @endcan
    </div>

    @can(PermissionName::ManageTextLibrary->value)
        <flux:modal :name="'edit-book-'.$bookId" class="md:w-96">
            <form wire:submit="updateBook" class="space-y-6">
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

        <flux:modal :name="'delete-book-'.$bookId" class="md:w-96">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">Delete {{ $name }}?</flux:heading>
                    <flux:text class="mt-2">This permanently deletes the book and all of its chapters and entries, including the Music Library's. This cannot be undone.</flux:text>
                </div>
                <div class="flex gap-2">
                    <flux:spacer />
                    <flux:modal.close>
                        <flux:button variant="ghost">Cancel</flux:button>
                    </flux:modal.close>
                    <flux:button variant="danger" wire:click="deleteBook">Delete book</flux:button>
                </div>
            </div>
        </flux:modal>
    @endcan

    @if ($open)
        <div class="mt-2 ml-7 space-y-1">
            @php($canManage = auth()->user()?->can(PermissionName::ManageTextLibrary->value) ?? false)
            @forelse ($this->chapters as $chapter)
                <livewire:text-library.chapter
                    :key="'chapter-'.$chapter->id"
                    :chapter-id="$chapter->id"
                    :name="$chapter->name"
                    :sort-key="$canManage ? $chapter->sort_key : ''"
                />
            @empty
                <flux:text>No chapters yet.</flux:text>
            @endforelse

            @can(PermissionName::ManageTextLibrary->value)
                <flux:modal.trigger :name="'add-chapter-'.$bookId">
                    <flux:button size="sm" icon="plus" class="mt-2">Add chapter</flux:button>
                </flux:modal.trigger>

                <flux:modal :name="'add-chapter-'.$bookId" class="md:w-96">
                    <form wire:submit="addChapter" class="space-y-6">
                        <flux:heading size="lg">Add chapter to {{ $name }}</flux:heading>
                        <flux:input wire:model="chapterName" label="Name" required />
                        <flux:input wire:model="chapterSortKey" label="Sort key" required />
                        <flux:textarea wire:model="chapterDescription" label="Description" />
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
