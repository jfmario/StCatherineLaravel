<?php

use App\Concerns\ManagesFileUploads;
use App\Concerns\ManagesPageForm;
use App\Enums\PermissionName;
use App\Models\File;
use App\Models\Page;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts.app')] #[Title('Edit Page')] class extends Component {
    use ManagesFileUploads, ManagesPageForm, WithFileUploads;

    public $attachmentUploads = [];

    public bool $showFileLibrary = false;

    public function mount(?Page $page = null): void
    {
        $this->authorizeManage();

        if ($page && $page->exists) {
            $this->loadPage($page);
        } else {
            $this->resetForm();
        }
    }

    #[Computed]
    public function attachments(): Collection
    {
        if (! $this->editingPageId) {
            return collect();
        }

        return File::query()
            ->where('attachable_type', Page::class)
            ->where('attachable_id', $this->editingPageId)
            ->latest()
            ->get();
    }

    public function updatedAttachmentUploads(): void
    {
        if (! $this->editingPageId) {
            Flux::toast('Please save the page before uploading attachments', variant: 'warning');
            $this->attachmentUploads = [];

            return;
        }

        foreach ($this->attachmentUploads as $upload) {
            try {
                $file = $this->uploadFile($upload);
                $this->attachFile($file->id);
            } catch (\Exception $exception) {
                Flux::toast('Failed to upload file: '.$exception->getMessage(), variant: 'danger');
            }
        }

        $this->attachmentUploads = [];
        Flux::toast('Files uploaded successfully');
    }

    public function save(): void
    {
        $this->authorizeManage();

        try {
            $page = $this->savePage();
            $this->loadPage($page);
            Flux::toast('Page saved successfully');
            $this->redirect(route('admin.pages.edit', $page), navigate: true);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Exception $exception) {
            Flux::toast('Failed to save page: '.$exception->getMessage(), variant: 'danger');
        }
    }

    public function removeAttachment(int $fileId): void
    {
        $this->authorizeManage();

        $this->detachFile($fileId);
        Flux::toast('Attachment removed');
    }

    #[On('file-selected')]
    public function handleFileSelected(int $fileId): void
    {
        $this->authorizeManage();

        $this->attachFile($fileId);
        $this->showFileLibrary = false;
        Flux::toast('File attached successfully');
    }

    #[On('file-selected-for-editor')]
    public function handleFileSelectedForEditor(int $fileId): void
    {
        $this->authorizeManage();

        $file = File::findOrFail($fileId);

        $this->dispatch('insert-file-into-editor', [
            'url' => $file->url,
            'name' => $file->name,
            'isImage' => $file->isImage(),
        ]);
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can(PermissionName::ManagePages->value), 403);
    }
}; ?>

<div>
    <flux:container class="space-y-8 py-10">
        <div class="flex items-center justify-between">
            <flux:heading size="xl" level="1">
                {{ $editingPageId ? 'Edit Page' : 'Create Page' }}
            </flux:heading>
            <flux:button href="{{ route('admin.pages') }}" variant="ghost">
                Back to Pages
            </flux:button>
        </div>

        <form wire:submit="save" class="space-y-6">
            <flux:card>
                <div class="space-y-6">
                    <flux:input
                        wire:model.blur="form.name"
                        label="Name"
                        required
                        hint="Must be unique. The site looks up a page by this exact name."
                    />

                    <flux:editor
                        wire:model="form.content"
                        label="Content"
                        required
                    >
                        <flux:editor.toolbar>
                            <flux:editor.heading />
                            <flux:editor.separator />
                            <flux:editor.bold />
                            <flux:editor.italic />
                            <flux:editor.underline />
                            <flux:editor.strike />
                            <flux:editor.separator />
                            <flux:editor.bullet />
                            <flux:editor.ordered />
                            <flux:editor.separator />
                            <flux:editor.blockquote />
                            <flux:editor.code />
                            <flux:editor.link />
                            <flux:editor.separator />
                            <flux:editor.align />
                            <flux:editor.separator />
                            <flux:editor.button x-on:click="$dispatch('insert-file-modal')" icon="photo">
                                Insert File
                            </flux:editor.button>
                            <flux:editor.spacer />
                            <flux:editor.undo />
                            <flux:editor.redo />
                        </flux:editor.toolbar>
                        <flux:editor.content />
                    </flux:editor>

                    <div>
                        <flux:checkbox wire:model="form.published" label="Published" />
                        <flux:text size="sm" class="text-zinc-500 mt-1">
                            When checked, this page can be shown wherever the site asks for its name
                        </flux:text>
                    </div>
                </div>
            </flux:card>

            @if ($editingPageId)
                <flux:card>
                    <div class="space-y-4">
                        <div class="flex items-center justify-between">
                            <flux:heading size="lg">Attachments</flux:heading>
                            <flux:button
                                type="button"
                                wire:click="$toggle('showFileLibrary')"
                                variant="ghost"
                                size="sm"
                                icon="folder-open"
                            >
                                Browse Library
                            </flux:button>
                        </div>

                        <flux:input
                            type="file"
                            wire:model="attachmentUploads"
                            multiple
                            hint="Upload files (Images: 10MB, PDFs: 50MB)"
                        />

                        @if ($this->attachments->isNotEmpty())
                            <div class="mt-4 space-y-2">
                                @foreach ($this->attachments as $file)
                                    <div class="flex items-center justify-between p-3 bg-zinc-50 dark:bg-zinc-800 rounded-lg">
                                        <div class="flex items-center gap-3">
                                            @if ($file->isImage())
                                                <img src="{{ $file->url }}" alt="{{ $file->name }}" class="w-12 h-12 object-cover rounded" />
                                            @else
                                                <flux:icon.document-text class="size-12 text-zinc-400" />
                                            @endif
                                            <div>
                                                <flux:text size="sm" class="font-medium">{{ $file->name }}</flux:text>
                                                <flux:text size="xs" class="text-zinc-500">{{ $file->getHumanReadableSize() }}</flux:text>
                                            </div>
                                        </div>
                                        <flux:button
                                            type="button"
                                            wire:click="removeAttachment({{ $file->id }})"
                                            variant="ghost"
                                            size="sm"
                                            icon="trash"
                                        >
                                            Remove
                                        </flux:button>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </flux:card>
            @endif

            <div class="flex items-center gap-4">
                <flux:button type="submit">
                    Save Page
                </flux:button>
                <flux:button href="{{ route('admin.pages') }}" variant="ghost">
                    Cancel
                </flux:button>
            </div>
        </form>
    </flux:container>

    @if ($showFileLibrary)
        <flux:modal name="file-library" class="md:w-5/6">
            <flux:heading size="lg" class="mb-4">Select from File Library</flux:heading>
            <livewire:file-library.index :selectionMode="true" />
            <flux:button wire:click="$toggle('showFileLibrary')" variant="ghost" class="mt-4">
                Close
            </flux:button>
        </flux:modal>
    @endif

    <flux:modal name="insert-file-library" class="md:w-5/6" x-on:close="insertFileMode = false">
        <flux:heading size="lg" class="mb-4">Insert File into Content</flux:heading>
        <div x-data="{ mode: 'insert' }">
            <livewire:file-library.index :selectionMode="true" key="insert-file-library" />
        </div>
        <flux:button x-on:click="$flux.modal('insert-file-library').close()" variant="ghost" class="mt-4">
            Close
        </flux:button>
    </flux:modal>
</div>

@script
<script>
    document.addEventListener('insert-file-modal', () => {
        $flux.modal('insert-file-library').show();
    });

    Livewire.on('file-selected', (event) => {
        const fileId = event.fileId || event[0]?.fileId;
        if (!fileId) return;

        const modal = document.querySelector('[x-flux-modal="insert-file-library"]');
        if (modal && modal.style.display !== 'none') {
            $wire.call('handleFileSelectedForEditor', fileId);
            $flux.modal('insert-file-library').close();
        }
    });

    Livewire.on('insert-file-into-editor', (event) => {
        const data = event[0] || event;

        document.addEventListener('flux:editor', (e) => {
            const editor = e.detail;

            if (data.isImage) {
                editor.chain().focus().setImage({ src: data.url, alt: data.name }).run();
            } else {
                editor.chain().focus().insertContent(`<a href="${data.url}" target="_blank" download>${data.name}</a>`).run();
            }
        });

        setTimeout(() => {
            const editorElement = document.querySelector('[data-flux-editor]');
            if (editorElement && editorElement.__editor) {
                const editor = editorElement.__editor;

                if (data.isImage) {
                    editor.chain().focus().setImage({ src: data.url, alt: data.name }).run();
                } else {
                    editor.chain().focus().insertContent(`<a href="${data.url}" target="_blank" download>${data.name}</a>`).run();
                }
            }
        }, 100);
    });
</script>
@endscript
