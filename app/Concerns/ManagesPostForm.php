<?php

namespace App\Concerns;

use App\Models\File;
use App\Models\Post;

trait ManagesPostForm
{
    /** @var array<string, mixed> */
    public array $form = [];

    public ?int $editingPostId = null;

    public function resetForm(): void
    {
        $this->form = [
            'title' => '',
            'content' => '',
            'excerpt' => '',
            'featured_image_path' => null,
            'published' => false,
        ];

        $this->editingPostId = null;
    }

    public function loadPost(Post $post): void
    {
        $this->editingPostId = $post->id;

        $this->form = [
            'title' => $post->title,
            'content' => $post->content,
            'excerpt' => $post->excerpt ?? '',
            'featured_image_path' => $post->featured_image_path,
            'published' => $post->isPublished(),
        ];
    }

    public function savePost(): Post
    {
        $validated = $this->validate([
            'form.title' => ['required', 'string', 'max:255'],
            'form.content' => ['required', 'string'],
            'form.excerpt' => ['nullable', 'string'],
            'form.featured_image_path' => ['nullable', 'string'],
            'form.published' => ['boolean'],
        ]);

        $data = [
            'title' => $validated['form']['title'],
            'content' => $validated['form']['content'],
            'excerpt' => filled($validated['form']['excerpt']) ? $validated['form']['excerpt'] : null,
            'featured_image_path' => $validated['form']['featured_image_path'],
            'published_at' => $validated['form']['published'] ? now() : null,
        ];

        if ($this->editingPostId) {
            $post = Post::findOrFail($this->editingPostId);
            $post->update($data);
        } else {
            $data['user_id'] = auth()->id();
            $data['slug'] = Post::generateUniqueSlug($validated['form']['title']);
            $post = Post::create($data);
        }

        return $post;
    }

    public function attachFile(int $fileId): void
    {
        if (! $this->editingPostId) {
            return;
        }

        $post = Post::findOrFail($this->editingPostId);
        $file = File::findOrFail($fileId);

        $file->update([
            'attachable_type' => Post::class,
            'attachable_id' => $post->id,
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
