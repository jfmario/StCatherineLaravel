<?php

use App\Enums\PermissionName;
use App\Mail\InvitationMail;
use App\Models\Invitation;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Invite User')] class extends Component {
    public string $name = '';
    public string $email = '';

    public function mount(): void
    {
        $this->authorizeInvite();
    }

    public function invite(): void
    {
        $this->authorizeInvite();

        if (config('fortify.lowercase_usernames')) {
            $this->email = Str::lower($this->email);
        }

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
        ]);

        Invitation::where('email', $this->email)->whereNull('accepted_at')->delete();

        $invitation = Invitation::create([
            'name' => $this->name,
            'email' => $this->email,
            'invited_by' => auth()->id(),
            'expires_at' => now()->addDays(7),
        ]);

        Mail::to($invitation->email)->send(new InvitationMail($invitation));

        $this->reset('name', 'email');

        Flux::toast(variant: 'success', text: __('Invitation sent.'));
    }

    private function authorizeInvite(): void
    {
        abort_unless(auth()->user()?->can(PermissionName::InviteUser->value), 403);
    }
};
?>

<section class="w-full max-w-lg">
    <flux:heading size="xl" level="1">{{ __('Invite User') }}</flux:heading>
    <flux:subheading>{{ __('Send an emailed invitation to create an account.') }}</flux:subheading>

    <form wire:submit="invite" class="mt-6 flex flex-col gap-6">
        <flux:input wire:model="name" :label="__('Name')" type="text" required />
        <flux:input wire:model="email" :label="__('Email address')" type="email" required />

        <div>
            <flux:button variant="primary" type="submit" data-test="send-invitation-button">
                {{ __('Send invitation') }}
            </flux:button>
        </div>
    </form>
</section>
