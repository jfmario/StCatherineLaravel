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
 * Component list editing for text library entries.
 *
 * Expects the using Livewire component to declare `public array $components`, where each row has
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
     * Append a blank component of the given type.
     */
    public function addComponent(string $type): void
    {
        $this->authorizeManageTextLibrary();

        $this->components[] = $this->blankComponent(TextComponentType::from($type));
    }

    /**
     * Remove a component from the unsaved list.
     */
    public function removeComponent(string $key): void
    {
        $this->authorizeManageTextLibrary();

        $this->components = array_values(array_filter(
            $this->components,
            fn (array $component): bool => $component['key'] !== $key,
        ));
    }

    /**
     * Move a component to a new index in the unsaved list (drag and drop).
     */
    public function sortComponent(string $key, int $position): void
    {
        $this->authorizeManageTextLibrary();

        $from = array_search($key, array_column($this->components, 'key'), true);

        if ($from === false) {
            return;
        }

        $moved = array_splice($this->components, $from, 1);
        array_splice($this->components, max(0, min($position, count($this->components))), 0, $moved);
    }

    /**
     * Move a component one step up or down (keyboard friendly alternative to dragging).
     */
    public function moveComponent(string $key, int $direction): void
    {
        $from = array_search($key, array_column($this->components, 'key'), true);

        if ($from !== false) {
            $this->sortComponent($key, $from + ($direction < 0 ? -1 : 1));
        }
    }

    /**
     * Load the entry's saved components into the editable list.
     */
    protected function loadComponents(TextLibraryEntry $entry): void
    {
        $this->components = $entry->components->map(fn (TextComponent $component): array => [
            'key' => (string) Str::uuid(),
            'id' => $component->id,
            'type' => $component->type->value,
            'text' => $component->text,
            'speaker' => $component->speaker?->value ?? '',
            'response_speaker' => $component->response_speaker?->value ?? '',
            'response_text' => $component->response_text ?? '',
        ])->all();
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
     * Validation rules for the entry fields and every component row, depending on its type.
     *
     * @return array<string, mixed>
     */
    protected function entryRules(): array
    {
        $rules = [
            'editName' => ['required', 'string', 'max:255'],
            'editSortKey' => ['required', 'string', 'max:255'],
            'components' => ['array', 'max:200'],
            'components.*.type' => ['required', Rule::enum(TextComponentType::class)],
        ];

        foreach ($this->components as $index => $component) {
            $type = TextComponentType::tryFrom((string) ($component['type'] ?? ''));

            $rules["components.$index.text"] = ['required', 'string', 'max:20000'];

            if ($type?->usesSpeaker()) {
                $rules["components.$index.speaker"] = ['required', Rule::enum(Speaker::class)];
            }

            if ($type?->hasResponse()) {
                $rules["components.$index.response_speaker"] = ['required', Rule::enum(Speaker::class)];
                $rules["components.$index.response_text"] = ['required', 'string', 'max:20000'];
            }
        }

        return $rules;
    }

    /**
     * Persist the component list: update kept rows, create new ones, delete removed ones.
     * Position follows list order; columns a type does not use are stored as null.
     */
    protected function saveComponents(TextLibraryEntry $entry): void
    {
        DB::transaction(function () use ($entry): void {
            $existing = $entry->components()->get()->keyBy('id');

            $keptIds = [];

            foreach (array_values($this->components) as $position => $row) {
                $type = TextComponentType::from($row['type']);

                $attributes = [
                    'position' => $position,
                    'type' => $type,
                    'text' => $row['text'],
                    'speaker' => $type->usesSpeaker() ? $row['speaker'] : null,
                    'response_speaker' => $type->hasResponse() ? $row['response_speaker'] : null,
                    'response_text' => $type->hasResponse() ? $row['response_text'] : null,
                ];

                $component = $row['id'] !== null ? $existing->get($row['id']) : null;

                if ($component) {
                    $component->update($attributes);
                    $keptIds[] = $component->id;
                } else {
                    $keptIds[] = $entry->components()->create($attributes)->id;
                }
            }

            $entry->components()->whereNotIn('id', $keptIds)->delete();
        });
    }
}
