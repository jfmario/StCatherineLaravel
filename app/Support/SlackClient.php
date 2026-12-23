<?php

namespace App\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The few Slack Web API calls the assistant needs.
 */
class SlackClient
{
    private const MAX_MARKDOWN_LENGTH = 12000;

    public function emailFor(string $userId): ?string
    {
        $response = $this->request()->get('users.info', ['user' => $userId])->throw();

        if (! $response->json('ok')) {
            throw new RuntimeException("Slack users.info failed: {$response->json('error')}");
        }

        return $response->json('user.profile.email');
    }

    public function reply(string $channelId, string $threadTs, string $markdown): void
    {
        // Keep model output from pinging people or the whole channel.
        $markdown = str_replace(['<!', '<@'], ['&lt;!', '&lt;@'], $markdown);

        $response = $this->request()->post('chat.postMessage', [
            'channel' => $channelId,
            'thread_ts' => $threadTs,
            'markdown_text' => Str::limit($markdown, self::MAX_MARKDOWN_LENGTH - 3),
            'unfurl_links' => false,
            'unfurl_media' => false,
        ])->throw();

        if (! $response->json('ok')) {
            throw new RuntimeException("Slack chat.postMessage failed: {$response->json('error')}");
        }
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl('https://slack.com/api')
            ->withToken((string) config('services.slack.notifications.bot_user_oauth_token'))
            ->acceptJson()
            ->timeout(15);
    }
}
