<?php

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

it('redirects guests to login when public_read is false', function (): void {
    config()->set('aeromonitor.public_read', false);

    $this->get('/dashboard')->assertRedirect('/login');
    $this->get('/history')->assertRedirect('/login');
    $this->get('/alerts')->assertRedirect('/login');
    $this->get('/devices')->assertRedirect('/login');
    $this->get('/settings')->assertRedirect('/login');
});

it('returns 404 on register when registration is disabled', function (): void {
    config()->set('aeromonitor.registration_enabled', false);

    $this->get('/register')->assertNotFound();
    $this->post('/register', [
        'name' => 'Test',
        'email' => 'test@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertNotFound();
});

it('throttles login after 5 failed attempts and validates safe redirect_to', function (): void {
    $user = User::factory()->create(['email' => 'member@aeromonitor.local']);
    $key = 'member@aeromonitor.local|127.0.0.1';
    RateLimiter::clear($key);

    for ($i = 0; $i < 5; $i++) {
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
            'from_modal' => '1',
        ])->assertRedirect()->assertSessionHas('open_login', true);
    }

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertSessionHasErrors('email');

    RateLimiter::clear($key);

    // Unsafe external redirect_to should be ignored
    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
        'redirect_to' => 'https://evil.example/phish',
    ])->assertRedirect('/dashboard');

    $this->post('/logout');

    // Safe relative redirect_to should be honoured
    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
        'redirect_to' => '/alerts?status=active',
    ])->assertRedirect('/alerts?status=active');
});
