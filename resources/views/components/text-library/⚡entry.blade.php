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
    public string $editPdfDisplayName = '';
    public string $editSortKey = '';

    /** @var array<string, mixed>|null */
    public ?array $draft = null;

    public int $draftPosition = 0;

    public ?int $editingComponentId = null;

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
     * Load the entry details into the editor and open it.
     */
    public function edit(): void
    {
        $this->authorizeManageTextLibrary();

        $entry = TextLibraryEntry::findOrFail($this->entryId);

        $this->editName = $entry->name;
        $this->editPdfDisplayName = $entry->pdf_display_name ?? '';
        $this->editSortKey = $entry->sort_key;
        $this->resetValidation();

        Flux::modal('edit-entry-'.$this->entryId)->show();
    }

    /**
     * Save the entry details.
     */
    public function updateEntry(): void
    {
        $this->authorizeManageTextLibrary();

        $validated = $this->validate([
            'editName' => ['required', 'string', 'max:255'],
            'editPdfDisplayName' => ['nullable', 'string', 'max:255'],
            'editSortKey' => ['required', 'string', 'max:255'],
        ]);

        $entry = TextLibraryEntry::findOrFail($this->entryId);
        $entry->update([
            'name' => $validated['editName'],
            'pdf_display_name' => $validated['editPdfDisplayName'],
            'sort_key' => $validated['editSortKey'],
        ]);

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

        <flux:modal :name="'edit-entry-'.$entryId" variant="flyout" class="w-full md:max-w-lg">
            <form wire:submit="updateEntry" class="space-y-6">
                <flux:heading size="lg">Edit {{ $name }}</flux:heading>

                <div class="space-y-4">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="editName" label="Name" required />
                        <flux:input wire:model="editSortKey" label="Sort key" required />
                    </div>
                    <flux:input wire:model="editPdfDisplayName" label="PDF Display Name (optional)" description="When set, this name will be used in PDFs instead of the regular name" />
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
        @php($canManage = auth()->user()?->can(PermissionName::ManageTextLibrary->value) ?? false)
        @php($parts = $this->entry->components)
        <flux:card class="mt-2 ml-6 space-y-2">
            @foreach ($parts as $position => $part)
                @if ($canManage)
                    @include('components.text-library.inline-insert', ['position' => $position])
                @endif

                @if ($canManage && $draft !== null && $editingComponentId === $part->id)
                    @include('components.text-library.inline-editor')
                @else
                <div wire:key="part-{{ $part->id }}" class="group/part relative">
                    @if ($canManage)
                        <div class="absolute top-0 right-0 flex gap-0.5 rounded-md bg-white/90 opacity-0 transition-opacity group-hover/part:opacity-100 group-focus-within/part:opacity-100 max-md:opacity-100 dark:bg-zinc-900/90">
                            <flux:button type="button" size="xs" variant="ghost" icon="arrow-up" wire:click="moveSavedComponent({{ $part->id }}, -1)" :disabled="$loop->first" aria-label="Move up" />
                            <flux:button type="button" size="xs" variant="ghost" icon="arrow-down" wire:click="moveSavedComponent({{ $part->id }}, 1)" :disabled="$loop->last" aria-label="Move down" />
                            <flux:button type="button" size="xs" variant="ghost" icon="pencil-square" wire:click="startInlineEdit({{ $part->id }})" aria-label="Edit component" />
                            <flux:button type="button" size="xs" variant="ghost" icon="trash" wire:click="deleteComponent({{ $part->id }})" wire:confirm="Delete this component? This cannot be undone." aria-label="Delete component" />
                        </div>
                    @endif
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
                </div>
                @endif
            @endforeach

            @if ($parts->isEmpty() && ! $canManage)
                <flux:text>No text components yet.</flux:text>
            @endif

            @if ($canManage)
                @include('components.text-library.inline-insert', ['position' => $parts->count(), 'label' => $parts->isEmpty() ? 'Add first component' : 'Add component', 'always' => true])
            @endif
        </flux:card>
    @endif
</div>
