<?php

use App\Ai\Agents\ParishAssistantAgent;
use App\Enums\PermissionName;
use App\Jobs\AnswerSlackMention;
use App\Models\SlackThread;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Models\ConversationMessage;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    config([
        'services.slack.signing_secret' => 'test-secret',
        'services.slack.notifications.bot_user_oauth_token' => 'xoxb-test',
        'queue.default' => 'database',
    ]);
});

function slackUser(string $email): User
{
    Permission::findOrCreate(PermissionName::UseAssistant->value);

    return User::factory()->create(['email' => $email])->givePermissionTo(PermissionName::UseAssistant->value);
}

function mention(array $event = [], string $eventId = 'Ev1'): array
{
    return [
        'type' => 'event_callback',
        'event_id' => $eventId,
        'authorizations' => [['user_id' => 'UBOT']],
        'event' => [
            'type' => 'app_mention',
            'channel' => 'C1',
            'user' => 'U1',
            'ts' => '1700000000.000100',
            'text' => '<@UBOT> What is theosis?',
            ...$event,
        ],
    ];
}

function sendFromSlack(array $payload, string $secret = 'test-secret', ?int $timestamp = null): TestResponse
{
    $body = json_encode($payload);
    $timestamp ??= now()->getTimestamp();

    return test()->call('POST', route('slack.events'), server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_SLACK_REQUEST_TIMESTAMP' => (string) $timestamp,
        'HTTP_X_SLACK_SIGNATURE' => 'v0='.hash_hmac('sha256', "v0:{$timestamp}:{$body}", $secret),
    ], content: $body);
}

function fakeSlack(string $email = 'reader@example.com'): void
{
    Http::preventStrayRequests();
    Http::fake([
        'slack.com/api/users.info*' => Http::response(['ok' => true, 'user' => ['profile' => ['email' => $email]]]),
        'slack.com/api/chat.postMessage' => Http::response(['ok' => true]),
    ]);
}

function assertPostedToThread(string $text): void
{
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), 'chat.postMessage')
        && $request['channel'] === 'C1'
        && $request['thread_ts'] === '1700000000.000100'
        && str_contains($request['markdown_text'], $text));
}

test('it answers the url verification challenge', function () {
    sendFromSlack(['type' => 'url_verification', 'challenge' => 'abc123'])->assertOk()->assertSee('abc123');
});

test('it rejects requests slack did not sign recently', function (string $secret, int $age) {
    Queue::fake();

    sendFromSlack(mention(), $secret, now()->getTimestamp() - $age)->assertUnauthorized();

    Queue::assertNothingPushed();
})->with([
    'wrong secret' => ['other-secret', 0],
    'replayed' => ['test-secret', 600],
]);

test('a mention is queued once even when slack resends it', function () {
    Queue::fake();

    sendFromSlack(mention())->assertNoContent();
    sendFromSlack(mention())->assertNoContent();

    Queue::assertPushedTimes(AnswerSlackMention::class, 1);
});

test('bot messages and other events are ignored', function (array $event) {
    Queue::fake();

    sendFromSlack(mention($event))->assertNoContent();

    Queue::assertNothingPushed();
})->with([
    'from a bot' => [['bot_id' => 'B1']],
    'plain message' => [['type' => 'message']],
]);

test('a sync queue runs the job after the response instead of inside it', function () {
    config(['queue.default' => 'sync']);
    Queue::fake();

    sendFromSlack(mention())->assertNoContent();

    Queue::assertPushed(AnswerSlackMention::class, fn (AnswerSlackMention $job) => $job->connection === 'deferred');
});

test('mentions in one thread share a conversation across users', function () {
    slackUser('reader@example.com');
    slackUser('other@example.com');
    Http::preventStrayRequests();
    Http::fake([
        'slack.com/api/users.info?user=U1' => Http::response(['ok' => true, 'user' => ['profile' => ['email' => 'Reader@example.com']]]),
        'slack.com/api/users.info?user=U2' => Http::response(['ok' => true, 'user' => ['profile' => ['email' => 'other@example.com']]]),
        'slack.com/api/chat.postMessage' => Http::response(['ok' => true]),
    ]);
    ParishAssistantAgent::fake(['Union with God.', 'By grace.'])->preventStrayPrompts();

    dispatch_sync(new AnswerSlackMention('C1', '1700000000.000100', 'U1', 'What is theosis?'));
    $first = SlackThread::sole()->conversation_id;
    dispatch_sync(new AnswerSlackMention('C1', '1700000000.000100', 'U2', 'How?'));

    expect(SlackThread::sole()->conversation_id)->toBe($first)
        ->and(ConversationMessage::where('conversation_id', $first)->count())->toBe(4);
    assertPostedToThread('Union with God.');
    assertPostedToThread('By grace.');
});

test('people without assistant access are turned away', function () {
    User::factory()->create(['email' => 'reader@example.com']);
    fakeSlack();
    ParishAssistantAgent::fake()->preventStrayPrompts();

    dispatch_sync(new AnswerSlackMention('C1', '1700000000.000100', 'U1', 'Hello'));

    ParishAssistantAgent::assertNeverPrompted();
    assertPostedToThread('only answer people with access');
});

test('model output cannot ping the channel', function () {
    slackUser('reader@example.com');
    fakeSlack();
    ParishAssistantAgent::fake(['<!channel> hello']);

    dispatch_sync(new AnswerSlackMention('C1', '1700000000.000100', 'U1', 'Hello'));

    assertPostedToThread('&lt;!channel> hello');
});

test('a failure is reported in the thread', function () {
    slackUser('reader@example.com');
    fakeSlack();
    ParishAssistantAgent::fake(fn () => throw new RuntimeException('Bedrock is down'));

    expect(fn () => dispatch(new AnswerSlackMention('C1', '1700000000.000100', 'U1', 'Hello'))->onConnection('sync'))
        ->toThrow(RuntimeException::class);

    assertPostedToThread('could not answer just now');
});

test('with a sync queue the answer is still posted to the thread', function () {
    config(['queue.default' => 'sync']);
    slackUser('reader@example.com');
    fakeSlack();
    ParishAssistantAgent::fake(['Union with God.'])->preventStrayPrompts();

    sendFromSlack(mention())->assertNoContent();

    ParishAssistantAgent::assertPrompted('What is theosis?');
    assertPostedToThread('Union with God.');
});
