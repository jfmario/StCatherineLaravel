<?php

use App\Concerns\ManagesTextLibraryEntryForm;
use App\Enums\PermissionName;
use App\Enums\Speaker;
use App\Enums\TextComponentType;
use App\Models\TextLibraryEntry;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    use ManagesTextLibraryEntryForm;

    public int $entryId;
    public string $name;
    public string $sortKey;
    public bool $open = false;

    public string $editName = '';
    public string $editSortKey = '';

    /** @var array<int, array<string, mixed>> */
    public array $components = [];

    /**
     * The entry and its components are only fetched once it is opened.
     */
    #[Computed]
    public function entry(): TextLibraryEntry
    {
        return TextLibraryEntry::with('components')->findOrFail($this->entryId);
    }

    /**
     * Open or close the entry.
     */
    public function toggle(): void
    {
        $this->open = ! $this->open;
    }

    /**
     * Load the entry and its components into the editor and open it.
     */
    public function edit(): void
    {
        $this->authorizeManageTextLibrary();

        $entry = TextLibraryEntry::with('components')->findOrFail($this->entryId);

        $this->editName = $entry->name;
        $this->editSortKey = $entry->sort_key;
        $this->loadComponents($entry);
        $this->resetValidation();

        Flux::modal('edit-entry-'.$this->entryId)->show();
    }

    /**
     * Save the entry details and its components.
     */
    public function updateEntry(): void
    {
        $this->authorizeManageTextLibrary();

        $validated = $this->validate($this->entryRules());

        $entry = TextLibraryEntry::findOrFail($this->entryId);
        $entry->update([
            'name' => $validated['editName'],
            'sort_key' => $validated['editSortKey'],
        ]);
        $this->saveComponents($entry);

        $this->name = $entry->name;
        $this->sortKey = $entry->sort_key;
        unset($this->entry);

        Flux::modal('edit-entry-'.$this->entryId)->close();
        Flux::toast(variant: 'success', text: __('Entry updated.'));
    }

    /**
     * Delete the entry along with its components.
     */
    public function deleteEntry(): void
    {
        $this->authorizeManageTextLibrary();

        TextLibraryEntry::findOrFail($this->entryId)->delete();

        Flux::modal('delete-entry-'.$this->entryId)->close();
        Flux::toast(variant: 'success', text: __('Entry deleted.'));

        $this->dispatch('entry-deleted');
    }
}; ?>

<div class="py-1">
    <div class="flex items-baseline gap-3">
        <flux:heading level="4">
            <button type="button" wire:click="toggle" aria-expanded="{{ $open ? 'true' : 'false' }}" class="flex cursor-pointer items-center gap-2 text-left">
                <flux:icon.chevron-right class="size-4 shrink-0 transition-transform {{ $open ? 'rotate-90' : '' }}" />
                {{ $name }}
            </button>
        </flux:heading>
        @can(PermissionName::ManageTextLibrary->value)
            <flux:text size="sm" class="font-mono opacity-60">{{ $sortKey }}</flux:text>
            <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="edit" aria-label="Edit entry" />
            <flux:modal.trigger :name="'delete-entry-'.$entryId">
                <flux:button size="xs" variant="ghost" icon="trash" aria-label="Delete entry" />
            </flux:modal.trigger>
        @endcan
    </div>

    @can(PermissionName::ManageTextLibrary->value)
        <flux:modal :name="'delete-entry-'.$entryId" class="md:w-96">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">Delete {{ $name }}?</flux:heading>
                    <flux:text class="mt-2">This permanently deletes the entry and all of its text components. This cannot be undone.</flux:text>
                </div>
                <div class="flex gap-2">
                    <flux:spacer />
                    <flux:modal.close>
                        <flux:button variant="ghost">Cancel</flux:button>
                    </flux:modal.close>
                    <flux:button variant="danger" wire:click="deleteEntry">Delete entry</flux:button>
                </div>
            </div>
        </flux:modal>

        <flux:modal :name="'edit-entry-'.$entryId" variant="flyout" class="w-full md:max-w-2xl">
            <form wire:submit="updateEntry" class="space-y-6">
                <flux:heading size="lg">Edit {{ $name }}</flux:heading>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="editName" label="Name" required />
                    <flux:input wire:model="editSortKey" label="Sort key" required />
                </div>

                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <flux:heading>Components</flux:heading>
                        <flux:dropdown>
                            <flux:button size="sm" icon="plus" icon:trailing="chevron-down">Add component</flux:button>
                            <flux:menu>
                                @foreach (TextComponentType::cases() as $type)
                                    <flux:menu.item :icon="$type->icon()" wire:click="addComponent('{{ $type->value }}')">{{ $type->label() }}</flux:menu.item>
                                @endforeach
                            </flux:menu>
                        </flux:dropdown>
                    </div>

                    @error('components')
                        <flux:text class="text-red-500">{{ $message }}</flux:text>
                    @enderror

                    <div wire:sort="sortComponent" class="space-y-3">
                        @forelse ($components as $index => $row)
                            @php($type = TextComponentType::from($row['type']))
                            <flux:card wire:key="component-{{ $row['key'] }}" wire:sort:item="{{ $row['key'] }}" class="space-y-3 p-4">
                                <div class="flex items-center gap-2">
                                    <span wire:sort:handle class="cursor-grab text-zinc-400" aria-label="Drag to reorder">
                                        <flux:icon.bars-2 class="size-5" />
                                    </span>
                                    <flux:badge size="sm" :icon="$type->icon()">{{ $type->label() }}</flux:badge>
                                    <flux:spacer />
                                    <flux:button type="button" size="xs" variant="ghost" icon="arrow-up" wire:click="moveComponent('{{ $row['key'] }}', -1)" :disabled="$loop->first" aria-label="Move up" />
                                    <flux:button type="button" size="xs" variant="ghost" icon="arrow-down" wire:click="moveComponent('{{ $row['key'] }}', 1)" :disabled="$loop->last" aria-label="Move down" />
                                    <flux:button type="button" size="xs" variant="ghost" icon="trash" wire:click="removeComponent('{{ $row['key'] }}')" aria-label="Remove component" />
                                </div>

                                @if ($type === TextComponentType::Header)
                                    <flux:input wire:model="components.{{ $index }}.text" label="Header text" />
                                @else
                                    @if ($type->usesSpeaker())
                                        <flux:select wire:model="components.{{ $index }}.speaker" label="Speaker" placeholder="Choose speaker…">
                                            @foreach (Speaker::cases() as $speaker)
                                                <flux:select.option :value="$speaker->value">{{ $speaker->label() }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                    @endif

                                    <x-text-library.markdown-field :model="'components.'.$index.'.text'" :label="$type->hasResponse() ? 'Prayer text' : 'Text'" />

                                    @if ($type->hasResponse())
                                        <flux:select wire:model="components.{{ $index }}.response_speaker" label="Response speaker" placeholder="Choose speaker…">
                                            @foreach (Speaker::cases() as $speaker)
                                                <flux:select.option :value="$speaker->value">{{ $speaker->label() }}</flux:select.option>
                                            @endforeach
                                        </flux:select>

                                        <x-text-library.markdown-field :model="'components.'.$index.'.response_text'" label="Response text" />
                                    @endif
                                @endif

                                @if ($type === TextComponentType::Header)
                                    <flux:error :name="'components.'.$index.'.text'" />
                                @endif
                                @if ($type->usesSpeaker())
                                    <flux:error :name="'components.'.$index.'.speaker'" />
                                @endif
                                @if ($type->hasResponse())
                                    <flux:error :name="'components.'.$index.'.response_speaker'" />
                                @endif
                            </flux:card>
                        @empty
                            <flux:text>No components yet. Use "Add component" to start.</flux:text>
                        @endforelse
                    </div>
                </div>

                <div class="flex gap-2">
                    <flux:spacer />
                    <flux:modal.close>
                        <flux:button variant="ghost">Cancel</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary">Save</flux:button>
                </div>
            </form>
        </flux:modal>
    @endcan

    @if ($open)
        <flux:card class="mt-2 ml-6 space-y-4">
            @forelse ($this->entry->components as $part)
                @switch($part->type)
                    @case(TextComponentType::Header)
                        <flux:heading size="lg" level="5">{{ $part->text }}</flux:heading>
                        @break
                    @case(TextComponentType::PlainText)
                        <x-text-library.markdown :text="$part->text" />
                        @break
                    @case(TextComponentType::SpeakerText)
                        <div>
                            <flux:text size="sm" class="font-semibold uppercase tracking-wide">{{ $part->speaker?->label() }}</flux:text>
                            <x-text-library.markdown :text="$part->text" />
                        </div>
                        @break
                    @case(TextComponentType::PrayerResponse)
                        <div class="space-y-3">
                            <div>
                                <flux:text size="sm" class="font-semibold uppercase tracking-wide">{{ $part->speaker?->label() }}</flux:text>
                                <x-text-library.markdown :text="$part->text" />
                            </div>
                            <div>
                                <flux:text size="sm" class="font-semibold uppercase tracking-wide">{{ $part->response_speaker?->label() }}</flux:text>
                                <x-text-library.markdown :text="$part->response_text" />
                            </div>
                        </div>
                        @break
                @endswitch
            @empty
                <flux:text>No text components yet.</flux:text>
            @endforelse
        </flux:card>
    @endif
</div>
