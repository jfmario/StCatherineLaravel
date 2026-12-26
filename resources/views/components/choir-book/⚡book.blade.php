<?php

use App\Enums\ChoirBookPieceType;
use App\Enums\PagePreference;
use App\Enums\PermissionName;
use App\Models\ChoirBook;
use App\Models\ChoirBookPiece;
use App\Models\MusicLibraryBook;
use App\Models\MusicLibraryChapter;
use App\Models\MusicLibraryEntry;
use App\Jobs\GenerateChoirBookPdf;
use App\Models\TextLibraryEntry;
use App\Support\ChoirBookPdf;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    public int $choirBookId;
    public string $name;
    public ?string $subtitle = null;
    public ?string $instructions = null;
    public bool $published = false;
    public string $sortKey;
    public string $semanticVersion;
    public string $date;
    public int $targetCopies;
    public bool $open = false;

    public string $editName = '';
    public string $editSortKey = '';
    public string $editSubtitle = '';
    public string $editInstructions = '';
    public bool $editPublished = false;
    public string $editSemanticVersion = '';
    public string $editDate = '';
    public string $editTargetCopies = '';

    public string $pieceType = '';
    public string $headerTitle = '';
    public string $headerContent = '';
    public string $selectedLibraryBookId = '';
    public string $selectedChapterId = '';
    public string $textLibraryEntryId = '';
    public string $musicLibraryEntryId = '';
    public string $pageStart = '';
    public string $pageEnd = '';
    public string $pagePreference = '';
    public bool $excludeFromToc = false;
    public string $tocName = '';
    public int $insertAnchorPieceId = 0;
    public string $insertPlacement = 'end';

    public int $editPieceId = 0;
    public string $editPieceType = '';
    public string $editPosition = '';
    public string $editHeaderTitle = '';
    public string $editHeaderContent = '';
    public string $editSelectedLibraryBookId = '';
    public string $editSelectedChapterId = '';
    public string $editTextLibraryEntryId = '';
    public string $editMusicLibraryEntryId = '';
    public string $editPageStart = '';
    public string $editPageEnd = '';
    public string $editPagePreference = '';
    public bool $editExcludeFromToc = false;
    public string $editTocName = '';

    /**
     * @return Collection<int, ChoirBookPiece>
     */
    #[Computed]
    public function pieces(): Collection
    {
        return ChoirBookPiece::query()
            ->where('choir_book_id', $this->choirBookId)
            ->orderBy('position')
            ->get();
    }

    /**
     * @return Collection<int, MusicLibraryBook>
     */
    #[Computed]
    public function libraryBooks(): Collection
    {
        return MusicLibraryBook::query()->orderBy('sort_key')->orderBy('name')->get(['id', 'name', 'sort_key']);
    }

    /**
     * @return Collection<int, MusicLibraryChapter>
     */
    public function chaptersFor(string $bookId): Collection
    {
        if ($bookId === '') {
            return new Collection;
        }

        return MusicLibraryChapter::query()
            ->where('music_library_book_id', $bookId)
            ->orderBy('sort_key')
            ->orderBy('name')
            ->get(['id', 'name', 'sort_key']);
    }

    /**
     * @return Collection<int, TextLibraryEntry|MusicLibraryEntry>
     */
    public function entriesFor(string $type, string $chapterId): Collection
    {
        if ($chapterId === '') {
            return new Collection;
        }

        $model = $type === ChoirBookPieceType::TextLibrary->value ? TextLibraryEntry::class : MusicLibraryEntry::class;

        return $model::query()
            ->where('music_library_chapter_id', $chapterId)
            ->orderBy('sort_key')
            ->orderBy('name')
            ->get(['id', 'name', 'sort_key']);
    }

    public function updatedPieceType(): void
    {
        $this->reset('selectedLibraryBookId', 'selectedChapterId', 'textLibraryEntryId', 'musicLibraryEntryId');
    }

    public function updatedSelectedLibraryBookId(): void
    {
        $this->reset('selectedChapterId', 'textLibraryEntryId', 'musicLibraryEntryId');
    }

    public function updatedSelectedChapterId(): void
    {
        $this->reset('textLibraryEntryId', 'musicLibraryEntryId');
    }

    public function updatedEditSelectedLibraryBookId(): void
    {
        $this->reset('editSelectedChapterId', 'editTextLibraryEntryId', 'editMusicLibraryEntryId');
    }

    public function updatedEditSelectedChapterId(): void
    {
        $this->reset('editTextLibraryEntryId', 'editMusicLibraryEntryId');
    }

    #[Computed]
    public function pdfAvailable(): bool
    {
        $book = ChoirBook::find($this->choirBookId);

        return $book !== null && Storage::exists(ChoirBookPdf::path($book));
    }

    #[Computed]
    public function pdfGenerating(): bool
    {
        $book = ChoirBook::find($this->choirBookId);

        return $book !== null && Cache::has(ChoirBookPdf::generatingKey($book));
    }

    public function generatePdf(): void
    {
        $this->authorizeManage();

        $book = ChoirBook::findOrFail($this->choirBookId);

        Cache::put(ChoirBookPdf::generatingKey($book), true, now()->addMinutes(15));
        GenerateChoirBookPdf::dispatch($book);

        unset($this->pdfAvailable, $this->pdfGenerating);

        if (! $this->pdfGenerating) {
            Flux::toast(variant: 'success', text: __('PDF generated.'));
        }
    }

    public function downloadPdf(): mixed
    {
        $this->authorizeManage();

        $path = ChoirBookPdf::path(ChoirBook::findOrFail($this->choirBookId));

        abort_unless(Storage::exists($path), 404);

        return Storage::download($path);
    }

    public function toggle(): void
    {
        $this->open = ! $this->open;
    }

    #[On('piece-deleted')]
    public function refreshPieces(): void
    {
        unset($this->pieces);
    }

    public function edit(): void
    {
        $this->authorizeManage();

        $book = ChoirBook::findOrFail($this->choirBookId);

        $this->reset('editName', 'editSubtitle', 'editInstructions', 'editSortKey', 'editSemanticVersion', 'editDate', 'editTargetCopies');
        $this->editName = $book->name;
        $this->editSubtitle = $book->subtitle ?? '';
        $this->editInstructions = $book->instructions ?? '';
        $this->editPublished = $book->published;
        $this->editSortKey = $book->sort_key;
        $this->editSemanticVersion = $book->semantic_version;
        $this->editDate = $book->date->format('Y-m-d');
        $this->editTargetCopies = (string) $book->target_copies;
        $this->resetValidation();

        Flux::modal('edit-choir-book-'.$this->choirBookId)->show();
    }

    public function updateChoirBook(): void
    {
        $this->authorizeManage();

        $validated = $this->validate([
            'editName' => ['required', 'string', 'max:255'],
            'editSubtitle' => ['nullable', 'string', 'max:255'],
            'editInstructions' => ['nullable', 'string'],
            'editPublished' => ['boolean'],
            'editSortKey' => ['required', 'string', 'max:255'],
            'editSemanticVersion' => ['required', 'string', 'max:255'],
            'editDate' => ['required', 'date'],
            'editTargetCopies' => ['required', 'integer', 'min:1'],
        ]);

        $book = ChoirBook::findOrFail($this->choirBookId);
        $book->update([
            'name' => $validated['editName'],
            'subtitle' => filled($validated['editSubtitle'] ?? null) ? $validated['editSubtitle'] : null,
            'instructions' => filled($validated['editInstructions'] ?? null) ? $validated['editInstructions'] : null,
            'published' => $validated['editPublished'],
            'sort_key' => $validated['editSortKey'],
            'semantic_version' => $validated['editSemanticVersion'],
            'date' => $validated['editDate'],
            'target_copies' => $validated['editTargetCopies'],
        ]);

        $this->name = $book->name;
        $this->subtitle = $book->subtitle;
        $this->instructions = $book->instructions;
        $this->published = $book->published;
        $this->sortKey = $book->sort_key;
        $this->semanticVersion = $book->semantic_version;
        $this->date = $book->date->format('Y-m-d');
        $this->targetCopies = $book->target_copies;

        $this->reset('editName', 'editSubtitle', 'editInstructions', 'editSortKey', 'editSemanticVersion', 'editDate', 'editTargetCopies');

        Flux::modal('edit-choir-book-'.$this->choirBookId)->close();
        Flux::toast(variant: 'success', text: __('Choir book updated.'));
    }

    public function deleteChoirBook(): void
    {
        $this->authorizeManage();

        ChoirBook::findOrFail($this->choirBookId)->delete();

        Flux::modal('delete-choir-book-'.$this->choirBookId)->close();
        Flux::toast(variant: 'success', text: __('Choir book deleted.'));

        $this->dispatch('choir-book-deleted');
    }

    public function startAddPiece(int $anchorPieceId = 0, string $placement = 'end'): void
    {
        $this->authorizeManage();

        abort_unless(in_array($placement, ['before', 'after', 'end'], true), 422);

        if ($anchorPieceId !== 0) {
            ChoirBookPiece::query()
                ->where('choir_book_id', $this->choirBookId)
                ->findOrFail($anchorPieceId);
        }

        $this->insertAnchorPieceId = $placement === 'end' ? 0 : $anchorPieceId;
        $this->insertPlacement = $this->insertAnchorPieceId === 0 ? 'end' : $placement;

        $this->resetValidation();
        Flux::modal('add-piece-'.$this->choirBookId)->show();
    }

    #[Computed]
    public function insertAnchorPiece(): ?ChoirBookPiece
    {
        if ($this->insertAnchorPieceId === 0) {
            return null;
        }

        return ChoirBookPiece::query()
            ->where('choir_book_id', $this->choirBookId)
            ->find($this->insertAnchorPieceId);
    }

    public function addPiece(): void
    {
        $this->authorizeManage();

        $rules = [
            'pieceType' => ['required', 'string', 'in:header,text_library,music_library'],
            'pagePreference' => ['nullable', 'string', 'in:recto,verso'],
            'tocName' => ['nullable', 'string', 'max:255'],
        ];

        if ($this->pieceType === 'header') {
            $rules['headerTitle'] = ['required', 'string', 'max:255'];
            $rules['headerContent'] = ['required', 'string'];
        } elseif ($this->pieceType === 'text_library') {
            $rules['textLibraryEntryId'] = ['required', 'integer', 'exists:text_library_entries,id'];
        } elseif ($this->pieceType === 'music_library') {
            $rules['musicLibraryEntryId'] = ['required', 'integer', 'exists:music_library_entries,id'];
            $rules['pageStart'] = ['nullable', 'integer', 'min:1'];
            $rules['pageEnd'] = ['nullable', 'integer', 'min:1'];
        }

        $validated = $this->validate($rules);

        $data = [];
        if ($this->pieceType === 'header') {
            $data = [
                'title' => $validated['headerTitle'],
                'content' => $validated['headerContent'],
            ];
        } elseif ($this->pieceType === 'text_library') {
            $data = ['text_library_entry_id' => (int) $validated['textLibraryEntryId']];
        } elseif ($this->pieceType === 'music_library') {
            $data = ['music_library_entry_id' => (int) $validated['musicLibraryEntryId']];
            if (filled($this->pageStart)) {
                $data['page_start'] = (int) $validated['pageStart'];
            }
            if (filled($this->pageEnd)) {
                $data['page_end'] = (int) $validated['pageEnd'];
            }
        }

        DB::transaction(function () use ($validated, $data): void {
            $anchor = $this->insertAnchorPiece;

            if ($anchor !== null && $this->insertPlacement !== 'end') {
                $position = $this->insertPlacement === 'before' ? $anchor->position : $anchor->position + 1;

                ChoirBookPiece::query()
                    ->where('choir_book_id', $this->choirBookId)
                    ->where('position', '>=', $position)
                    ->increment('position');
            } else {
                $position = ChoirBookPiece::query()
                    ->where('choir_book_id', $this->choirBookId)
                    ->max('position') + 1;
            }

            ChoirBookPiece::create([
                'choir_book_id' => $this->choirBookId,
                'position' => $position,
                'type' => $validated['pieceType'],
                'data' => $data,
                'page_preference' => filled($validated['pagePreference'] ?? null) ? $validated['pagePreference'] : null,
                'exclude_from_toc' => $this->excludeFromToc,
                'toc_name' => filled($validated['tocName'] ?? null) ? $validated['tocName'] : null,
            ]);
        });

        unset($this->pieces, $this->insertAnchorPiece);
        $this->reset('pieceType', 'headerTitle', 'headerContent', 'selectedLibraryBookId', 'selectedChapterId', 'textLibraryEntryId', 'musicLibraryEntryId', 'pageStart', 'pageEnd', 'pagePreference', 'excludeFromToc', 'tocName', 'insertAnchorPieceId', 'insertPlacement');

        Flux::modal('add-piece-'.$this->choirBookId)->close();
        Flux::toast(variant: 'success', text: __('Piece added.'));
    }

    public function editPiece(int $pieceId): void
    {
        $this->authorizeManage();

        $piece = ChoirBookPiece::findOrFail($pieceId);

        $this->reset('editHeaderTitle', 'editHeaderContent', 'editSelectedLibraryBookId', 'editSelectedChapterId', 'editTextLibraryEntryId', 'editMusicLibraryEntryId', 'editPageStart', 'editPageEnd');

        $this->editPieceId = $piece->id;
        $this->editPieceType = $piece->type->value;
        $this->editPosition = (string) $piece->position;
        $this->editPagePreference = $piece->page_preference?->value ?? '';
        $this->editExcludeFromToc = $piece->exclude_from_toc;
        $this->editTocName = $piece->toc_name ?? '';

        if ($piece->type === ChoirBookPieceType::Header) {
            $this->editHeaderTitle = $piece->data['title'] ?? '';
            $this->editHeaderContent = $piece->data['content'] ?? '';
        } elseif ($piece->type === ChoirBookPieceType::TextLibrary) {
            $this->editTextLibraryEntryId = (string) ($piece->data['text_library_entry_id'] ?? '');
            $this->preselectEditChapter($piece->text_library_entry?->chapter);
        } elseif ($piece->type === ChoirBookPieceType::MusicLibrary) {
            $this->editMusicLibraryEntryId = (string) ($piece->data['music_library_entry_id'] ?? '');
            $this->preselectEditChapter($piece->music_library_entry?->chapter);
            $this->editPageStart = (string) ($piece->data['page_start'] ?? '');
            $this->editPageEnd = (string) ($piece->data['page_end'] ?? '');
        }

        $this->resetValidation();
        Flux::modal('edit-piece-'.$pieceId)->show();
    }

    public function updatePiece(int $pieceId): void
    {
        $this->authorizeManage();

        abort_unless($pieceId === $this->editPieceId, 422);

        $rules = [
            'editPosition' => ['required', 'integer', 'min:1'],
            'editPagePreference' => ['nullable', 'string', 'in:recto,verso'],
            'editTocName' => ['nullable', 'string', 'max:255'],
        ];

        if ($this->editPieceType === 'header') {
            $rules['editHeaderTitle'] = ['required', 'string', 'max:255'];
            $rules['editHeaderContent'] = ['required', 'string'];
        } elseif ($this->editPieceType === 'text_library') {
            $rules['editTextLibraryEntryId'] = ['required', 'integer', 'exists:text_library_entries,id'];
        } elseif ($this->editPieceType === 'music_library') {
            $rules['editMusicLibraryEntryId'] = ['required', 'integer', 'exists:music_library_entries,id'];
            $rules['editPageStart'] = ['nullable', 'integer', 'min:1'];
            $rules['editPageEnd'] = ['nullable', 'integer', 'min:1'];
        }

        $validated = $this->validate($rules);

        $piece = ChoirBookPiece::findOrFail($pieceId);

        $data = $piece->data;
        if ($this->editPieceType === 'header') {
            $data = [
                'title' => $validated['editHeaderTitle'],
                'content' => $validated['editHeaderContent'],
            ];
        } elseif ($this->editPieceType === 'text_library') {
            $data = ['text_library_entry_id' => (int) $validated['editTextLibraryEntryId']];
        } elseif ($this->editPieceType === 'music_library') {
            $data = ['music_library_entry_id' => (int) $validated['editMusicLibraryEntryId']];
            if (filled($this->editPageStart)) {
                $data['page_start'] = (int) $validated['editPageStart'];
            }
            if (filled($this->editPageEnd)) {
                $data['page_end'] = (int) $validated['editPageEnd'];
            }
        }

        DB::transaction(function () use ($piece, $validated, $data): void {
            $newPosition = (int) $validated['editPosition'];
            $oldPosition = $piece->position;

            if ($newPosition !== $oldPosition) {
                $maxPosition = ChoirBookPiece::query()
                    ->where('choir_book_id', $this->choirBookId)
                    ->max('position');

                $newPosition = min($newPosition, $maxPosition);

                if ($newPosition < $oldPosition) {
                    ChoirBookPiece::query()
                        ->where('choir_book_id', $this->choirBookId)
                        ->where('position', '>=', $newPosition)
                        ->where('position', '<', $oldPosition)
                        ->increment('position');
                } elseif ($newPosition > $oldPosition) {
                    ChoirBookPiece::query()
                        ->where('choir_book_id', $this->choirBookId)
                        ->where('position', '>', $oldPosition)
                        ->where('position', '<=', $newPosition)
                        ->decrement('position');
                }
            }

            $piece->update([
                'position' => $newPosition,
                'data' => $data,
                'page_preference' => filled($validated['editPagePreference'] ?? null) ? $validated['editPagePreference'] : null,
                'exclude_from_toc' => $this->editExcludeFromToc,
                'toc_name' => filled($validated['editTocName'] ?? null) ? $validated['editTocName'] : null,
            ]);
        });

        unset($this->pieces);
        Flux::modal('edit-piece-'.$pieceId)->close();
        Flux::toast(variant: 'success', text: __('Piece updated.'));
    }

    public function deletePiece(int $pieceId): void
    {
        $this->authorizeManage();

        ChoirBookPiece::findOrFail($pieceId)->delete();

        Flux::modal('delete-piece-'.$pieceId)->close();
        Flux::toast(variant: 'success', text: __('Piece deleted.'));

        $this->dispatch('piece-deleted');
    }

    public function movePieceUp(int $pieceId): void
    {
        $this->authorizeManage();

        $piece = ChoirBookPiece::findOrFail($pieceId);
        $previous = ChoirBookPiece::query()
            ->where('choir_book_id', $this->choirBookId)
            ->where('position', '<', $piece->position)
            ->orderBy('position', 'desc')
            ->first();

        if ($previous) {
            $tempPosition = $piece->position;
            $piece->update(['position' => $previous->position]);
            $previous->update(['position' => $tempPosition]);

            unset($this->pieces);
        }
    }

    public function movePieceDown(int $pieceId): void
    {
        $this->authorizeManage();

        $piece = ChoirBookPiece::findOrFail($pieceId);
        $next = ChoirBookPiece::query()
            ->where('choir_book_id', $this->choirBookId)
            ->where('position', '>', $piece->position)
            ->orderBy('position')
            ->first();

        if ($next) {
            $tempPosition = $piece->position;
            $piece->update(['position' => $next->position]);
            $next->update(['position' => $tempPosition]);

            unset($this->pieces);
        }
    }

    private function preselectEditChapter(?MusicLibraryChapter $chapter): void
    {
        $this->editSelectedChapterId = $chapter ? (string) $chapter->id : '';
        $this->editSelectedLibraryBookId = $chapter ? (string) $chapter->music_library_book_id : '';
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can(PermissionName::ManageChoirBook->value), 403);
    }
}; ?>

<div class="border-b border-[var(--liturgical-border)] py-3">
    <div class="flex items-baseline gap-3">
        <flux:heading size="lg" level="2">
            <button type="button" wire:click="toggle" aria-expanded="{{ $open ? 'true' : 'false' }}" class="flex cursor-pointer items-center gap-2 text-left">
                <flux:icon.chevron-right class="size-5 shrink-0 transition-transform {{ $open ? 'rotate-90' : '' }}" />
                {{ $name }}
            </button>
        </flux:heading>
        @if (filled($subtitle))
            <flux:text size="sm" class="italic">{{ $subtitle }}</flux:text>
        @endif
        @if ($published)
            <flux:badge size="sm" color="green">Published</flux:badge>
        @endif
        <flux:text size="sm" class="font-mono opacity-60">{{ $sortKey }}</flux:text>
        <flux:text size="sm" class="font-mono opacity-60">v{{ $semanticVersion }}</flux:text>
        <flux:text size="sm" class="opacity-60">{{ $date }}</flux:text>
        <flux:text size="sm" class="opacity-60">{{ $targetCopies }} copies</flux:text>
        <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="edit" aria-label="Edit choir book" />
        <flux:modal.trigger :name="'delete-choir-book-'.$choirBookId">
            <flux:button size="xs" variant="ghost" icon="trash" aria-label="Delete choir book" />
        </flux:modal.trigger>
        <div class="ml-auto flex items-center gap-2" @if ($this->pdfGenerating) wire:poll.2s @endif>
            @if ($this->pdfGenerating)
                <flux:text size="sm" class="opacity-60">Generating PDF...</flux:text>
            @endif
            @if ($this->pdfAvailable)
                <flux:button size="xs" variant="ghost" icon="arrow-down-tray" wire:click="downloadPdf">Download PDF</flux:button>
            @endif
            <flux:button size="xs" variant="ghost" icon="document" wire:click="generatePdf" :disabled="$this->pdfGenerating">Generate PDF</flux:button>
        </div>
    </div>

    <flux:modal :name="'edit-choir-book-'.$choirBookId" class="md:w-96">
        <form wire:submit="updateChoirBook" class="space-y-6">
            <flux:heading size="lg">Edit {{ $name }}</flux:heading>
            <flux:input wire:model.live="editName" label="Name" required />
            <flux:input wire:model.live="editSubtitle" label="Subtitle" />
            <flux:input wire:model.live="editSortKey" label="Sort key" required />
            <flux:input wire:model.live="editSemanticVersion" label="Semantic Version" required />
            <flux:input wire:model.live="editDate" type="date" label="Date" required />
            <flux:input wire:model.live="editTargetCopies" type="number" label="Target Copies" min="1" required />
            <flux:switch wire:model="editPublished" label="Published" description="Published choir books are listed on the public Choir Books page." />
            <flux:textarea wire:model.live="editInstructions" label="Instructions" rows="6" description="Printed on a recto page before the table of contents. Separate paragraphs with a blank line." />
            <div class="flex">
                <flux:spacer />
                <flux:button type="submit" variant="primary">Save</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal :name="'delete-choir-book-'.$choirBookId" class="md:w-96">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Delete {{ $name }}?</flux:heading>
                <flux:text class="mt-2">This permanently deletes the choir book and all of its pieces. This cannot be undone.</flux:text>
            </div>
            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="deleteChoirBook">Delete choir book</flux:button>
            </div>
        </div>
    </flux:modal>

    @if ($open)
        <div class="mt-4 ml-7 space-y-1">
            @forelse ($this->pieces as $piece)
                <div class="flex items-center gap-1 rounded border border-zinc-200 px-2 py-1 dark:border-zinc-700">
                    <flux:button size="xs" variant="ghost" icon="chevron-up" wire:click="movePieceUp({{ $piece->id }})" aria-label="Move up" />
                    <flux:button size="xs" variant="ghost" icon="chevron-down" wire:click="movePieceDown({{ $piece->id }})" aria-label="Move down" />
                    <flux:text size="sm" class="w-8 shrink-0 font-mono opacity-60">#{{ $piece->position }}</flux:text>
                    <div class="min-w-0 flex-1 truncate text-sm">
                        @if ($piece->type === \App\Enums\ChoirBookPieceType::Header)
                            <strong>{{ $piece->data['title'] ?? '' }}</strong>
                            <span class="opacity-70">{{ Str::limit($piece->data['content'] ?? '', 80) }}</span>
                        @elseif ($piece->type === \App\Enums\ChoirBookPieceType::TextLibrary)
                            Text: {{ $piece->text_library_entry?->name ?? 'Unknown' }}
                        @elseif ($piece->type === \App\Enums\ChoirBookPieceType::MusicLibrary)
                            Music: {{ $piece->music_library_entry?->name ?? 'Unknown' }}
                            @if (isset($piece->data['page_start']) || isset($piece->data['page_end']))
                                <span class="opacity-70">(pp. {{ $piece->data['page_start'] ?? '?' }}-{{ $piece->data['page_end'] ?? '?' }})</span>
                            @endif
                        @endif
                    </div>
                    <flux:dropdown>
                        <flux:button size="xs" variant="ghost" icon="plus" aria-label="Add piece near this one" />
                        <flux:menu>
                            <flux:menu.item icon="arrow-up" wire:click="startAddPiece({{ $piece->id }}, 'before')">Add before</flux:menu.item>
                            <flux:menu.item icon="arrow-down" wire:click="startAddPiece({{ $piece->id }}, 'after')">Add after</flux:menu.item>
                        </flux:menu>
                    </flux:dropdown>
                    <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="editPiece({{ $piece->id }})" aria-label="Edit piece" />
                    <flux:modal.trigger :name="'delete-piece-'.$piece->id">
                        <flux:button size="xs" variant="ghost" icon="trash" aria-label="Delete piece" />
                    </flux:modal.trigger>
                </div>

                <flux:modal :name="'edit-piece-'.$piece->id" class="md:w-96">
                    @if ($editPieceId === $piece->id)
                    <form wire:submit="updatePiece({{ $piece->id }})" class="space-y-6">
                        <flux:heading size="lg">Edit Piece</flux:heading>

                        <flux:input wire:model="editPosition" type="number" label="Position (Sort Key)" min="1" required description="The order position of this piece in the choir book." />

                        @if ($piece->type === \App\Enums\ChoirBookPieceType::Header)
                            <flux:input wire:model="editHeaderTitle" label="Title" required />
                            <flux:textarea wire:model="editHeaderContent" label="Content" required />
                        @elseif ($piece->type !== \App\Enums\ChoirBookPieceType::Header)
                            @if ($editPieceId === $piece->id)
                                @php
                                    $editEntryProperty = $piece->type === \App\Enums\ChoirBookPieceType::TextLibrary ? 'editTextLibraryEntryId' : 'editMusicLibraryEntryId';
                                @endphp
                                <flux:select wire:model.live="editSelectedLibraryBookId" label="Book" required>
                                    <option value="">Select book...</option>
                                    @foreach ($this->libraryBooks as $libraryBook)
                                        <option value="{{ $libraryBook->id }}">{{ $libraryBook->sort_key }} · {{ $libraryBook->name }}</option>
                                    @endforeach
                                </flux:select>
                                <flux:select wire:model.live="editSelectedChapterId" label="Chapter" :disabled="$editSelectedLibraryBookId === ''" required>
                                    <option value="">Select chapter...</option>
                                    @foreach ($this->chaptersFor($editSelectedLibraryBookId) as $chapter)
                                        <option value="{{ $chapter->id }}">{{ $chapter->sort_key }} · {{ $chapter->name }}</option>
                                    @endforeach
                                </flux:select>
                                <flux:select wire:model="{{ $editEntryProperty }}" label="Piece" :disabled="$editSelectedChapterId === ''" required>
                                    <option value="">Select piece...</option>
                                    @foreach ($this->entriesFor($piece->type->value, $editSelectedChapterId) as $entry)
                                        <option value="{{ $entry->id }}">{{ $entry->sort_key }} · {{ $entry->name }}</option>
                                    @endforeach
                                </flux:select>
                            @endif
                            @if ($piece->type === \App\Enums\ChoirBookPieceType::MusicLibrary)
                            <flux:input wire:model="editPageStart" type="number" label="Page Start" min="1" />
                            <flux:input wire:model="editPageEnd" type="number" label="Page End" min="1" />
                            @endif
                        @endif

                        <flux:select wire:model="editPagePreference" label="Page Preference">
                            <option value="">No preference</option>
                            <option value="recto">Recto (right)</option>
                            <option value="verso">Verso (left)</option>
                        </flux:select>

                        <flux:input wire:model="editTocName" label="TOC Name" description="Overrides the title shown in the table of contents." />

                        <flux:checkbox wire:model="editExcludeFromToc" label="Exclude from table of contents" />

                        <div class="flex">
                            <flux:spacer />
                            <flux:button type="submit" variant="primary">Save</flux:button>
                        </div>
                    </form>
                    @endif
                </flux:modal>

                <flux:modal :name="'delete-piece-'.$piece->id" class="md:w-96">
                    <div class="space-y-6">
                        <div>
                            <flux:heading size="lg">Delete piece?</flux:heading>
                            <flux:text class="mt-2">This permanently deletes the piece. This cannot be undone.</flux:text>
                        </div>
                        <div class="flex gap-2">
                            <flux:spacer />
                            <flux:modal.close>
                                <flux:button variant="ghost">Cancel</flux:button>
                            </flux:modal.close>
                            <flux:button variant="danger" wire:click="deletePiece({{ $piece->id }})">Delete piece</flux:button>
                        </div>
                    </div>
                </flux:modal>
            @empty
                <flux:text>No pieces yet.</flux:text>
            @endforelse

            <flux:button size="sm" icon="plus" class="mt-2" wire:click="startAddPiece">Add Piece</flux:button>

            <flux:modal :name="'add-piece-'.$choirBookId" class="md:w-96">
                <form wire:submit="addPiece" class="space-y-6">
                    <flux:heading size="lg">Add Piece to {{ $name }}</flux:heading>

                    <flux:select wire:model.live="pieceType" label="Type" required>
                        <option value="">Select type...</option>
                        <option value="header">Header</option>
                        <option value="text_library">Text Library</option>
                        <option value="music_library">Music Library</option>
                    </flux:select>

                    @if ($pieceType === 'header')
                        <flux:input wire:model="headerTitle" label="Title" required />
                        <flux:textarea wire:model="headerContent" label="Content" required />
                    @elseif (in_array($pieceType, ['text_library', 'music_library'], true))
                        <flux:select wire:model.live="selectedLibraryBookId" label="Book" required>
                            <option value="">Select book...</option>
                            @foreach ($this->libraryBooks as $libraryBook)
                                <option value="{{ $libraryBook->id }}">{{ $libraryBook->sort_key }} · {{ $libraryBook->name }}</option>
                            @endforeach
                        </flux:select>
                        <flux:select wire:model.live="selectedChapterId" label="Chapter" :disabled="$selectedLibraryBookId === ''" required>
                            <option value="">Select chapter...</option>
                            @foreach ($this->chaptersFor($selectedLibraryBookId) as $chapter)
                                <option value="{{ $chapter->id }}">{{ $chapter->sort_key }} · {{ $chapter->name }}</option>
                            @endforeach
                        </flux:select>
                        <flux:select wire:model="{{ $pieceType === 'text_library' ? 'textLibraryEntryId' : 'musicLibraryEntryId' }}" label="Piece" :disabled="$selectedChapterId === ''" required>
                            <option value="">Select piece...</option>
                            @foreach ($this->entriesFor($pieceType, $selectedChapterId) as $entry)
                                <option value="{{ $entry->id }}">{{ $entry->sort_key }} · {{ $entry->name }}</option>
                            @endforeach
                        </flux:select>
                        @if ($pieceType === 'music_library')
                        <flux:input wire:model="pageStart" type="number" label="Page Start" min="1" />
                        <flux:input wire:model="pageEnd" type="number" label="Page End" min="1" />
                        @endif
                    @endif

                    <flux:select wire:model="pagePreference" label="Page Preference">
                        <option value="">No preference</option>
                        <option value="recto">Recto (right)</option>
                        <option value="verso">Verso (left)</option>
                    </flux:select>

                    <flux:input wire:model="tocName" label="TOC Name" description="Overrides the title shown in the table of contents." />

                    <flux:checkbox wire:model="excludeFromToc" label="Exclude from table of contents" />

                    <flux:text size="sm" class="opacity-80">
                        @if ($this->insertAnchorPiece && $insertPlacement !== 'end')
                            Piece will be added {{ $insertPlacement }} #{{ $this->insertAnchorPiece->position }}. Use arrows to reorder.
                        @else
                            Piece will be added to the end. Use arrows to reorder.
                        @endif
                    </flux:text>

                    <div class="flex">
                        <flux:spacer />
                        <flux:button type="submit" variant="primary">Add</flux:button>
                    </div>
                </form>
            </flux:modal>
        </div>
    @endif
</div>
