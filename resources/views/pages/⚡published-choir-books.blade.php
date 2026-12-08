<?php

use App\Models\ChoirBook;
use App\Support\ChoirBookPdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::site')] #[Title('Choir Books')] class extends Component {
    private const URL_LIFETIME_MINUTES = 30;

    /**
     * @return Collection<int, ChoirBook>
     */
    #[Computed]
    public function books(): Collection
    {
        return ChoirBook::query()
            ->where('published', true)
            ->orderBy('sort_key')
            ->orderBy('name')
            ->get(['id', 'name', 'subtitle', 'semantic_version']);
    }

    /**
     * A temporary link to the book's generated PDF, or null when none has been generated.
     */
    public function pdfUrl(ChoirBook $book): ?string
    {
        $path = ChoirBookPdf::path($book);

        return Storage::exists($path)
            ? Storage::temporaryUrl($path, now()->addMinutes(self::URL_LIFETIME_MINUTES))
            : null;
    }
}; ?>

<flux:container class="space-y-8 py-10">
    <section>
        <flux:heading size="xl" level="1" class="mb-3">Choir Books</flux:heading>
        <flux:text size="lg">Choir books compiled for download as PDF.</flux:text>
    </section>

    <section class="border-t border-[var(--liturgical-border)]">
        @forelse ($this->books as $book)
            <div class="flex flex-wrap items-baseline gap-3 border-b border-[var(--liturgical-border)] py-3">
                <flux:heading size="lg" level="2">{{ $book->name }}</flux:heading>
                @if (filled($book->subtitle))
                    <flux:text size="sm" class="italic">{{ $book->subtitle }}</flux:text>
                @endif
                <flux:text size="sm" class="font-mono opacity-60">v{{ $book->semantic_version }}</flux:text>
                @if ($url = $this->pdfUrl($book))
                    <flux:button size="xs" variant="ghost" icon="arrow-down-tray" :href="$url" target="_blank" rel="noopener noreferrer" class="ml-auto">PDF</flux:button>
                @endif
            </div>
        @empty
            <flux:text class="py-4">No choir books are available yet.</flux:text>
        @endforelse
    </section>
</flux:container>
