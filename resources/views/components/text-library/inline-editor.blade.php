@php
    use App\Enums\TextComponentType;
    $type = TextComponentType::from($draft['type']);
    $isEditing = $editingComponentId !== null;
@endphp

<flux:card class="space-y-3 border-dashed p-4" wire:key="draft-{{ $draft['key'] }}">
    <flux:badge size="sm" :icon="$type->icon()">{{ $isEditing ? 'Editing' : 'New' }} {{ strtolower($type->label()) }}</flux:badge>
    <x-text-library.component-fields :type="$type" path="draft" />
    <div class="flex gap-2">
        <flux:spacer />
        <flux:button type="button" size="sm" variant="ghost" wire:click="cancelInlineDraft">Cancel</flux:button>
        <flux:button type="button" size="sm" variant="primary" wire:click="{{ $isEditing ? 'saveInlineEdit' : 'saveInlineAdd' }}">{{ $isEditing ? 'Save' : 'Add' }}</flux:button>
    </div>
</flux:card>
