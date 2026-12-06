<?php

use App\Models\User;

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get('/profile');

    $response->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/profile', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'current_password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $user->refresh();

    $this->assertSame('Test User', $user->name);
    $this->assertSame('test@example.com', $user->email);
    $this->assertNull($user->email_verified_at);
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/profile', [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $this->assertNotNull($user->refresh()->email_verified_at);
});

test('changer d\'adresse e-mail exige le mot de passe actuel (audit sécurité)', function () {
    $user = User::factory()->create(['email' => 'ancien@example.com']);

    $this->actingAs($user)->from('/profile')->patch('/profile', [
        'name' => 'Test User',
        'email' => 'pirate@example.com',
    ])->assertSessionHasErrors('current_password');

    $this->actingAs($user)->from('/profile')->patch('/profile', [
        'name' => 'Test User',
        'email' => 'pirate@example.com',
        'current_password' => 'mauvais-mot-de-passe',
    ])->assertSessionHasErrors('current_password');

    expect($user->fresh()->email)->toBe('ancien@example.com');
});

test('un compte ne peut plus se supprimer lui-même (audit sécurité)', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->delete('/profile', ['password' => 'password'])
        ->assertStatus(405);

    expect($user->fresh())->not->toBeNull();
});
