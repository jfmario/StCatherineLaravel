<?php

namespace App\Listeners;

use App\Events\ContactFormSubmitted;
use App\Notifications\ContactFormReceived;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class SendContactFormToSlack implements ShouldQueue
{
    public int $tries = 3;

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function handle(ContactFormSubmitted $event): void
    {
        $channel = config('slack.channels.contact_form');

        if (blank($channel)) {
            Log::warning('Contact form Slack channel is not configured; skipping Slack post.', [
                'contact_message_id' => $event->contactMessage->id,
            ]);

            return;
        }

        Notification::route('slack', $channel)
            ->notify(new ContactFormReceived($event->contactMessage));
    }
}
