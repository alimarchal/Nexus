<?php

use App\Models\User;

/*
 * Issue #288: the avatar of a user without a photo is drawn locally (their initials), not fetched from an outside
 * service, so it shows on a bank network that blocks the internet and no name leaves the bank.
 */
test('a user without a photo gets a local initials avatar', function (): void {
    $user = User::factory()->make(['name' => 'Branch Manager Muzaffarabad', 'profile_photo_path' => null]);

    $url = $user->profile_photo_url;

    expect($url)->toStartWith('data:image/svg+xml')->not->toContain('ui-avatars');
    expect(base64_decode(substr($url, strpos($url, ',') + 1)))->toContain('>BM<');
});

test('initials of a one-word name, and markup in a name is escaped', function (): void {
    $plain = User::factory()->make(['name' => 'Admin', 'profile_photo_path' => null])->profile_photo_url;
    $tricky = User::factory()->make(['name' => '<b> & co', 'profile_photo_path' => null])->profile_photo_url;

    expect(base64_decode(substr($plain, strpos($plain, ',') + 1)))->toContain('>A<')
        ->and(base64_decode(substr($tricky, strpos($tricky, ',') + 1)))->not->toContain('<b>');
});
