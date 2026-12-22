<?php

use App\Enums\PhoneContactPreference;
use App\Events\ContactFormSubmitted;
use App\Models\ContactMessage;
use Flux\Flux;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.site')] #[Title('Contact')] class extends Component {
    /** Submissions made sooner than this after the page loads are assumed to be automated. */
    private const MINIMUM_FILL_SECONDS = 3;

    public string $name = '';
    public string $email = '';
    public string $phone = '';
    public ?string $phone_contact_preference = null;
    public string $message = '';

    /** Honeypot: real visitors never see or fill this field. */
    public string $website = '';

    public bool $submitted = false;

    #[Locked]
    public int $formLoadedAt = 0;

    public function mount(): void
    {
        $this->formLoadedAt = now()->getTimestamp();
    }

    public function send(): void
    {
        $throttleKey = 'contact-form:'.request()->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $this->addError('message', __('Too many messages sent. Please try again in a few minutes.'));

            return;
        }

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'max:255', 'required_without:phone'],
            'phone' => ['nullable', 'string', 'max:50', 'required_without:email'],
            'phone_contact_preference' => ['nullable', 'required_with:phone', Rule::enum(PhoneContactPreference::class)],
            'message' => ['required', 'string', 'max:5000'],
        ], [
            'email.required_without' => __('Please provide an email address or a phone number.'),
            'phone.required_without' => __('Please provide an email address or a phone number.'),
            'phone_contact_preference.required_with' => __('Please tell us whether to call or text you.'),
        ]);

        RateLimiter::hit($throttleKey, 60);

        if ($this->website !== '') {
            $this->finish();

            return;
        }

        if (now()->getTimestamp() - $this->formLoadedAt < self::MINIMUM_FILL_SECONDS) {
            $this->addError('message', __('That was quick! Please wait a few seconds and send your message again.'));

            return;
        }

        $hasPhone = filled($validated['phone']);

        $contactMessage = ContactMessage::create([
            'name' => $validated['name'],
            'email' => filled($validated['email']) ? $validated['email'] : null,
            'phone' => $hasPhone ? $validated['phone'] : null,
            'phone_contact_preference' => $hasPhone ? $validated['phone_contact_preference'] : null,
            'message' => $validated['message'],
        ]);

        ContactFormSubmitted::dispatch($contactMessage);

        $this->finish();
    }

    private function finish(): void
    {
        $this->reset('name', 'email', 'phone', 'phone_contact_preference', 'message', 'website');

        $this->submitted = true;

        Flux::toast(variant: 'success', text: __('Thank you! Your message has been sent.'));
    }
};
?>

<div>
    <flux:container class="py-10">
        <div class="mx-auto max-w-3xl space-y-6">
            <div class="space-y-2">
                <flux:heading size="2xl" level="1">{{ __('Contact us') }}</flux:heading>
                <flux:text class="text-lg">
                    {{ __("We'd love to hear from you! Whether you have questions about our services, want to learn more about Orthodox Christianity, or need information about upcoming events, please don't hesitate to reach out.") }}
                </flux:text>
            </div>

            @if ($submitted)
                <flux:callout variant="success" icon="check-circle" data-test="contact-success">
                    <flux:callout.heading>{{ __('Message sent') }}</flux:callout.heading>
                    <flux:callout.text>{{ __('Thank you for reaching out. Church leadership will get back in touch with you.') }}</flux:callout.text>
                </flux:callout>
            @else
                <form wire:submit="send" class="flex flex-col gap-6">
                    <flux:text>{{ __('Note: Please provide either an email address or phone number so we can get back to you.') }}</flux:text>

                    <flux:input wire:model="name" :label="__('Name')" type="text" required />
                    <flux:input wire:model="email" :label="__('Email')" type="email" />
                    <flux:input wire:model="phone" :label="__('Phone')" type="tel" />

                    <div x-show="$wire.phone.trim() !== ''" x-cloak>
                        <flux:radio.group wire:model="phone_contact_preference" :label="__('Phone contact preference')" variant="segmented">
                            @foreach (PhoneContactPreference::cases() as $preference)
                                <flux:radio :value="$preference->value" :label="$preference->label()" />
                            @endforeach
                        </flux:radio.group>
                    </div>

                    <flux:textarea wire:model="message" :label="__('Message')" rows="6" required />

                    <div class="hidden" aria-hidden="true">
                        <label>
                            {{ __('Leave this field empty') }}
                            <input type="text" wire:model="website" tabindex="-1" autocomplete="off">
                        </label>
                    </div>

                    <flux:text size="sm">{{ __('Your message will be sent to church leadership, and they will get back in touch with you.') }}</flux:text>

                    <div>
                        <flux:button variant="primary" type="submit" data-test="send-contact-message-button">
                            {{ __('Send Message') }}
                        </flux:button>
                    </div>
                </form>
            @endif
        </div>
    </flux:container>
</div>
