<?php

namespace App\Ai;

use App\Ai\Agents\ParishAssistantAgent;
use App\Enums\PermissionName;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Contracts\VerifiesConversationOwnership;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Responses\StreamableAgentResponse;
use Laravel\Ai\Responses\StreamedAgentResponse;

/**
 * The single way into the assistant for every interface (the dashboard and Slack).
 */
class ParishAssistant
{
    public function __construct(private ConversationStore $conversations) {}

    /**
     * Answer a message. Iterate the result for stream events; afterwards its
     * conversationId identifies the conversation to pass back next time.
     *
     * The user is who is asking. The participant owns the conversation, and is the
     * user unless several people share it, as in a Slack thread.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function reply(User $user, string $message, ?string $conversationId = null, ?Model $participant = null): StreamableAgentResponse
    {
        Gate::forUser($user)->authorize(PermissionName::UseAssistant->value);

        Validator::validate(['message' => $message], [
            'message' => ['required', 'string', 'max:'.config('assistant.max_message_length')],
        ]);

        $participant ??= $user;

        if ($conversationId !== null) {
            $this->authorizeConversation($participant, $conversationId);
        }

        $sent = RateLimiter::attempt("assistant:{$user->id}", config('assistant.messages_per_minute'), fn (): bool => true);

        if (! $sent) {
            throw ValidationException::withMessages(['message' => __('You are sending messages too quickly. Please wait a minute.')]);
        }

        return (new ParishAssistantAgent)
            ->continueOrStart($conversationId, as: $participant)
            ->stream($message)
            ->then(function (StreamedAgentResponse $response) use ($user): void {
                Log::info('Assistant reply', [
                    'user_id' => $user->id,
                    'conversation_id' => $response->conversationId,
                    'usage' => $response->usage->toArray(),
                ]);
            });
    }

    /**
     * @throws AuthorizationException
     */
    public function authorizeConversation(Model $participant, string $conversationId): void
    {
        $owns = $this->conversations instanceof VerifiesConversationOwnership
            && $this->conversations->conversationBelongsTo(
                $conversationId,
                Conversation::participantType($participant),
                Conversation::participantKey($participant),
            );

        if (! $owns) {
            throw new AuthorizationException;
        }
    }
}
