<?php

use App\Enums\CongregationBookletEntryType;
use App\Enums\PermissionName;
use App\Enums\Speaker;
use App\Jobs\GenerateCongregationBookletPdf;
use App\Models\CongregationBooklet;
use App\Models\CongregationBookletEntry;
use App\Models\MusicLibraryBook;
use App\Models\MusicLibraryChapter;
use App\Models\TextLibraryEntry;
use App\Support\CongregationBookletPdf;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    public int $congregationBookletId;

    public string $name;

    public ?string $subtitle = null;

    public ?string $description = null;

    public string $sortKey;

    public string $semanticVersion;

    public string $date;

    public bool $open = false;

    public string $editName = '';

    public string $editSubtitle = '';

    public string $editDescription = '';

    public string $editSortKey = '';

    public string $editSemanticVersion = '';

    public string $editDate = '';

    public string $entryType = '';

    public string $entryTitle = '';

    public string $entryText = '';

    public string $entrySpeaker = '';

    public string $entryResponseSpeaker = '';

    public string $entryResponseText = '';

    public bool $showTitle = true;

    public string $selectedLibraryBookId = '';

    public string $selectedChapterId = '';

    public string $textLibraryEntryId = '';

    public int $insertAnchorEntryId = 0;

    public string $insertPlacement = 'end';

    public int $editEntryId = 0;

    public string $editEntryTitle = '';

    public string $editEntryText = '';

    public string $editEntrySpeaker = '';

    public string $editEntryResponseSpeaker = '';

    public string $editEntryResponseText = '';

    public bool $editShowTitle = true;

    public string $editSelectedLibraryBookId = '';

    public string $editSelectedChapterId = '';

    public string $editTextLibraryEntryId = '';

    /**
     * @return Collection<int, CongregationBookletEntry>
     */
    #[Computed]
    public function entries(): Collection
    {
        return CongregationBookletEntry::query()
            ->where('congregation_booklet_id', $this->congregationBookletId)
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
     * @return Collection<int, TextLibraryEntry>
     */
    public function textEntriesFor(string $chapterId): Collection
    {
        if ($chapterId === '') {
            return new Collection;
        }

        return TextLibraryEntry::query()
            ->where('music_library_chapter_id', $chapterId)
            ->orderBy('sort_key')
            ->orderBy('name')
            ->get(['id', 'name', 'sort_key']);
    }

    public function updatedEntryType(): void
    {
        $this->reset('selectedLibraryBookId', 'selectedChapterId', 'textLibraryEntryId', 'showTitle');
    }

    public function updatedSelectedLibraryBookId(): void
    {
        $this->reset('selectedChapterId', 'textLibraryEntryId');
    }

    public function updatedSelectedChapterId(): void
    {
        $this->reset('textLibraryEntryId');
    }

    public function updatedEditSelectedLibraryBookId(): void
    {
        $this->reset('editSelectedChapterId', 'editTextLibraryEntryId');
    }

    public function updatedEditSelectedChapterId(): void
    {
        $this->reset('editTextLibraryEntryId');
    }

    #[Computed]
    public function pdfAvailable(): bool
    {
        $booklet = CongregationBooklet::find($this->congregationBookletId);

        return $booklet !== null && Storage::exists(CongregationBookletPdf::path($booklet));
    }

    #[Computed]
    public function pdfGenerating(): bool
    {
        $booklet = CongregationBooklet::find($this->congregationBookletId);

        return $booklet !== null && Cache::has(CongregationBookletPdf::generatingKey($booklet));
    }

    public function generatePdf(): void
    {
        $this->authorizeManage();

        $booklet = CongregationBooklet::findOrFail($this->congregationBookletId);

        Cache::put(CongregationBookletPdf::generatingKey($booklet), true, now()->addMinutes(15));
        GenerateCongregationBookletPdf::dispatch($booklet);

        unset($this->pdfAvailable, $this->pdfGenerating);

        if (! $this->pdfGenerating) {
            Flux::toast(variant: 'success', text: __('PDF generated.'));
        }
    }

    public function downloadPdf(): mixed
    {
        $this->authorizeManage();

        $path = CongregationBookletPdf::path(CongregationBooklet::findOrFail($this->congregationBookletId));

        abort_unless(Storage::exists($path), 404);

        return Storage::download($path);
    }

    public function toggle(): void
    {
        $this->open = ! $this->open;
    }

    #[On('entry-deleted')]
    public function refreshEntries(): void
    {
        unset($this->entries);
    }

    public function edit(): void
    {
        $this->authorizeManage();

        $booklet = CongregationBooklet::findOrFail($this->congregationBookletId);

        $this->reset('editName', 'editSubtitle', 'editDescription', 'editSortKey', 'editSemanticVersion', 'editDate');
        $this->editName = $booklet->name;
        $this->editSubtitle = $booklet->subtitle ?? '';
        $this->editDescription = $booklet->description ?? '';
        $this->editSortKey = $booklet->sort_key;
        $this->editSemanticVersion = $booklet->semantic_version;
        $this->editDate = $booklet->date->format('Y-m-d');
        $this->resetValidation();

        Flux::modal('edit-congregation-booklet-'.$this->congregationBookletId)->show();
    }

    public function updateCongregationBooklet(): void
    {
        $this->authorizeManage();

        $validated = $this->validate([
            'editName' => ['required', 'string', 'max:255'],
            'editSubtitle' => ['nullable', 'string', 'max:255'],
            'editDescription' => ['nullable', 'string'],
            'editSortKey' => ['required', 'string', 'max:255'],
            'editSemanticVersion' => ['required', 'string', 'max:255'],
            'editDate' => ['required', 'date'],
        ]);

        $booklet = CongregationBooklet::findOrFail($this->congregationBookletId);
        $booklet->update([
            'name' => $validated['editName'],
            'subtitle' => $this->filledString($validated['editSubtitle'] ?? null),
            'description' => $this->filledString($validated['editDescription'] ?? null),
            'sort_key' => $validated['editSortKey'],
            'semantic_version' => $validated['editSemanticVersion'],
            'date' => $validated['editDate'],
        ]);

        $this->name = $booklet->name;
        $this->subtitle = $booklet->subtitle;
        $this->description = $booklet->description;
        $this->sortKey = $booklet->sort_key;
        $this->semanticVersion = $booklet->semantic_version;
        $this->date = $booklet->date->format('Y-m-d');

        $this->reset('editName', 'editSubtitle', 'editDescription', 'editSortKey', 'editSemanticVersion', 'editDate');

        Flux::modal('edit-congregation-booklet-'.$this->congregationBookletId)->close();
        Flux::toast(variant: 'success', text: __('Congregation booklet updated.'));
    }

    public function deleteCongregationBooklet(): void
    {
        $this->authorizeManage();

        CongregationBooklet::findOrFail($this->congregationBookletId)->delete();

        Flux::modal('delete-congregation-booklet-'.$this->congregationBookletId)->close();
        Flux::toast(variant: 'success', text: __('Congregation booklet deleted.'));

        $this->dispatch('congregation-booklet-deleted');
    }

    public function startAddEntry(int $anchorEntryId = 0, string $placement = 'end'): void
    {
        $this->authorizeManage();

        abort_unless(in_array($placement, ['before', 'after', 'end'], true), 422);

        if ($anchorEntryId !== 0) {
            CongregationBookletEntry::query()
                ->where('congregation_booklet_id', $this->congregationBookletId)
                ->findOrFail($anchorEntryId);
        }

        $this->insertAnchorEntryId = $placement === 'end' ? 0 : $anchorEntryId;
        $this->insertPlacement = $this->insertAnchorEntryId === 0 ? 'end' : $placement;

        $this->resetValidation();
        Flux::modal('add-entry-'.$this->congregationBookletId)->show();
    }

    #[Computed]
    public function insertAnchorEntry(): ?CongregationBookletEntry
    {
        if ($this->insertAnchorEntryId === 0) {
            return null;
        }

        return CongregationBookletEntry::query()
            ->where('congregation_booklet_id', $this->congregationBookletId)
            ->find($this->insertAnchorEntryId);
    }

    public function addEntry(): void
    {
        $this->authorizeManage();

        $type = CongregationBookletEntryType::tryFrom($this->entryType);

        $rules = [
            'entryType' => ['required', Rule::enum(CongregationBookletEntryType::class)],
        ];

        if ($type !== null) {
            $rules += $this->entryRules($type, false);
        }

        $validated = $this->validate($rules);
        $type = CongregationBookletEntryType::from($validated['entryType']);

        DB::transaction(function () use ($type, $validated): void {
            $anchor = $this->insertAnchorEntry;

            if ($anchor !== null && $this->insertPlacement !== 'end') {
                $position = $this->insertPlacement === 'before' ? $anchor->position : $anchor->position + 1;

                CongregationBookletEntry::query()
                    ->where('congregation_booklet_id', $this->congregationBookletId)
                    ->where('position', '>=', $position)
                    ->increment('position');
            } else {
                $position = ((int) CongregationBookletEntry::query()
                    ->where('congregation_booklet_id', $this->congregationBookletId)
                    ->max('position')) + 1;
            }

            CongregationBookletEntry::create([
                'congregation_booklet_id' => $this->congregationBookletId,
                'position' => $position,
                'type' => $type,
                'data' => $this->entryData($type, $validated, false),
            ]);
        });

        unset($this->entries, $this->insertAnchorEntry);
        $this->reset(
            'entryType',
            'entryTitle',
            'entryText',
            'entrySpeaker',
            'entryResponseSpeaker',
            'entryResponseText',
            'showTitle',
            'selectedLibraryBookId',
            'selectedChapterId',
            'textLibraryEntryId',
            'insertAnchorEntryId',
            'insertPlacement',
        );

        Flux::modal('add-entry-'.$this->congregationBookletId)->close();
        Flux::toast(variant: 'success', text: __('Entry added.'));
    }

    public function editEntry(int $entryId): void
    {
        $this->authorizeManage();

        $entry = $this->entryForBooklet($entryId);

        $this->reset(
            'editEntryTitle',
            'editEntryText',
            'editEntrySpeaker',
            'editEntryResponseSpeaker',
            'editEntryResponseText',
            'editSelectedLibraryBookId',
            'editSelectedChapterId',
            'editTextLibraryEntryId',
            'editShowTitle',
        );

        $this->editEntryId = $entry->id;
        $this->editEntryTitle = (string) ($entry->data['title'] ?? '');
        $this->editEntryText = (string) ($entry->data['text'] ?? '');
        $this->editEntrySpeaker = (string) ($entry->data['speaker'] ?? '');
        $this->editEntryResponseSpeaker = (string) ($entry->data['response_speaker'] ?? '');
        $this->editEntryResponseText = (string) ($entry->data['response_text'] ?? '');
        $this->editShowTitle = (bool) ($entry->data['show_title'] ?? true);

        if ($entry->type === CongregationBookletEntryType::TextLibrary) {
            $this->preselectEditChapter($entry->textLibraryEntry?->chapter);
            $this->editTextLibraryEntryId = (string) ($entry->data['text_library_entry_id'] ?? '');
        }

        $this->resetValidation();
        Flux::modal('edit-entry-'.$entryId)->show();
    }

    public function updateEntry(int $entryId): void
    {
        $this->authorizeManage();

        abort_unless($entryId === $this->editEntryId, 422);

        $entry = $this->entryForBooklet($entryId);
        $validated = $this->validate($this->entryRules($entry->type, true));

        $entry->update([
            'data' => $this->entryData($entry->type, $validated, true),
        ]);

        unset($this->entries);
        Flux::modal('edit-entry-'.$entryId)->close();
        Flux::toast(variant: 'success', text: __('Entry updated.'));
    }

    public function deleteEntry(int $entryId): void
    {
        $this->authorizeManage();

        $this->entryForBooklet($entryId)->delete();

        Flux::modal('delete-entry-'.$entryId)->close();
        Flux::toast(variant: 'success', text: __('Entry deleted.'));

        $this->dispatch('entry-deleted');
    }

    public function moveEntryUp(int $entryId): void
    {
        $this->authorizeManage();

        $entry = $this->entryForBooklet($entryId);
        $previous = CongregationBookletEntry::query()
            ->where('congregation_booklet_id', $this->congregationBookletId)
            ->where('position', '<', $entry->position)
            ->orderBy('position', 'desc')
            ->first();

        if ($previous) {
            $tempPosition = $entry->position;
            $entry->update(['position' => $previous->position]);
            $previous->update(['position' => $tempPosition]);

            unset($this->entries);
        }
    }

    public function moveEntryDown(int $entryId): void
    {
        $this->authorizeManage();

        $entry = $this->entryForBooklet($entryId);
        $next = CongregationBookletEntry::query()
            ->where('congregation_booklet_id', $this->congregationBookletId)
            ->where('position', '>', $entry->position)
            ->orderBy('position')
            ->first();

        if ($next) {
            $tempPosition = $entry->position;
            $entry->update(['position' => $next->position]);
            $next->update(['position' => $tempPosition]);

            unset($this->entries);
        }
    }

    private function preselectEditChapter(?MusicLibraryChapter $chapter): void
    {
        $this->editSelectedChapterId = $chapter ? (string) $chapter->id : '';
        $this->editSelectedLibraryBookId = $chapter ? (string) $chapter->music_library_book_id : '';
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can(PermissionName::ManageCongregationBooklet->value), 403);
    }

    private function entryForBooklet(int $entryId): CongregationBookletEntry
    {
        return CongregationBookletEntry::query()
            ->where('congregation_booklet_id', $this->congregationBookletId)
            ->findOrFail($entryId);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function entryRules(CongregationBookletEntryType $type, bool $editing): array
    {
        $title = $editing ? 'editEntryTitle' : 'entryTitle';
        $text = $editing ? 'editEntryText' : 'entryText';
        $speaker = $editing ? 'editEntrySpeaker' : 'entrySpeaker';
        $responseSpeaker = $editing ? 'editEntryResponseSpeaker' : 'entryResponseSpeaker';
        $responseText = $editing ? 'editEntryResponseText' : 'entryResponseText';
        $library = $editing ? 'editTextLibraryEntryId' : 'textLibraryEntryId';
        $showTitle = $editing ? 'editShowTitle' : 'showTitle';

        return match ($type) {
            CongregationBookletEntryType::TextLibrary => [
                $library => ['required', 'integer', 'exists:text_library_entries,id'],
                $showTitle => ['boolean'],
            ],
            CongregationBookletEntryType::PlainText => [
                $title => ['nullable', 'string', 'max:255'],
                $text => ['required', 'string'],
            ],
            CongregationBookletEntryType::SpeakerText => [
                $title => ['nullable', 'string', 'max:255'],
                $speaker => ['required', Rule::enum(Speaker::class)],
                $text => ['required', 'string'],
            ],
            CongregationBookletEntryType::PrayerResponse => [
                $title => ['nullable', 'string', 'max:255'],
                $speaker => ['required', Rule::enum(Speaker::class)],
                $text => ['required', 'string'],
                $responseSpeaker => ['required', Rule::enum(Speaker::class)],
                $responseText => ['required', 'string'],
            ],
        };
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function entryData(CongregationBookletEntryType $type, array $validated, bool $editing): array
    {
        $title = $editing ? 'editEntryTitle' : 'entryTitle';
        $text = $editing ? 'editEntryText' : 'entryText';
        $speaker = $editing ? 'editEntrySpeaker' : 'entrySpeaker';
        $responseSpeaker = $editing ? 'editEntryResponseSpeaker' : 'entryResponseSpeaker';
        $responseText = $editing ? 'editEntryResponseText' : 'entryResponseText';
        $library = $editing ? 'editTextLibraryEntryId' : 'textLibraryEntryId';
        $showTitle = $editing ? 'editShowTitle' : 'showTitle';

        return match ($type) {
            CongregationBookletEntryType::TextLibrary => [
                'text_library_entry_id' => (int) $validated[$library],
                'show_title' => (bool) $validated[$showTitle],
            ],
            CongregationBookletEntryType::PlainText => [
                'title' => $this->filledString($validated[$title] ?? null),
                'text' => $validated[$text],
            ],
            CongregationBookletEntryType::SpeakerText => [
                'title' => $this->filledString($validated[$title] ?? null),
                'speaker' => $validated[$speaker],
                'text' => $validated[$text],
            ],
            CongregationBookletEntryType::PrayerResponse => [
                'title' => $this->filledString($validated[$title] ?? null),
                'speaker' => $validated[$speaker],
                'text' => $validated[$text],
                'response_speaker' => $validated[$responseSpeaker],
                'response_text' => $validated[$responseText],
            ],
        };
    }

    private function filledString(mixed $value): ?string
    {
        return filled($value) ? (string) $value : null;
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
        <flux:text size="sm" class="font-mono opacity-60">{{ $sortKey }}</flux:text>
        <flux:text size="sm" class="font-mono opacity-60">v{{ $semanticVersion }}</flux:text>
        <flux:text size="sm" class="opacity-60">{{ $date }}</flux:text>
        <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="edit" aria-label="Edit congregation booklet" />
        <flux:modal.trigger :name="'delete-congregation-booklet-'.$congregationBookletId">
            <flux:button size="xs" variant="ghost" icon="trash" aria-label="Delete congregation booklet" />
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

    <flux:modal :name="'edit-congregation-booklet-'.$congregationBookletId" class="md:w-lg">
        <form wire:submit="updateCongregationBooklet" class="space-y-6">
            <flux:heading size="lg">Edit {{ $name }}</flux:heading>
            <flux:input wire:model.live="editName" label="Name" required />
            <flux:input wire:model.live="editSubtitle" label="Subtitle" />
            <flux:input wire:model.live="editSortKey" label="Sort key" required />
            <flux:input wire:model.live="editSemanticVersion" label="Version" required />
            <flux:input wire:model.live="editDate" type="date" label="Revision date" required />
            <flux:textarea wire:model.live="editDescription" label="Description" rows="6" description="Printed on its own page after the inside front cover. Separate paragraphs with a blank line." />
            <div class="flex">
                <flux:spacer />
                <flux:button type="submit" variant="primary">Save</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal :name="'delete-congregation-booklet-'.$congregationBookletId" class="md:w-96">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Delete {{ $name }}?</flux:heading>
                <flux:text class="mt-2">This permanently deletes the congregation booklet and all of its entries. This cannot be undone.</flux:text>
            </div>
            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="deleteCongregationBooklet">Delete congregation booklet</flux:button>
            </div>
        </div>
    </flux:modal>

    @if ($open)
        <div class="mt-4 ml-7 space-y-1">
            @forelse ($this->entries as $entry)
                <div class="flex items-center gap-1 rounded border border-zinc-200 px-2 py-1 dark:border-zinc-700">
                    <flux:button size="xs" variant="ghost" icon="chevron-up" wire:click="moveEntryUp({{ $entry->id }})" aria-label="Move up" />
                    <flux:button size="xs" variant="ghost" icon="chevron-down" wire:click="moveEntryDown({{ $entry->id }})" aria-label="Move down" />
                    <flux:text size="sm" class="w-8 shrink-0 font-mono opacity-60">#{{ $entry->position }}</flux:text>
                    <div class="min-w-0 flex-1 truncate text-sm">
                        @if ($entry->type === \App\Enums\CongregationBookletEntryType::TextLibrary)
                            Text: {{ $entry->textLibraryEntry?->name ?? 'Unknown' }}
                            @if (($entry->data['show_title'] ?? true) === false)
                                <span class="opacity-70">(title hidden)</span>
                            @endif
                        @else
                            {{ $entry->type->label() }}:
                            @if (filled($entry->data['title'] ?? null))
                                <strong>{{ $entry->data['title'] }}</strong>
                            @endif
                            <span class="opacity-70">{{ Str::limit($entry->data['text'] ?? '', 80) }}</span>
                            @if ($entry->type === \App\Enums\CongregationBookletEntryType::SpeakerText || $entry->type === \App\Enums\CongregationBookletEntryType::PrayerResponse)
                                <span class="opacity-70">{{ \App\Enums\Speaker::tryFrom($entry->data['speaker'] ?? '')?->label() }}</span>
                            @endif
                        @endif
                    </div>
                    <flux:dropdown>
                        <flux:button size="xs" variant="ghost" icon="plus" aria-label="Add entry near this one" />
                        <flux:menu>
                            <flux:menu.item icon="arrow-up" wire:click="startAddEntry({{ $entry->id }}, 'before')">Add before</flux:menu.item>
                            <flux:menu.item icon="arrow-down" wire:click="startAddEntry({{ $entry->id }}, 'after')">Add after</flux:menu.item>
                        </flux:menu>
                    </flux:dropdown>
                    <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="editEntry({{ $entry->id }})" aria-label="Edit entry" />
                    <flux:modal.trigger :name="'delete-entry-'.$entry->id">
                        <flux:button size="xs" variant="ghost" icon="trash" aria-label="Delete entry" />
                    </flux:modal.trigger>
                </div>

                <flux:modal :name="'edit-entry-'.$entry->id" class="md:w-lg">
                    @if ($editEntryId === $entry->id)
                        <form wire:submit="updateEntry({{ $entry->id }})" class="space-y-6">
                            <flux:heading size="lg">Edit Entry</flux:heading>

                            @if ($entry->type === \App\Enums\CongregationBookletEntryType::TextLibrary)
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
                                <flux:select wire:model="editTextLibraryEntryId" label="Entry" :disabled="$editSelectedChapterId === ''" required>
                                    <option value="">Select entry...</option>
                                    @foreach ($this->textEntriesFor($editSelectedChapterId) as $libraryEntry)
                                        <option value="{{ $libraryEntry->id }}">{{ $libraryEntry->sort_key }} · {{ $libraryEntry->name }}</option>
                                    @endforeach
                                </flux:select>
                                <flux:checkbox wire:model="editShowTitle" label="Show title in PDF" />
                            @else
                                <flux:input wire:model="editEntryTitle" label="Title" description="Centered above the text. Leave blank to omit." />
                                @if ($entry->type === \App\Enums\CongregationBookletEntryType::SpeakerText || $entry->type === \App\Enums\CongregationBookletEntryType::PrayerResponse)
                                    <flux:select wire:model="editEntrySpeaker" label="Speaker" placeholder="Choose speaker…" required>
                                        @foreach (\App\Enums\Speaker::cases() as $speaker)
                                            <flux:select.option :value="$speaker->value">{{ $speaker->label() }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                @endif
                                <flux:textarea wire:model="editEntryText" :label="$entry->type === \App\Enums\CongregationBookletEntryType::PrayerResponse ? 'Prayer text' : 'Text'" rows="6" required />
                                @if ($entry->type === \App\Enums\CongregationBookletEntryType::PrayerResponse)
                                    <flux:select wire:model="editEntryResponseSpeaker" label="Response speaker" placeholder="Choose speaker…" required>
                                        @foreach (\App\Enums\Speaker::cases() as $speaker)
                                            <flux:select.option :value="$speaker->value">{{ $speaker->label() }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                    <flux:textarea wire:model="editEntryResponseText" label="Response text" rows="4" required />
                                @endif
                            @endif

                            <div class="flex">
                                <flux:spacer />
                                <flux:button type="submit" variant="primary">Save</flux:button>
                            </div>
                        </form>
                    @endif
                </flux:modal>

                <flux:modal :name="'delete-entry-'.$entry->id" class="md:w-96">
                    <div class="space-y-6">
                        <div>
                            <flux:heading size="lg">Delete entry?</flux:heading>
                            <flux:text class="mt-2">This permanently deletes the entry. This cannot be undone.</flux:text>
                        </div>
                        <div class="flex gap-2">
                            <flux:spacer />
                            <flux:modal.close>
                                <flux:button variant="ghost">Cancel</flux:button>
                            </flux:modal.close>
                            <flux:button variant="danger" wire:click="deleteEntry({{ $entry->id }})">Delete entry</flux:button>
                        </div>
                    </div>
                </flux:modal>
            @empty
                <flux:text>No entries yet.</flux:text>
            @endforelse

            <flux:button size="sm" icon="plus" class="mt-2" wire:click="startAddEntry">Add Entry</flux:button>

            <flux:modal :name="'add-entry-'.$congregationBookletId" class="md:w-lg">
                <form wire:submit="addEntry" class="space-y-6">
                    <flux:heading size="lg">Add Entry to {{ $name }}</flux:heading>

                    <flux:select wire:model.live="entryType" label="Type" required>
                        <option value="">Select type...</option>
                        @foreach (\App\Enums\CongregationBookletEntryType::cases() as $type)
                            <option value="{{ $type->value }}">{{ $type->label() }}</option>
                        @endforeach
                    </flux:select>

                    @if ($entryType === \App\Enums\CongregationBookletEntryType::TextLibrary->value)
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
                        <flux:select wire:model="textLibraryEntryId" label="Entry" :disabled="$selectedChapterId === ''" required>
                            <option value="">Select entry...</option>
                            @foreach ($this->textEntriesFor($selectedChapterId) as $libraryEntry)
                                <option value="{{ $libraryEntry->id }}">{{ $libraryEntry->sort_key }} · {{ $libraryEntry->name }}</option>
                            @endforeach
                        </flux:select>
                        <flux:checkbox wire:model="showTitle" label="Show title in PDF" />
                    @elseif ($entryType === \App\Enums\CongregationBookletEntryType::PlainText->value)
                        <flux:input wire:model="entryTitle" label="Title" description="Centered above the text. Leave blank to omit." />
                        <flux:textarea wire:model="entryText" label="Text" rows="6" required />
                    @elseif ($entryType === \App\Enums\CongregationBookletEntryType::SpeakerText->value || $entryType === \App\Enums\CongregationBookletEntryType::PrayerResponse->value)
                        <flux:input wire:model="entryTitle" label="Title" description="Centered above the text. Leave blank to omit." />
                        <flux:select wire:model="entrySpeaker" label="Speaker" placeholder="Choose speaker…" required>
                            @foreach (\App\Enums\Speaker::cases() as $speaker)
                                <flux:select.option :value="$speaker->value">{{ $speaker->label() }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:textarea wire:model="entryText" :label="$entryType === \App\Enums\CongregationBookletEntryType::PrayerResponse->value ? 'Prayer text' : 'Text'" rows="6" required />
                        @if ($entryType === \App\Enums\CongregationBookletEntryType::PrayerResponse->value)
                            <flux:select wire:model="entryResponseSpeaker" label="Response speaker" placeholder="Choose speaker…" required>
                                @foreach (\App\Enums\Speaker::cases() as $speaker)
                                    <flux:select.option :value="$speaker->value">{{ $speaker->label() }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:textarea wire:model="entryResponseText" label="Response text" rows="4" required />
                        @endif
                    @endif

                    <flux:text size="sm" class="opacity-80">
                        @if ($this->insertAnchorEntry && $insertPlacement !== 'end')
                            Entry will be added {{ $insertPlacement }} #{{ $this->insertAnchorEntry->position }}. Use arrows to reorder.
                        @else
                            Entry will be added to the end. Use arrows to reorder.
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
