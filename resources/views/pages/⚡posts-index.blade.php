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
            <div class="divide-y divide-[var(--liturgical-border)]">
                @foreach ($this->posts as $post)
                    <x-post-teaser :post="$post" show-thumbnail show-author />
                @endforeach
            </div>

            <div class="mt-8">
                {{ $this->posts->links() }}
            </div>
        @else
            <div class="py-12 text-center">
                <flux:icon.document-text class="mx-auto size-12 text-zinc-400" />
                <flux:heading size="lg" class="mt-4">No posts yet</flux:heading>
                <flux:text class="mt-2">Check back soon for updates</flux:text>
            </div>
        @endif
    </flux:container>
</div>
