<?php

use App\Enums\PhoneContactPreference;
use App\Events\ContactFormSubmitted;
use App\Models\ContactMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * A contact form that has been open long enough to pass the minimum fill time.
 */
function contactForm(int $secondsOpen = 3): Testable
{
    test()->freezeSecond();

    $component = Livewire::test('pages::contact');

    test()->travel($secondsOpen)->seconds();

    return $component;
}

test('guests can view the contact page', function () {
    $this->get(route('contact'))
        ->assertOk()
        ->assertSee('Send Message')
        ->assertDontSee('Subject');
});

test('an email-only submission is saved and dispatches the event', function () {
    Event::fake([ContactFormSubmitted::class]);

    contactForm()
        ->set('name', 'Jane Doe')
        ->set('email', 'jane@example.com')
        ->set('message', 'Hello there')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('submitted', true);

    $saved = ContactMessage::sole();

    expect($saved->name)->toBe('Jane Doe')
        ->and($saved->email)->toBe('jane@example.com')
        ->and($saved->phone)->toBeNull()
        ->and($saved->phone_contact_preference)->toBeNull();

    Event::assertDispatched(
        ContactFormSubmitted::class,
        fn (ContactFormSubmitted $event) => $event->contactMessage->is($saved),
    );
});

test('a phone-only submission stores the contact preference', function () {
    contactForm()
        ->set('name', 'Jane Doe')
        ->set('phone', '803-555-0100')
        ->set('phone_contact_preference', PhoneContactPreference::Text->value)
        ->set('message', 'Hello there')
        ->call('send')
        ->assertHasNoErrors();

    $saved = ContactMessage::sole();

    expect($saved->email)->toBeNull()
        ->and($saved->phone)->toBe('803-555-0100')
        ->and($saved->phone_contact_preference)->toBe(PhoneContactPreference::Text);
});

test('either email or phone is required', function () {
    Event::fake([ContactFormSubmitted::class]);

    contactForm()
        ->set('name', 'Jane Doe')
        ->set('message', 'Hello there')
        ->call('send')
        ->assertHasErrors(['email', 'phone']);

    expect(ContactMessage::count())->toBe(0);
    Event::assertNotDispatched(ContactFormSubmitted::class);
});

test('a phone number requires a call or text preference', function () {
    contactForm()
        ->set('name', 'Jane Doe')
        ->set('phone', '803-555-0100')
        ->set('message', 'Hello there')
        ->call('send')
        ->assertHasErrors(['phone_contact_preference' => 'required_with'])
        ->set('phone_contact_preference', 'carrier-pigeon')
        ->call('send')
        ->assertHasErrors('phone_contact_preference');
});

test('the preference is discarded when no phone is given', function () {
    contactForm()
        ->set('name', 'Jane Doe')
        ->set('email', 'jane@example.com')
        ->set('phone_contact_preference', PhoneContactPreference::Call->value)
        ->set('message', 'Hello there')
        ->call('send')
        ->assertHasNoErrors();

    expect(ContactMessage::sole()->phone_contact_preference)->toBeNull();
});

test('name and message are required', function () {
    contactForm()
        ->set('email', 'jane@example.com')
        ->call('send')
        ->assertHasErrors(['name' => 'required', 'message' => 'required']);
});

test('honeypot submissions are silently discarded', function () {
    Event::fake([ContactFormSubmitted::class]);

    contactForm()
        ->set('name', 'Spam Bot')
        ->set('email', 'bot@example.com')
        ->set('message', 'Buy now')
        ->set('website', 'http://spam.example')
        ->call('send')
        ->assertSet('submitted', true);

    expect(ContactMessage::count())->toBe(0);
    Event::assertNotDispatched(ContactFormSubmitted::class);
});

test('a submission sent too quickly is rejected until the minimum fill time has passed', function () {
    Event::fake([ContactFormSubmitted::class]);

    $component = contactForm(secondsOpen: 2)
        ->set('name', 'Jane Doe')
        ->set('email', 'jane@example.com')
        ->set('message', 'Hello there')
        ->call('send')
        ->assertHasErrors('message')
        ->assertSet('submitted', false)
        ->assertSet('message', 'Hello there');

    expect(ContactMessage::count())->toBe(0);
    Event::assertNotDispatched(ContactFormSubmitted::class);

    $this->travel(1)->seconds();

    $component->call('send')->assertHasNoErrors();

    expect(ContactMessage::count())->toBe(1);
});

test('submissions are rate limited', function () {
    RateLimiter::clear('contact-form:127.0.0.1');

    $component = contactForm();

    foreach (range(1, 5) as $attempt) {
        $component
            ->set('name', 'Jane Doe')
            ->set('email', 'jane@example.com')
            ->set('message', "Message {$attempt}")
            ->set('submitted', false)
            ->call('send')
            ->assertHasNoErrors();
    }

    $component
        ->set('name', 'Jane Doe')
        ->set('email', 'jane@example.com')
        ->set('message', 'One too many')
        ->set('submitted', false)
        ->call('send')
        ->assertHasErrors('message');

    expect(ContactMessage::count())->toBe(5);
});
