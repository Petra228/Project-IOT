<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('allows authenticated users to update account profile and password', function (): void {
    $user = User::factory()->create([
        'password' => Hash::make('old-password'),
    ]);

    $this->get('/account')->assertRedirect('/login');

    $this->actingAs($user)
        ->put('/account', [
            'name' => 'Updated Name',
            'email' => 'updated@aeromonitor.local',
        ])
        ->assertRedirect('/account');

    expect($user->fresh()->name)->toBe('Updated Name')
        ->and($user->fresh()->email)->toBe('updated@aeromonitor.local');

    $this->actingAs($user)
        ->put('/account/password', [
            'current_password' => 'wrong-pass',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])
        ->assertSessionHasErrors('current_password');

    $this->actingAs($user)
        ->put('/account/password', [
            'current_password' => 'old-password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])
        ->assertRedirect('/account/password');

    expect(Hash::check('new-password-123', $user->fresh()->password))->toBeTrue();
});
