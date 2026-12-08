<?php

use App\Enums\PermissionName;
use App\Models\ChoirBook;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Choir Books')] class extends Component {
    public string $name = '';
    public string $sortKey = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can(PermissionName::ManageChoirBook->value), 403);
    }

    /**
     * @return Collection<int, ChoirBook>
     */
    #[Computed]
    public function choirBooks(): Collection
    {
        return ChoirBook::query()->orderBy('sort_key')->orderBy('name')->get();
    }

    /**
     * Refresh the choir book list after a book is deleted.
     */
    #[On('choir-book-deleted')]
    public function refreshChoirBooks(): void
    {
        unset($this->choirBooks);
    }

    /**
     * Add a choir book.
     */
    public function addChoirBook(): void
    {
        abort_unless(auth()->user()?->can(PermissionName::ManageChoirBook->value), 403);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'sortKey' => ['required', 'string', 'max:255'],
        ]);

        ChoirBook::create([
            'name' => $validated['name'],
            'sort_key' => $validated['sortKey'],
            'semantic_version' => '1.0.0',
            'date' => now()->toDateString(),
            'target_copies' => 50,
        ]);

        unset($this->choirBooks);
        $this->reset('name', 'sortKey');

        Flux::modal('add-choir-book')->close();
        Flux::toast(variant: 'success', text: __('Choir book added.'));
    }
}; ?>

<div class="space-y-8">
    <section>
        <flux:heading size="xl" level="1" class="mb-3">Choir Books</flux:heading>
        <flux:text size="lg">Manage choir books with their pieces for PDF compilation.</flux:text>
    </section>

    <section class="border-t border-[var(--liturgical-border)]">
        @forelse ($this->choirBooks as $book)
            <livewire:choir-book.book
                :key="'choir-book-'.$book->id"
                :choir-book-id="$book->id"
                :name="$book->name"
                :subtitle="$book->subtitle"
                :instructions="$book->instructions"
                :published="$book->published"
                :sort-key="$book->sort_key"
                :semantic-version="$book->semantic_version"
                :date="$book->date->format('Y-m-d')"
                :target-copies="$book->target_copies"
            />
        @empty
            <flux:text class="py-4">No choir books have been added yet.</flux:text>
        @endforelse
    </section>

    <flux:modal.trigger name="add-choir-book">
        <flux:button icon="plus">Add Choir Book</flux:button>
    </flux:modal.trigger>

    <flux:modal name="add-choir-book" class="md:w-96">
        <form wire:submit="addChoirBook" class="space-y-6">
            <flux:heading size="lg">Add Choir Book</flux:heading>
            <flux:input wire:model="name" label="Name" required />
            <flux:input wire:model="sortKey" label="Sort key" required />
            <flux:text size="sm" class="opacity-80">Other details can be edited after creation.</flux:text>
            <div class="flex">
                <flux:spacer />
                <flux:button type="submit" variant="primary">Create</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
