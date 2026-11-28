<?php

use App\Concerns\PasswordValidationRules;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::auth')] #[Title('Accept invitation')] class extends Component {
    use PasswordValidationRules;

    public Invitation $invitation;
    public string $password = '';
    public string $password_confirmation = '';

    public function mount(Invitation $invitation): void
    {
        abort_unless($invitation->isPending(), 403);
        abort_if(User::where('email', $invitation->email)->exists(), 403);

        $this->invitation = $invitation;
    }

    public function accept(): void
    {
        abort_unless($this->invitation->fresh()->isPending(), 403);

        $this->validate(['password' => $this->passwordRules()]);

        $user = DB::transaction(function (): User {
            $user = User::create([
                'name' => $this->invitation->name,
                'email' => $this->invitation->email,
                'password' => $this->password,
            ]);
            $user->markEmailAsVerified();

            $this->invitation->update(['accepted_at' => now()]);

            return $user;
        });

        Auth::login($user);

        $this->redirectRoute('dashboard', navigate: true);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-auth-header :title="__('Accept your invitation')" :description="__('Choose a password for :email', ['email' => $invitation->email])" />

    <form wire:submit="accept" class="flex flex-col gap-6">
        <flux:input wire:model="password" :label="__('Password')" type="password" required autocomplete="new-password" viewable />
        <flux:input wire:model="password_confirmation" :label="__('Confirm password')" type="password" required autocomplete="new-password" viewable />

        <flux:button variant="primary" type="submit" class="w-full" data-test="accept-invitation-button">
            {{ __('Create account') }}
        </flux:button>
    </form>
</div>
