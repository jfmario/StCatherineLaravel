<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects requests that Slack did not sign with this app's signing secret.
 */
class VerifySlackSignature
{
    private const MAX_AGE_SECONDS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.slack.signing_secret');
        $timestamp = (string) $request->header('X-Slack-Request-Timestamp');

        abort_if($secret === '' || ! ctype_digit($timestamp), 401);
        abort_if(abs(now()->getTimestamp() - (int) $timestamp) > self::MAX_AGE_SECONDS, 401);

        $expected = 'v0='.hash_hmac('sha256', "v0:{$timestamp}:{$request->getContent()}", $secret);

        abort_unless(hash_equals($expected, (string) $request->header('X-Slack-Signature')), 401);

        return $next($request);
    }
}
