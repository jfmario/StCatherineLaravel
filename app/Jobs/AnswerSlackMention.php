<?php

namespace App\Jobs;

use App\Ai\ParishAssistant;
use App\Enums\PermissionName;
use App\Models\SlackThread;
use App\Models\User;
use App\Support\SlackClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Streaming\Events\Error;
use RuntimeException;
use Throwable;

/**
 * Passes one @mention to the Parish Assistant and posts the answer in its thread.
 */
class AnswerSlackMention implements ShouldQueue
{
    use Queueable;

    /** A retry would ask the model again and could post a second answer. */
    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(
        public string $channelId,
        public string $threadTs,
        public string $slackUserId,
        public string $text,
    ) {}

    public function handle(ParishAssistant $assistant, SlackClient $slack): void
    {
        $email = $slack->emailFor($this->slackUserId);
        $user = $email === null ? null : User::query()
            ->whereRaw('lower(email) = ?', [mb_strtolower($email)])
            ->whereNotNull('email_verified_at')
            ->first();

        if ($user === null || Gate::forUser($user)->denies(PermissionName::UseAssistant->value)) {
            $this->post($slack, __('Sorry, I can only answer people with access to the Parish Assistant on the website. Ask an administrator, and make sure your Slack email matches your website account.'));

            return;
        }

        // One message at a time per thread, so each sees the history before it.
        Cache::lock("slack-thread:{$this->channelId}:{$this->threadTs}", $this->timeout)
            ->block(60, fn () => $this->answer($assistant, $slack, $user));
    }

    public function failed(?Throwable $exception): void
    {
        $this->post(app(SlackClient::class), __('The assistant could not answer just now. Please try again.'));
    }

    private function answer(ParishAssistant $assistant, SlackClient $slack, User $user): void
    {
        $thread = SlackThread::firstOrCreate(['channel_id' => $this->channelId, 'thread_ts' => $this->threadTs]);

        // Slack sends these three characters as entities.
        $message = trim(str_replace(['&lt;', '&gt;', '&amp;'], ['<', '>', '&'], $this->text));

        try {
            $response = $assistant->reply($user, $message, $thread->conversation_id, participant: $thread);
        } catch (ValidationException $exception) {
            $this->post($slack, $exception->validator->errors()->first());

            return;
        }

        foreach ($response as $event) {
            if ($event instanceof Error) {
                throw new RuntimeException($event->message);
            }
        }

        $thread->update(['conversation_id' => $response->conversationId]);

        $this->post($slack, filled($response->text) ? $response->text : __('I do not have an answer to that.'));
    }

    private function post(SlackClient $slack, string $markdown): void
    {
        $slack->reply($this->channelId, $this->threadTs, $markdown);
    }
}
