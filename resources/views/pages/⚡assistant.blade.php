<?php

use App\Ai\ParishAssistant;
use App\Enums\PermissionName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Streaming\Events\Error;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolCall;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\DefaultAttributes\DefaultAttributesExtension;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Parish Assistant')] class extends Component {
    private const TOOL_LABELS = [
        'describe_site_data' => 'Looking at the site data…',
        'query_site_data' => 'Searching the site data…',
        'get_calendar' => 'Checking the calendar…',
        'read_site_page' => 'Reading the website…',
        'search_web' => 'Searching the web…',
    ];

    #[Locked]
    public ?string $conversationId = null;

    public string $message = '';

    /** The question currently being answered. */
    #[Locked]
    public string $pending = '';

    public function mount(): void
    {
        $this->authorizeUse();
    }

    /**
     * @return Collection<int, Conversation>
     */
    #[Computed]
    public function conversations(): Collection
    {
        return $this->ownConversations()->latest('updated_at')->limit(20)->get();
    }

    /**
     * @return Collection<int, ConversationMessage>|array{}
     */
    #[Computed]
    public function transcript(): iterable
    {
        if ($this->conversationId === null) {
            return [];
        }

        return $this->ownConversations()
            ->findOrFail($this->conversationId)
            ->messages()
            ->whereIn('role', ['user', 'assistant'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    public function ask(): void
    {
        $this->authorizeUse();

        $this->validate([
            'message' => ['required', 'string', 'max:'.config('assistant.max_message_length')],
        ]);

        $this->pending = $this->message;
        $this->reset('message');
        $this->resetErrorBag();

        $this->js('$wire.respond()');
    }

    public function respond(ParishAssistant $assistant): void
    {
        $this->authorizeUse();

        if ($this->pending === '') {
            return;
        }

        set_time_limit(0);

        try {
            $response = $assistant->reply(auth()->user(), $this->pending, $this->conversationId);

            foreach ($response as $event) {
                if ($event instanceof TextDelta) {
                    $this->stream(to: 'answer', content: e($event->delta));
                } elseif ($event instanceof ToolCall) {
                    $this->stream(to: 'status', content: self::TOOL_LABELS[$event->toolCall->name] ?? 'Working…', replace: true);
                } elseif ($event instanceof Error) {
                    throw new RuntimeException($event->message);
                }
            }

            $this->conversationId = $response->conversationId;
        } catch (ValidationException $exception) {
            $this->message = $this->pending;
            $this->addError('message', $exception->validator->errors()->first());
        } catch (Throwable $exception) {
            report($exception);

            $this->message = $this->pending;
            $this->addError('message', __('The assistant could not answer just now. Please try again.'));
        }

        $this->pending = '';

        unset($this->transcript, $this->conversations);
    }

    public function newConversation(): void
    {
        $this->reset('conversationId', 'message', 'pending');
        $this->resetErrorBag();

        unset($this->transcript);
    }

    public function selectConversation(string $conversationId): void
    {
        $this->authorizeUse();

        app(ParishAssistant::class)->authorizeConversation(auth()->user(), $conversationId);

        $this->newConversation();
        $this->conversationId = $conversationId;
    }

    /**
     * Markdown from the model, with links opening in a new tab. Attribute-free formatting
     * tags are honored; any other HTML is shown as text, and remote images are removed.
     */
    public function renderMarkdown(string $markdown): string
    {
        $html = Str::markdown($markdown, [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'renderer' => ['soft_break' => "<br />\n"],
            'default_attributes' => [Link::class => ['target' => '_blank', 'rel' => 'noopener noreferrer']],
        ], [new DefaultAttributesExtension]);

        $html = (string) preg_replace('~&lt;(/?(?:br|hr|u|b|i|em|strong|sup|sub|small))\s*/?&gt;~i', '<$1>', $html);

        return (string) preg_replace('/<img\b[^>]*>/i', '', $html);
    }

    /**
     * @return Builder<Conversation>
     */
    private function ownConversations(): Builder
    {
        $user = auth()->user();

        return Conversation::query()
            ->where('participant_type', Conversation::participantType($user))
            ->where('participant_id', Conversation::participantKey($user));
    }

    private function authorizeUse(): void
    {
        $this->authorize(PermissionName::UseAssistant->value);
    }
}; ?>

<div class="mx-auto flex w-full max-w-5xl flex-col gap-6 lg:flex-row">
    <aside class="space-y-2 lg:w-56 lg:shrink-0">
        <flux:button wire:click="newConversation" icon="plus" class="w-full">New conversation</flux:button>

        @foreach ($this->conversations as $conversation)
            <flux:button
                wire:key="conversation-{{ $conversation->id }}"
                wire:click="selectConversation('{{ $conversation->id }}')"
                :variant="$conversation->id === $conversationId ? 'filled' : 'ghost'"
                size="sm"
                class="w-full justify-start! overflow-hidden [&>span]:min-w-0"
            >
                <span class="block truncate">{{ $conversation->title }}</span>
            </flux:button>
        @endforeach
    </aside>

    <section class="min-w-0 flex-1 space-y-4">
        <div>
            <flux:heading size="xl" level="1">Parish Assistant</flux:heading>
            <flux:text>Ask about St Catherine Orthodox Church. For personal spiritual advice, please speak with your priest. Answers can be wrong, so check anything important.</flux:text>
        </div>

        @foreach ($this->transcript as $entry)
            @continue($entry->content === '')

            <div wire:key="message-{{ $entry->id }}">
                @if ($entry->role === 'user')
                    <flux:card class="ml-auto max-w-[85%]"><div class="whitespace-pre-wrap">{{ $entry->content }}</div></flux:card>
                @else
                    <div class="rich-content [&_pre]:whitespace-pre-wrap [&_table]:block [&_table]:overflow-x-auto">
                        {!! $this->renderMarkdown($entry->content) !!}
                    </div>
                @endif
            </div>
        @endforeach

        @if ($pending !== '')
            <div wire:key="pending" class="space-y-4">
                <flux:card class="ml-auto max-w-[85%]"><div class="whitespace-pre-wrap">{{ $pending }}</div></flux:card>
                <flux:text wire:stream="status">Thinking…</flux:text>
                <div class="whitespace-pre-wrap" wire:stream="answer"></div>
            </div>
        @endif

        <form wire:submit="ask" class="space-y-2">
            <flux:textarea wire:model="message" label="Your question" rows="3" />
            <flux:button type="submit" variant="primary" :disabled="$pending !== ''">Send</flux:button>
        </form>
    </section>
</div>
