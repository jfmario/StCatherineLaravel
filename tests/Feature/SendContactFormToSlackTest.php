<?php

use App\Enums\PhoneContactPreference;
use App\Events\ContactFormSubmitted;
use App\Listeners\SendContactFormToSlack;
use App\Models\ContactMessage;
use App\Notifications\ContactFormReceived;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

test('the listener is registered for the contact form event', function () {
    Event::fake();

    Event::assertListening(ContactFormSubmitted::class, SendContactFormToSlack::class);
});

test('the message is posted to the configured contact form channel', function () {
    Notification::fake();
    config(['slack.channels.contact_form' => '#contact-form']);

    $contactMessage = ContactMessage::factory()->create();

    (new SendContactFormToSlack)->handle(new ContactFormSubmitted($contactMessage));

    Notification::assertSentOnDemand(
        ContactFormReceived::class,
        fn (ContactFormReceived $notification, array $channels, object $notifiable) => $notifiable->routes['slack'] === '#contact-form'
            && $notification->contactMessage->is($contactMessage),
    );
});

test('nothing is sent when no channel is configured', function () {
    Notification::fake();
    config(['slack.channels.contact_form' => null]);

    (new SendContactFormToSlack)->handle(new ContactFormSubmitted(ContactMessage::factory()->create()));

    Notification::assertNothingSent();
});

test('the slack message includes the submitted details', function () {
    $contactMessage = ContactMessage::factory()
        ->withPhone(PhoneContactPreference::Text)
        ->create(['name' => 'Jane Doe', 'message' => 'Hello there']);

    $payload = json_encode(
        (new ContactFormReceived($contactMessage))->toSlack(new stdClass)->toArray(),
    );

    expect($payload)
        ->toContain('Jane Doe')
        ->toContain('Hello there')
        ->toContain($contactMessage->phone)
        ->toContain('prefers Text');
});
