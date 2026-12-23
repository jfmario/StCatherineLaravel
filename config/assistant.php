<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Model
    |--------------------------------------------------------------------------
    |
    | The Bedrock model or inference profile ID that powers the assistant.
    | Changing it also means updating the IAM policy that allows invoking it.
    |
    */

    'model' => env('ASSISTANT_MODEL', 'us.amazon.nova-2-lite-v1:0'),

    'max_steps' => (int) env('ASSISTANT_MAX_STEPS', 10),

    'max_tokens' => (int) env('ASSISTANT_MAX_TOKENS', 4096),

    /* Seconds allowed for each call to the model. */
    'timeout' => (int) env('ASSISTANT_TIMEOUT', 90),

    'history_messages' => 40,

    'max_message_length' => 4000,

    'messages_per_minute' => 10,

    'web_search' => [
        'region' => env('ASSISTANT_WEB_SEARCH_REGION', 'us-east-1'),
        'max_results' => 5,
    ],

    'query' => [
        'max_rows' => 100,
        'max_characters' => 20000,
        'timeout_ms' => 5000,
    ],

];
