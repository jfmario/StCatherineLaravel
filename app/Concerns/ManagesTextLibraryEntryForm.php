<?php

namespace App\Concerns;

use App\Enums\PermissionName;
use App\Enums\Speaker;
use App\Enums\TextComponentType;
use App\Models\TextComponent;
use App\Models\TextLibraryEntry;
use App\Support\TextLibraryMarkdown;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Inline component editing for text library entries.
 *
 * Expects the using Livewire component to declare `int $entryId`, `?array $draft`, `int $draftPosition` and `?int $editingComponentId`. A draft row has
 * the keys key, id, type, text, speaker, response_speaker and response_text.
 */
trait ManagesTextLibraryEntryForm
{
    /**
     * Abort unless the current user can manage the text library.
     */
    protected function authorizeManageTextLibrary(): void
    {
        abort_unless(auth()->user()?->can(PermissionName::ManageTextLibrary->value), 403);
    }

    /**
     * Render Markdown for the editor's preview tab.
     */
    public function previewMarkdown(string $text): string
    {
        $this->authorizeManageTextLibrary();

        return TextLibraryMarkdown::toHtml($text);
    }

    /**
     * @return array<string, mixed>
     */
    protected function blankComponent(TextComponentType $type): array
    {
        return [
            'key' => (string) Str::uuid(),
            'id' => null,
            'type' => $type->value,
            'text' => '',
            'speaker' => '',
            'response_speaker' => '',
            'response_text' => '',
        ];
    }

    /**
     * Validation rules for a single component row, depending on its type.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function componentRules(string $path, array $row): array
    {
        $type = TextComponentType::tryFrom((string) ($row['type'] ?? ''));

        $rules = ["$path.type" => ['required', Rule::enum(TextComponentType::class)], "$path.text" => ['required', 'string', 'max:20000']];

        if ($type?->usesSpeaker()) {
            $rules["$path.speaker"] = ['required', Rule::enum(Speaker::class)];
        }

        if ($type?->hasResponse()) {
            $rules["$path.response_speaker"] = ['required', Rule::enum(Speaker::class)];
            $rules["$path.response_text"] = ['required', 'string', 'max:20000'];
        }

        return $rules;
    }

    /**
     * Column values for a component row; columns the type does not use are null.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function componentAttributes(array $row, int $position): array
    {
        $type = TextComponentType::from($row['type']);

        return [
            'position' => $position,
            'type' => $type,
            'text' => $row['text'],
            'speaker' => $type->usesSpeaker() ? $row['speaker'] : null,
            'response_speaker' => $type->hasResponse() ? $row['response_speaker'] : null,
            'response_text' => $type->hasResponse() ? $row['response_text'] : null,
        ];
    }

    /**
     * Start an inline draft of a new component to be inserted at a position in the saved list.
     */
    public function startInlineAdd(string $type, int $position): void
    {
        $this->authorizeManageTextLibrary();

        $this->resetValidation();
        $this->editingComponentId = null;
        $this->draft = $this->blankComponent(TextComponentType::from($type));
        $this->draftPosition = $position;
    }

    /**
     * Start editing a saved component in place.
     */
    public function startInlineEdit(int $componentId): void
    {
        $this->authorizeManageTextLibrary();

        $component = TextComponent::query()
            ->where('text_library_entry_id', $this->entryId)
            ->findOrFail($componentId);

        $this->resetValidation();
        $this->editingComponentId = $component->id;
        $this->draftPosition = $component->position;
        $this->draft = [
            'key' => (string) Str::uuid(),
            'id' => $component->id,
            'type' => $component->type->value,
            'text' => $component->text,
            'speaker' => $component->speaker?->value ?? '',
            'response_speaker' => $component->response_speaker?->value ?? '',
            'response_text' => $component->response_text ?? '',
        ];
    }

    /**
     * Discard the inline draft, whether it is a new component or an edit.
     */
    public function cancelInlineDraft(): void
    {
        $this->draft = null;
        $this->editingComponentId = null;
        $this->resetValidation();
    }

    /**
     * Insert the inline draft into the saved list at its position, shifting later components down.
     */
    public function saveInlineAdd(): void
    {
        $this->authorizeManageTextLibrary();

        if ($this->draft === null || $this->editingComponentId !== null) {
            return;
        }

        $this->validate($this->componentRules('draft', $this->draft));

        DB::transaction(function (): void {
            $entry = TextLibraryEntry::findOrFail($this->entryId);
            $position = max(0, min($this->draftPosition, $entry->components()->count()));

            $entry->components()->where('position', '>=', $position)->increment('position');
            $entry->components()->create($this->componentAttributes($this->draft, $position));
        });

        $this->draft = null;
        unset($this->entry);
    }

    /**
     * Save the inline edit to the component being edited.
     */
    public function saveInlineEdit(): void
    {
        $this->authorizeManageTextLibrary();

        if ($this->draft === null || $this->editingComponentId === null) {
            return;
        }

        $this->validate($this->componentRules('draft', $this->draft));

        $component = TextComponent::query()
            ->where('text_library_entry_id', $this->entryId)
            ->findOrFail($this->editingComponentId);

        $component->update($this->componentAttributes($this->draft, $component->position));

        $this->cancelInlineDraft();
        unset($this->entry);
    }

    /**
     * Delete a saved component and close the gap in positions.
     */
    public function deleteComponent(int $componentId): void
    {
        $this->authorizeManageTextLibrary();

        DB::transaction(function () use ($componentId): void {
            $entry = TextLibraryEntry::findOrFail($this->entryId);

            $entry->components()->findOrFail($componentId)->delete();

            $this->renumberComponents($entry);
        });

        $this->cancelInlineDraft();
        unset($this->entry);
    }

    /**
     * Move a saved component one step up or down by swapping with its neighbour.
     */
    public function moveSavedComponent(int $componentId, int $direction): void
    {
        $this->authorizeManageTextLibrary();

        DB::transaction(function () use ($componentId, $direction): void {
            $entry = TextLibraryEntry::findOrFail($this->entryId);
            $ids = $entry->components()->orderBy('position')->orderBy('id')->pluck('id')->all();

            $from = array_search($componentId, $ids, true);
            $to = $from === false ? false : $from + ($direction < 0 ? -1 : 1);

            if ($from === false || $to < 0 || $to >= count($ids)) {
                return;
            }

            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];

            foreach ($ids as $position => $id) {
                $entry->components()->whereKey($id)->update(['position' => $position]);
            }
        });

        $this->cancelInlineDraft();
        unset($this->entry);
    }

    /**
     * Make positions contiguous, preserving the current order.
     */
    protected function renumberComponents(TextLibraryEntry $entry): void
    {
        $entry->components()->orderBy('position')->orderBy('id')->pluck('id')
            ->each(fn (int $id, int $position) => $entry->components()->whereKey($id)->update(['position' => $position]));
    }
}
