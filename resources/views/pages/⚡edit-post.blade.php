<?php

use App\Concerns\ManagesFileUploads;
use App\Concerns\ManagesPostForm;
use App\Enums\PermissionName;
use App\Models\File;
use App\Models\Post;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts.app')] #[Title('Edit Post')] class extends Component {
    use ManagesFileUploads, ManagesPostForm, WithFileUploads;

    public $featuredImageUpload = null;
    public $attachmentUploads = [];
    public bool $showFileLibrary = false;

    public function mount(?Post $post = null): void
    {
        $this->authorizeManage();

        if ($post && $post->exists) {
            $this->loadPost($post);
        } else {
            $this->resetForm();
        }
    }

    #[Computed]
    public function attachments(): Collection
    {
        if (! $this->editingPostId) {
            return collect();
        }

        return File::query()
            ->where('attachable_type', Post::class)
            ->where('attachable_id', $this->editingPostId)
            ->latest()
            ->get();
    }

    public function updatedFormTitle(): void
    {
        if (! $this->editingPostId && blank($this->form['slug'])) {
            $this->generateSlug();
        }
    }

    public function updatedFeaturedImageUpload(): void
    {
        $this->validate([
            'featuredImageUpload' => $this->getFileValidationRules('image'),
        ]);

        try {
            $file = $this->uploadFile($this->featuredImageUpload);
            $this->form['featured_image_path'] = $file->path;
            $this->featuredImageUpload = null;
            Flux::toast('Featured image uploaded');
        } catch (\Exception $e) {
            Flux::toast('Failed to upload image: '.$e->getMessage(), variant: 'danger');
        }
    }

    public function updatedAttachmentUploads(): void
    {
        if (! $this->editingPostId) {
            Flux::toast('Please save the post before uploading attachments', variant: 'warning');
            $this->attachmentUploads = [];

            return;
        }

        foreach ($this->attachmentUploads as $upload) {
            try {
                $file = $this->uploadFile($upload);
                $this->attachFile($file->id);
            } catch (\Exception $e) {
                Flux::toast('Failed to upload file: '.$e->getMessage(), variant: 'danger');
            }
        }

        $this->attachmentUploads = [];
        Flux::toast('Files uploaded successfully');
    }

    public function save(): void
    {
        $this->authorizeManage();

        try {
            $post = $this->savePost();
            $this->loadPost($post);
            Flux::toast('Post saved successfully');
            $this->redirect(route('posts.edit', $post), navigate: true);
        } catch (\Exception $e) {
            Flux::toast('Failed to save post: '.$e->getMessage(), variant: 'danger');
        }
    }

    public function removeAttachment(int $fileId): void
    {
        $this->detachFile($fileId);
        Flux::toast('Attachment removed');
    }

    #[On('file-selected')]
    public function handleFileSelected(int $fileId): void
    {
        $this->attachFile($fileId);
        $this->showFileLibrary = false;
        Flux::toast('File attached successfully');
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can(PermissionName::ManagePosts->value), 403);
    }
}; ?>

<div>
    <flux:container class="space-y-8 py-10">
        <div class="flex items-center justify-between">
            <flux:heading size="xl" level="1">
                {{ $editingPostId ? 'Edit Post' : 'Create Post' }}
            </flux:heading>
            <flux:button href="{{ route('posts.index') }}" variant="ghost">
                Back to Posts
            </flux:button>
        </div>

        <form wire:submit="save" class="space-y-6">
            <flux:card>
                <div class="space-y-6">
                    <flux:input 
                        wire:model.blur="form.title" 
                        label="Title" 
                        required 
                    />

                    <flux:input 
                        wire:model="form.slug" 
                        label="Slug" 
                        hint="URL-friendly version of the title"
                        required 
                    />

                    <flux:textarea 
                        wire:model="form.excerpt" 
                        label="Excerpt" 
                        rows="2"
                        hint="Short summary (optional)"
                    />

                    <div>
                        <flux:label>Content</flux:label>
                        <flux:text size="sm" class="text-zinc-500 mb-2">
                            Note: Rich text editor (Flux Pro) will be available once credentials are configured.
                        </flux:text>
                        <flux:textarea 
                            wire:model="form.content" 
                            rows="12"
                            required 
                        />
                    </div>

                    <div>
                        <flux:checkbox wire:model="form.published" label="Published" />
                        <flux:text size="sm" class="text-zinc-500 mt-1">
                            When checked, this post will be visible to the public
                        </flux:text>
                    </div>
                </div>
            </flux:card>

            <flux:card>
                <flux:heading size="lg" class="mb-4">Featured Image</flux:heading>

                @if ($form['featured_image_path'])
                    <div class="mb-4">
                        <img 
                            src="{{ Storage::disk('public_s3')->url($form['featured_image_path']) }}" 
                            alt="Featured image"
                            class="max-w-md rounded-lg"
                        />
                        <flux:button 
                            wire:click="$set('form.featured_image_path', null)"
                            variant="ghost"
                            size="sm"
                            icon="trash"
                            class="mt-2"
                        >
                            Remove
                        </flux:button>
                    </div>
                @endif

                <flux:input 
                    type="file" 
                    wire:model="featuredImageUpload" 
                    accept="image/*"
                    hint="Upload a featured image (10MB max)"
                />
            </flux:card>

            @if ($editingPostId)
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
                    Save Post
                </flux:button>
                <flux:button href="{{ route('posts.index') }}" variant="ghost">
                    Cancel
                </flux:button>
            </div>
        </form>
    </flux:container>

    @if ($showFileLibrary)
        <flux:modal name="file-library" class="md:w-5/6">
            <flux:heading size="lg" class="mb-4">Select from File Library</flux:heading>
            <livewire:components.file-library.index :selectionMode="true" />
            <flux:button wire:click="$toggle('showFileLibrary')" variant="ghost" class="mt-4">
                Close
            </flux:button>
        </flux:modal>
    @endif
</div>
