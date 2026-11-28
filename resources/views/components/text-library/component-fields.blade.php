@props(['type', 'path'])

@php
    use App\Enums\Speaker;
    use App\Enums\TextComponentType;
@endphp

<div class="space-y-3">
    @if ($type === TextComponentType::Header)
        <flux:input wire:model="{{ $path }}.text" label="Header text" />
        <flux:error :name="$path.'.text'" />
    @else
        @if ($type->usesSpeaker())
            <flux:select wire:model="{{ $path }}.speaker" label="Speaker" placeholder="Choose speaker…">
                @foreach (Speaker::cases() as $speaker)
                    <flux:select.option :value="$speaker->value">{{ $speaker->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:error :name="$path.'.speaker'" />
        @endif

        <x-text-library.markdown-field :model="$path.'.text'" :label="$type->hasResponse() ? 'Prayer text' : 'Text'" />

        @if ($type->hasResponse())
            <flux:select wire:model="{{ $path }}.response_speaker" label="Response speaker" placeholder="Choose speaker…">
                @foreach (Speaker::cases() as $speaker)
                    <flux:select.option :value="$speaker->value">{{ $speaker->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:error :name="$path.'.response_speaker'" />

            <x-text-library.markdown-field :model="$path.'.response_text'" label="Response text" />
        @endif
    @endif
</div>
