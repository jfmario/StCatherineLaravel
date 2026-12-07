<?php

use App\Models\Post;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.site')] #[Title('News & Posts')] class extends Component {
    use WithPagination;

    #[Computed]
    public function posts(): LengthAwarePaginator
    {
        return Post::query()
            ->published()
            ->with('author')
            ->latest()
            ->paginate(12);
    }
}; ?>

<div>
    <flux:container class="space-y-8 py-10">
        <flux:heading size="xl" level="1">News & Posts</flux:heading>

        @if ($this->posts->isNotEmpty())
            <div class="grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($this->posts as $post)
                    <flux:card>
                        <a href="{{ route('posts.show', $post) }}" class="block space-y-4">
                            @if ($post->featured_image_url)
                                <img 
                                    src="{{ $post->featured_image_url }}" 
                                    alt="{{ $post->title }}"
                                    class="w-full h-48 object-cover rounded-lg"
                                />
                            @endif

                            <div class="space-y-2">
                                <flux:heading size="lg" level="3">
                                    {{ $post->title }}
                                </flux:heading>

                                <flux:text size="sm" class="text-zinc-600">
                                    {{ $post->published_at->format('F j, Y') }} • By {{ $post->author->name }}
                                </flux:text>

                                @if ($post->summary)
                                    <flux:text>
                                        {{ Str::limit($post->summary, 120) }}
                                    </flux:text>
                                @else
                                    <flux:text>
                                        {{ Str::limit(strip_tags($post->content), 120) }}
                                    </flux:text>
                                @endif

                                <flux:link href="{{ route('posts.show', $post) }}" class="inline-flex items-center gap-1">
                                    Read more
                                    <flux:icon.arrow-right class="size-4" />
                                </flux:link>
                            </div>
                        </a>
                    </flux:card>
                @endforeach
            </div>

            <div class="mt-8">
                {{ $this->posts->links() }}
            </div>
        @else
            <flux:card>
                <div class="text-center py-12">
                    <flux:icon.document-text class="mx-auto size-12 text-zinc-400" />
                    <flux:heading size="lg" class="mt-4">No posts yet</flux:heading>
                    <flux:text class="mt-2">Check back soon for updates</flux:text>
                </div>
            </flux:card>
        @endif
    </flux:container>
</div>
