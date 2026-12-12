<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Slack Channels
    |--------------------------------------------------------------------------
    |
    | Maps a purpose to the Slack channel (name like "#contact-form" or a
    | channel ID) that messages for that purpose are posted to. The bot token
    | lives in config/services.php under slack.notifications.
    |
    */

    'channels' => [
        'contact_form' => env('SLACK_CONTACT_FORM_CHANNEL'),
    ],

];
