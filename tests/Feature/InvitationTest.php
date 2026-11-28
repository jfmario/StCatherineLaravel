<?php

use App\Enums\PermissionName;
use App\Mail\InvitationMail;
use App\Models\Invitation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

test('users without permission cannot open the invite page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('invitations.create'))
        ->assertForbidden();
});

test('permitted users can send an invitation', function () {
    Mail::fake();
    $user = User::factory()->create()->givePermissionTo(PermissionName::InviteUser->value);

    Livewire::actingAs($user)
        ->test('pages::invite-user')
        ->set('name', 'New Person')
        ->set('email', 'new@example.com')
        ->call('invite')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('invitations', ['email' => 'new@example.com', 'invited_by' => $user->id]);
    Mail::assertSent(InvitationMail::class, fn ($mail) => $mail->hasTo('new@example.com'));
});

test('cannot invite an existing user', function () {
    $user = User::factory()->create()->givePermissionTo(PermissionName::InviteUser->value);
    $existing = User::factory()->create();

    Livewire::actingAs($user)
        ->test('pages::invite-user')
        ->set('name', 'Dup')
        ->set('email', $existing->email)
        ->call('invite')
        ->assertHasErrors('email');
});

test('invitee can accept via signed link and set a password', function () {
    $invitation = Invitation::factory()->create(['email' => 'new@example.com']);

    $this->get($invitation->acceptUrl())->assertOk();

    Livewire::test('pages::accept-invitation', ['invitation' => $invitation])
        ->set('password', 'Sup3r-secret-pass!')
        ->set('password_confirmation', 'Sup3r-secret-pass!')
        ->call('accept')
        ->assertRedirect(route('dashboard'));

    $user = User::where('email', 'new@example.com')->firstOrFail();
    expect($user->hasVerifiedEmail())->toBeTrue()
        ->and($invitation->fresh()->accepted_at)->not->toBeNull();
    $this->assertAuthenticatedAs($user);
});

test('tampered, expired and used invitation links are rejected', function () {
    $invitation = Invitation::factory()->create();
    $this->get(route('invitations.accept', $invitation))->assertForbidden();

    $expired = Invitation::factory()->expired()->create();
    $this->get(URL::temporarySignedRoute('invitations.accept', now()->addDay(), $expired))->assertForbidden();

    $used = Invitation::factory()->accepted()->create();
    $this->get($used->acceptUrl())->assertForbidden();
});

test('sidebar shows invite link only with permission', function () {
    $plain = User::factory()->create();
    $this->actingAs($plain)->get(route('dashboard'))->assertDontSee('Invite User');

    $plain->givePermissionTo(PermissionName::InviteUser->value);
    $this->actingAs($plain->fresh())->get(route('dashboard'))->assertSee('Invite User')->assertDontSee('Manage User Permissions');
});
