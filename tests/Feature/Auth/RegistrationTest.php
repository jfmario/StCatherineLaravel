<?php

test('registration screen is not available', function () {
    $this->get('/register')->assertNotFound();
});

test('registration endpoint is not available', function () {
    $this->post('/register', [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertStatus(404);

    $this->assertGuest();
});

test('login screen has no sign up link', function () {
    $this->get(route('login'))->assertOk()->assertDontSee('Sign up');
});
