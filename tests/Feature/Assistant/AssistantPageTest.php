<?php

use App\Ai\Agents\ParishAssistantAgent;
use App\Enums\PermissionName;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Laravel\Ai\Models\Conversation;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    ParishAssistantAgent::fake(['Glory to God.'])->preventStrayPrompts();
});

function assistantUser(): User
{
    return User::factory()->create()->givePermissionTo(PermissionName::UseAssistant->value);
}

test('only permitted users can open the assistant', function () {
    $this->get(route('admin.assistant'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())->get(route('admin.assistant'))->assertForbidden();

    $this->actingAs(assistantUser())->get(route('admin.assistant'))->assertOk()->assertSee('Parish Assistant');
});

test('a question is answered and saved to the conversation', function () {
    $user = assistantUser();

    Livewire::actingAs($user)->test('pages::assistant')
        ->set('message', 'What is theosis?')
        ->call('ask')
        ->assertSet('pending', 'What is theosis?')
        ->call('respond')
        ->assertHasNoErrors()
        ->assertSet('pending', '')
        ->assertSee(['What is theosis?', 'Glory to God.']);

    ParishAssistantAgent::assertPrompted('What is theosis?');
    expect(Conversation::query()->where('participant_id', $user->id)->count())->toBe(1);
});

test('another user\'s conversation cannot be opened', function () {
    $owner = assistantUser();
    $conversationId = Livewire::actingAs($owner)->test('pages::assistant')
        ->set('message', 'A private question')
        ->call('ask')
        ->call('respond')
        ->get('conversationId');

    Livewire::actingAs(assistantUser())->test('pages::assistant')
        ->assertDontSee('A private question')
        ->call('selectConversation', $conversationId)
        ->assertForbidden();
});

test('sending too quickly keeps the question and explains why', function () {
    config(['assistant.messages_per_minute' => 1]);

    Livewire::actingAs(assistantUser())->test('pages::assistant')
        ->set('message', 'First')
        ->call('ask')
        ->call('respond')
        ->set('message', 'Hello')
        ->call('ask')
        ->call('respond')
        ->assertHasErrors('message')
        ->assertSet('message', 'Hello');

    ParishAssistantAgent::assertNotPrompted('Hello');
});

test('model output cannot inject HTML or remote images', function () {
    ParishAssistantAgent::fake(["<script>alert(1)</script>\n\n![x](https://example.test/track.png) **bold**"]);

    Livewire::actingAs(assistantUser())->test('pages::assistant')
        ->set('message', 'Hi')
        ->call('ask')
        ->call('respond')
        ->assertDontSeeHtml('<script>alert(1)</script>')
        ->assertDontSeeHtml('track.png')
        ->assertSeeHtml('<strong>bold</strong>');
});

test('replies keep formatting and open links in a new tab', function () {
    $html = Livewire::actingAs(assistantUser())->test('pages::assistant')->instance()->renderMarkdown(
        "<u>Priest</u>: Peace be unto all.<br>And to your spirit.\n\n<Choir> sings\n\n[Sheet music](https://example.test/a.pdf) https://example.test/b\n\n<a href=\"javascript:alert(1)\" onclick=\"x()\">bad</a>"
    );

    expect($html)
        ->toContain('<u>Priest</u>', '<br>And', '&lt;Choir&gt; sings')
        ->not->toContain('<a href="javascript', '<Choir>')
        ->and(substr_count($html, 'target="_blank"'))->toBe(2);
});
