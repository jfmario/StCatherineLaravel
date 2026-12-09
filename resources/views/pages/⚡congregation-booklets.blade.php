<?php

use App\Enums\PermissionName;
use App\Models\CongregationBooklet;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Congregation Booklets')] class extends Component {
    public string $name = '';

    public string $sortKey = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can(PermissionName::ManageCongregationBooklet->value), 403);
    }

    /**
     * @return Collection<int, CongregationBooklet>
     */
    #[Computed]
    public function congregationBooklets(): Collection
    {
        return CongregationBooklet::query()->orderBy('sort_key')->orderBy('name')->get();
    }

    /**
     * Refresh the list after a booklet is deleted.
     */
    #[On('congregation-booklet-deleted')]
    public function refreshCongregationBooklets(): void
    {
        unset($this->congregationBooklets);
    }

    /**
     * Add a congregation booklet.
     */
    public function addCongregationBooklet(): void
    {
        abort_unless(auth()->user()?->can(PermissionName::ManageCongregationBooklet->value), 403);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'sortKey' => ['required', 'string', 'max:255'],
        ]);

        CongregationBooklet::create([
            'name' => $validated['name'],
            'sort_key' => $validated['sortKey'],
            'semantic_version' => '1.0.0',
            'date' => now()->toDateString(),
        ]);

        unset($this->congregationBooklets);
        $this->reset('name', 'sortKey');

        Flux::modal('add-congregation-booklet')->close();
        Flux::toast(variant: 'success', text: __('Congregation booklet added.'));
    }
}; ?>

<div class="space-y-8">
    <section>
        <flux:heading size="xl" level="1" class="mb-3">Congregation Booklets</flux:heading>
        <flux:text size="lg">Manage congregation booklets and generate vendor PDFs.</flux:text>
    </section>

    <section class="border-t border-[var(--liturgical-border)]">
        @forelse ($this->congregationBooklets as $booklet)
            <livewire:congregation-booklet.booklet
                :key="'congregation-booklet-'.$booklet->id"
                :congregation-booklet-id="$booklet->id"
                :name="$booklet->name"
                :subtitle="$booklet->subtitle"
                :description="$booklet->description"
                :sort-key="$booklet->sort_key"
                :semantic-version="$booklet->semantic_version"
                :date="$booklet->date->format('Y-m-d')"
            />
        @empty
            <flux:text class="py-4">No congregation booklets have been added yet.</flux:text>
        @endforelse
    </section>

    <flux:modal.trigger name="add-congregation-booklet">
        <flux:button icon="plus">Add Congregation Booklet</flux:button>
    </flux:modal.trigger>

    <flux:modal name="add-congregation-booklet" class="md:w-96">
        <form wire:submit="addCongregationBooklet" class="space-y-6">
            <flux:heading size="lg">Add Congregation Booklet</flux:heading>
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
