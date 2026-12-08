<?php

use App\Enums\PermissionName;
use App\Models\Page;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Manage Pages')] class extends Component {
    public function mount(): void
    {
        $this->authorizeManage();
    }

    #[Computed]
    public function pages(): Collection
    {
        return Page::query()
            ->with('author')
            ->latest()
            ->get();
    }

    public function deletePage(int $pageId): void
    {
        $this->authorizeManage();

        $page = Page::findOrFail($pageId);
        $page->delete();

        Flux::toast('Page deleted successfully');
    }

    public function togglePublish(int $pageId): void
    {
        $this->authorizeManage();

        $page = Page::findOrFail($pageId);

        if ($page->isPublished()) {
            $page->unpublish();
            Flux::toast('Page unpublished');
        } else {
            $page->publish();
            Flux::toast('Page published');
        }
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can(PermissionName::ManagePages->value), 403);
    }
}; ?>

<div>
    <flux:container class="space-y-8 py-10">
        <div class="flex items-center justify-between">
            <flux:heading size="xl" level="1">Manage Pages</flux:heading>
            <flux:button href="{{ route('admin.pages.create') }}" icon="plus">
                Create Page
            </flux:button>
        </div>

        @if ($this->pages->isNotEmpty())
            <div class="space-y-4">
                @foreach ($this->pages as $page)
                    <flux:card>
                        <div class="flex items-start justify-between gap-4">
                            <div class="flex-1 space-y-2">
                                <div class="flex items-center gap-2">
                                    <flux:heading size="lg" level="3">
                                        {{ $page->name }}
                                    </flux:heading>
                                    @if ($page->isPublished())
                                        <flux:badge color="green">Published</flux:badge>
                                    @else
                                        <flux:badge color="zinc">Draft</flux:badge>
                                    @endif
                                </div>

                                <flux:text size="sm" class="text-zinc-600">
                                    By {{ $page->author->name }} • {{ $page->created_at->diffForHumans() }}
                                </flux:text>

                                @php($preview = Str::limit(trim(html_entity_decode(strip_tags($page->content))), 150))
                                @if ($preview !== '')
                                    <flux:text>{{ $preview }}</flux:text>
                                @endif
                            </div>

                            <div class="flex items-center gap-2">
                                <flux:button
                                    href="{{ route('admin.pages.edit', $page) }}"
                                    variant="ghost"
                                    size="sm"
                                    icon="pencil"
                                >
                                    Edit
                                </flux:button>

                                <flux:button
                                    wire:click="togglePublish({{ $page->id }})"
                                    variant="ghost"
                                    size="sm"
                                    :icon="$page->isPublished() ? 'eye-slash' : 'eye'"
                                >
                                    {{ $page->isPublished() ? 'Unpublish' : 'Publish' }}
                                </flux:button>

                                <flux:button
                                    wire:click="deletePage({{ $page->id }})"
                                    wire:confirm="Are you sure you want to delete this page?"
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
                    <flux:heading size="lg" class="mt-4">No pages yet</flux:heading>
                    <flux:text class="mt-2">Get started by creating your first page</flux:text>
                    <flux:button href="{{ route('admin.pages.create') }}" class="mt-4" icon="plus">
                        Create Page
                    </flux:button>
                </div>
            </flux:card>
        @endif
    </flux:container>
</div>
