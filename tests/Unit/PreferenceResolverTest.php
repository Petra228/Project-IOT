<?php

use App\Models\AppSetting;
use App\Models\User;
use App\Services\PreferenceResolver;

it('resolves household defaults for guests and user preferences for authenticated users', function (): void {
    $appSetting = AppSetting::current();
    $appSetting->update([
        'location_name' => 'Villa Bandung',
        'date_format' => 'YYYY-MM-DD',
        'timezone' => 'Asia/Makassar',
        'temperature_unit' => 'c',
    ]);

    $resolver = app(PreferenceResolver::class);

    $guestPrefs = $resolver->resolve(null);
    expect($guestPrefs)->toBe([
        'location_name' => 'Villa Bandung',
        'date_format' => 'YYYY-MM-DD',
        'timezone' => 'Asia/Makassar',
        'temperature_unit' => 'c',
        'email_alerts' => false,
    ]);

    $user = User::factory()->create([
        'date_format' => 'MM/DD/YYYY',
        'timezone' => 'Asia/Jayapura',
        'temperature_unit' => 'f',
        'email_alerts' => true,
    ]);

    $userPrefs = $resolver->resolve($user);
    expect($userPrefs)->toBe([
        'location_name' => 'Villa Bandung',
        'date_format' => 'MM/DD/YYYY',
        'timezone' => 'Asia/Jayapura',
        'temperature_unit' => 'f',
        'email_alerts' => true,
    ]);
});
