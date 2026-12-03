@php
    use App\Enums\TextComponentType;
    $always ??= false;
    $label ??= 'Insert component here';
@endphp

@if ($draft !== null && $editingComponentId === null && $draftPosition === $position)
    @include('components.text-library.inline-editor')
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
