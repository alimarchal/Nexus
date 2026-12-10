<?php

use App\Models\User;

test('login screen can be rendered', function () {
    $response = $this->get('/login');

    $response->assertStatus(200);
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create();

    $response = $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('users cannot authenticate with invalid password', function () {
    $user = User::factory()->create();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('suspended users cannot sign in, even with the right password', function () {
    $user = User::factory()->suspended()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => 'Your account has been suspended. Please contact your system administrator for assistance.']);

    $this->assertGuest();
});

test('a wrong password for a suspended user gets the normal error, not the suspended one', function () {
    $user = User::factory()->suspended()->create();

    $response = $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);

    $this->assertGuest();
    expect(session('errors')->first('email'))->not->toContain('suspended');
});

test('a user suspended while signed in is signed out on the next page', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $user->forceFill(['is_active' => 'No'])->save();

    $this->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => 'Your account has been suspended. Please contact your system administrator for assistance.']);

    $this->assertGuest('web');
});
