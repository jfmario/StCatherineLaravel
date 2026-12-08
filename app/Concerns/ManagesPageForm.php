<?php

namespace App\Concerns;

use App\Models\File;
use App\Models\Page;
use Closure;

trait ManagesPageForm
{
    /** @var array<string, mixed> */
    public array $form = [];

    public ?int $editingPageId = null;

    public function resetForm(): void
    {
        $this->form = [
            'name' => '',
            'content' => '',
            'published' => false,
        ];

        $this->editingPageId = null;
    }

    public function loadPage(Page $page): void
    {
        $this->editingPageId = $page->id;

        $this->form = [
            'name' => $page->name,
            'content' => $page->content,
            'published' => $page->isPublished(),
        ];
    }

    public function savePage(): Page
    {
        $this->form['name'] = trim((string) ($this->form['name'] ?? ''));

        $validated = $this->validate([
            'form.name' => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value)) {
                        return;
                    }

                    $taken = Page::query()
                        ->when(
                            $this->editingPageId,
                            fn ($query) => $query->whereKeyNot($this->editingPageId),
                        )
                        ->whereRaw('lower(name) = ?', [mb_strtolower($value)])
                        ->exists();

                    if ($taken) {
                        $fail(__('validation.unique', ['attribute' => 'name']));
                    }
                },
            ],
            'form.content' => ['required', 'string'],
            'form.published' => ['boolean'],
        ]);

        $data = [
            'name' => $validated['form']['name'],
            'content' => $validated['form']['content'],
            'published_at' => $validated['form']['published'] ? now() : null,
        ];

        if ($this->editingPageId) {
            $page = Page::findOrFail($this->editingPageId);
            $page->update($data);
        } else {
            $data['user_id'] = auth()->id();
            $page = Page::create($data);
        }

        return $page;
    }

    public function attachFile(int $fileId): void
    {
        if (! $this->editingPageId) {
            return;
        }

        $page = Page::findOrFail($this->editingPageId);
        $file = File::findOrFail($fileId);

        $file->update([
            'attachable_type' => Page::class,
            'attachable_id' => $page->id,
        ]);
    }

    public function detachFile(int $fileId): void
    {
        $file = File::findOrFail($fileId);

        $file->update([
            'attachable_type' => null,
            'attachable_id' => null,
        ]);
    }
}
