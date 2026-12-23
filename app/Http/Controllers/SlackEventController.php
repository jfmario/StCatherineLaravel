<?php

namespace App\Http\Controllers;

use App\Jobs\AnswerSlackMention;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class SlackEventController extends Controller
{
    /**
     * Receive Slack's Events API. Slack expects an answer within three seconds and
     * resends the event otherwise, so the assistant never runs before the response.
     */
    public function __invoke(Request $request): Response|string
    {
        if ($request->input('type') === 'url_verification') {
            return (string) $request->input('challenge');
        }

        $event = $request->input('event', []);

        if (($event['type'] ?? null) !== 'app_mention' || isset($event['bot_id'])) {
            return response()->noContent();
        }

        if (! Cache::add('slack-event:'.$request->input('event_id'), true, now()->addDay())) {
            return response()->noContent();
        }

        $job = new AnswerSlackMention(
            channelId: $event['channel'],
            threadTs: $event['thread_ts'] ?? $event['ts'],
            slackUserId: $event['user'],
            text: str_replace('<@'.$request->input('authorizations.0.user_id').'>', '', $event['text'] ?? ''),
        );

        // A sync queue would run the job inside this request. Deferring runs it after the response instead.
        if (config('queue.default') === 'sync') {
            set_time_limit($job->timeout);
            $job->onConnection('deferred');
        }

        dispatch($job);

        return response()->noContent();
    }
}
