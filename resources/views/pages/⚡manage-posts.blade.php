<?php

use App\Enums\PermissionName;
use App\Models\Post;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Manage Posts')] class extends Component {
    public function mount(): void
    {
        $this->authorizeManage();
    }

    #[Computed]
    public function posts(): Collection
    {
        return Post::query()
            ->with('author')
            ->latest()
            ->get();
    }

    public function deletePost(int $postId): void
    {
        $this->authorizeManage();

        $post = Post::findOrFail($postId);
        $post->delete();

        Flux::toast('Post deleted successfully');
    }

    public function togglePublish(int $postId): void
    {
        $this->authorizeManage();

        $post = Post::findOrFail($postId);

        if ($post->isPublished()) {
            $post->unpublish();
            Flux::toast('Post unpublished');
        } else {
            $post->publish();
            Flux::toast('Post published');
        }
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can(PermissionName::ManagePosts->value), 403);
    }
}; ?>

<div>
    <flux:container class="space-y-8 py-10">
        <div class="flex items-center justify-between">
            <flux:heading size="xl" level="1">Manage Posts</flux:heading>
            <flux:button href="{{ route('posts.create') }}" icon="plus">
                Create Post
            </flux:button>
        </div>

        @if ($this->posts->isNotEmpty())
            <div class="space-y-4">
                @foreach ($this->posts as $post)
                    <flux:card>
                        <div class="flex items-start justify-between gap-4">
                            <div class="flex-1 space-y-2">
                                <div class="flex items-center gap-2">
                                    <flux:heading size="lg" level="3">
                                        {{ $post->title }}
                                    </flux:heading>
                                    @if ($post->isPublished())
                                        <flux:badge color="green">Published</flux:badge>
                                    @else
                                        <flux:badge color="zinc">Draft</flux:badge>
                                    @endif
                                </div>

                                <flux:text size="sm" class="text-zinc-600">
                                    By {{ $post->author->name }} • {{ $post->created_at->diffForHumans() }}
                                </flux:text>

                                @if ($post->summary)
                                    <flux:text>{{ Str::limit($post->summary, 150) }}</flux:text>
                                @endif
                            </div>

                            <div class="flex items-center gap-2">
                                <flux:button 
                                    href="{{ route('posts.edit', $post) }}" 
                                    variant="ghost"
                                    size="sm"
                                    icon="pencil"
                                >
                                    Edit
                                </flux:button>

                                <flux:button 
                                    wire:click="togglePublish({{ $post->id }})"
                                    variant="ghost"
                                    size="sm"
                                    :icon="$post->isPublished() ? 'eye-slash' : 'eye'"
                                >
                                    {{ $post->isPublished() ? 'Unpublish' : 'Publish' }}
                                </flux:button>

                                <flux:button 
                                    wire:click="deletePost({{ $post->id }})"
                                    wire:confirm="Are you sure you want to delete this post?"
                                    variant="ghost"
                                    size="sm"
                                    icon="trash"
                                    class="text-red-600"
                                >
                                    Delete
                                </flux:button>
                            </div>
                        </div>
                    </flux:card>
                @endforeach
            </div>
        @else
            <flux:card>
                <div class="text-center py-12">
                    <flux:icon.document-text class="mx-auto size-12 text-zinc-400" />
                    <flux:heading size="lg" class="mt-4">No posts yet</flux:heading>
                    <flux:text class="mt-2">Get started by creating your first post</flux:text>
                    <flux:button href="{{ route('posts.create') }}" class="mt-4" icon="plus">
                        Create Post
                    </flux:button>
                </div>
            </flux:card>
        @endif
    </flux:container>
</div>
