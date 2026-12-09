<?php

use App\Models\Page;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public string $name;

    public bool $showTitle = true;

    #[Computed]
    public function page(): ?Page
    {
        return Page::query()
            ->published()
            ->where('name', $this->name)
            ->with('attachments')
            ->first();
    }
}; ?>

<div>
    <flux:container class="py-10">
        @if ($this->page)
            <article class="mx-auto max-w-3xl space-y-8">
                @if ($showTitle)
                    <flux:heading size="2xl" level="1">
                        {{ $this->page->name }}
                    </flux:heading>
                @endif

                <div class="prose prose-zinc dark:prose-invert max-w-none">
                    {!! $this->page->content !!}
                </div>

                @if ($this->page->attachments->isNotEmpty())
                    <div class="border-t pt-8">
                        <flux:heading size="lg" class="mb-4">Attachments</flux:heading>
                        <div class="space-y-2">
                            @foreach ($this->page->attachments as $file)
                                <a
                                    href="{{ $file->url }}"
                                    target="_blank"
                                    class="flex items-center gap-3 p-3 bg-zinc-50 dark:bg-zinc-800 rounded-lg hover:bg-zinc-100 dark:hover:bg-zinc-700 transition"
                                >
                                    @if ($file->isImage())
                                        <img src="{{ $file->url }}" alt="{{ $file->name }}" class="w-12 h-12 object-cover rounded" />
                                    @else
                                        <flux:icon.document-text class="size-12 text-zinc-400" />
                                    @endif
                                    <div>
                                        <flux:text size="sm" class="font-medium">{{ $file->name }}</flux:text>
                                        <flux:text size="xs" class="text-zinc-500">{{ $file->getHumanReadableSize() }}</flux:text>
                                    </div>
                                    <flux:icon.arrow-down-tray class="ml-auto size-5 text-zinc-400" />
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </article>
        @else
            <div class="mx-auto max-w-3xl py-16 text-center">
                <flux:heading size="xl" level="1">Coming soon</flux:heading>
            </div>
        @endif
    </flux:container>
</div>
