<?php

use App\Models\Post;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts.site')] class extends Component {
    public Post $post;

    public function mount(string $year, string $month, string $day, Post $post): void
    {
        abort_unless($post->isPublished(), 404);
        abort_unless($post->published_at?->format('Y/m/d') === "{$year}/{$month}/{$day}", 404);

        $this->post = $post->load('author', 'attachments');
    }

    public function title(): string
    {
        return $this->post->title;
    }
}; ?>

<div>
    <flux:container class="py-10">
        <article class="mx-auto max-w-3xl space-y-8">
            <div class="space-y-4">
                <flux:heading size="2xl" level="1">
                    {{ $post->title }}
                </flux:heading>

                <div class="flex items-center gap-2 text-sm text-zinc-600">
                    <flux:text size="sm">
                        By {{ $post->author->name }}
                    </flux:text>
                    <span>•</span>
                    <flux:text size="sm">
                        {{ $post->published_at->format('F j, Y') }}
                    </flux:text>
                </div>
            </div>

            @if ($post->featured_image_url)
                <img 
                    src="{{ $post->featured_image_url }}" 
                    alt="{{ $post->title }}"
                    class="w-full rounded-lg"
                />
            @endif

            <div class="prose prose-zinc dark:prose-invert max-w-none">
                {!! $post->content !!}
            </div>

            @if ($post->attachments->isNotEmpty())
                <div class="border-t pt-8">
                    <flux:heading size="lg" class="mb-4">Attachments</flux:heading>
                    <div class="space-y-2">
                        @foreach ($post->attachments as $file)
                            <a 
                                href="{{ $file->url }}" 
                                target="_blank"
                                class="flex items-center gap-3 p-3 bg-zinc-50 dark:bg-zinc-800 rounded-lg hover:bg-zinc-100 dark:hover:bg-zinc-700 transition"
                            >
                                @if ($file->isImage())
                                    <img src="{{ $file->url }}" alt="{{ $file->name }}" class="w-12 h-12 object-cover rounded" />
                                @else
                                    <flux:icon.document-text class="size-12 text-zinc-400" />
                                @endif
                                <div>
                                    <flux:text size="sm" class="font-medium">{{ $file->name }}</flux:text>
                                    <flux:text size="xs" class="text-zinc-500">{{ $file->getHumanReadableSize() }}</flux:text>
                                </div>
                                <flux:icon.arrow-down-tray class="ml-auto size-5 text-zinc-400" />
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="border-t pt-8">
                <flux:link href="{{ route('posts.index') }}" class="inline-flex items-center gap-1">
                    <flux:icon.arrow-left class="size-4" />
                    Back to all posts
                </flux:link>
            </div>
        </article>
    </flux:container>
</div>
