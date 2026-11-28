<x-mail::message>
# {{ __('Hello :name', ['name' => $invitation->name]) }}

{{ __(':inviter has invited you to join :app. Use the button below to choose a password and create your account.', ['inviter' => $invitation->inviter->name, 'app' => config('app.name')]) }}

<x-mail::button :url="$url">
{{ __('Accept invitation') }}
</x-mail::button>

{{ __('This link expires on :date.', ['date' => $invitation->expires_at->toFormattedDateString()]) }}
</x-mail::message>
