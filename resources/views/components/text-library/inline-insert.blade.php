@php
    use App\Enums\TextComponentType;
    $always ??= false;
    $label ??= 'Insert component here';
@endphp

@if ($draft !== null && $draftPosition === $position)
    <flux:card class="space-y-3 border-dashed p-4" wire:key="draft-{{ $draft['key'] }}">
        <flux:badge size="sm" :icon="TextComponentType::from($draft['type'])->icon()">New {{ strtolower(TextComponentType::from($draft['type'])->label()) }}</flux:badge>
        <x-text-library.component-fields :type="TextComponentType::from($draft['type'])" path="draft" />
        <div class="flex gap-2">
            <flux:spacer />
            <flux:button type="button" size="sm" variant="ghost" wire:click="cancelInlineAdd">Cancel</flux:button>
            <flux:button type="button" size="sm" variant="primary" wire:click="saveInlineAdd">Add</flux:button>
        </div>
    </flux:card>
@else
    <div class="{{ $always ? '' : 'group/insert relative flex h-3 items-center' }}" wire:key="insert-{{ $position }}">
        @unless ($always)
            <div class="pointer-events-none absolute inset-x-0 top-1/2 border-t border-dashed border-zinc-300 opacity-0 transition-opacity group-hover/insert:opacity-100 group-focus-within/insert:opacity-100 dark:border-white/20"></div>
        @endunless
        <flux:dropdown position="bottom" align="start" class="{{ $always ? '' : 'mx-auto opacity-0 transition-opacity group-hover/insert:opacity-100 group-focus-within/insert:opacity-100 focus-within:opacity-100' }}">
            <flux:button size="xs" :variant="$always ? 'filled' : 'subtle'" icon="plus" :aria-label="$label">{{ $always ? $label : '' }}</flux:button>
            <flux:menu>
                @foreach (TextComponentType::cases() as $type)
                    <flux:menu.item :icon="$type->icon()" wire:click="startInlineAdd('{{ $type->value }}', {{ $position }})">{{ $type->label() }}</flux:menu.item>
                @endforeach
            </flux:menu>
        </flux:dropdown>
    </div>
@endif
