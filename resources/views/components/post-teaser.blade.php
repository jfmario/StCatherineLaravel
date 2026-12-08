@props([
    'post',
    'showThumbnail' => false,
    'showAuthor' => false,
])

<a href="{{ route('posts.show', $post->showRouteParameters()) }}" class="group flex items-start gap-4 py-4">
    @if ($showThumbnail && $post->featured_image_url)
        <img
            src="{{ $post->featured_image_url }}"
            alt="{{ $post->title }}"
            class="h-24 w-32 shrink-0 rounded object-cover"
        />
    @endif

    <div class="min-w-0 space-y-1">
        <flux:heading size="lg" level="3" class="group-hover:underline">
            {{ $post->title }}
        </flux:heading>

        <flux:text size="sm" class="text-zinc-600">
            {{ $post->published_at->format('F j, Y') }}
            @if ($showAuthor)
                • By {{ $post->author->name }}
            @endif
        </flux:text>

        @if ($post->summary)
            <flux:text>
                {{ Str::limit($post->summary, 120) }}
            </flux:text>
        @endif
    </div>
</a>
