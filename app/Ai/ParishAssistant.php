<?php

namespace App\Ai;

use App\Ai\Agents\ParishAssistantAgent;
use App\Enums\PermissionName;
use App\Models\SlackThread;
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
     * Answer a message from a website user who may use the assistant.
     * Iterate the result for stream events; afterwards its conversationId
     * identifies the conversation to pass back next time.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function reply(User $user, string $message, ?string $conversationId = null): StreamableAgentResponse
    {
        Gate::forUser($user)->authorize(PermissionName::UseAssistant->value);

        return $this->answer(
            message: $message,
            participant: $user,
            rateLimitKey: "assistant:{$user->id}",
            logContext: ['user_id' => $user->id],
            conversationId: $conversationId,
        );
    }

    /**
     * Answer a Slack mention. Anyone who can mention the bot may ask; the thread
     * owns the conversation so everyone in it can continue it.
     *
     * @throws ValidationException
     */
    public function replyFromSlack(string $slackUserId, string $message, SlackThread $thread): StreamableAgentResponse
    {
        return $this->answer(
            message: $message,
            participant: $thread,
            rateLimitKey: "assistant:slack:{$slackUserId}",
            logContext: ['slack_user_id' => $slackUserId],
            conversationId: $thread->conversation_id,
        );
    }

    /**
     * @param  array<string, mixed>  $logContext
     *
     * @throws AuthorizationException|ValidationException
     */
    private function answer(string $message, Model $participant, string $rateLimitKey, array $logContext, ?string $conversationId): StreamableAgentResponse
    {
        Validator::validate(['message' => $message], [
            'message' => ['required', 'string', 'max:'.config('assistant.max_message_length')],
        ]);

        if ($conversationId !== null) {
            $this->authorizeConversation($participant, $conversationId);
        }

        $sent = RateLimiter::attempt($rateLimitKey, config('assistant.messages_per_minute'), fn (): bool => true);

        if (! $sent) {
            throw ValidationException::withMessages(['message' => __('You are sending messages too quickly. Please wait a minute.')]);
        }

        return (new ParishAssistantAgent)
            ->continueOrStart($conversationId, as: $participant)
            ->stream($message)
            ->then(function (StreamedAgentResponse $response) use ($logContext): void {
                Log::info('Assistant reply', [
                    ...$logContext,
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
