<?php

use App\Models\User;
use Illuminate\Support\Facades\Notification;

it('n\'anonymise jamais silencieusement un compte en mode particulier ou sans administrateur opérationnel', function () {
    Notification::fake();
    $this->travelTo(now()->setDate(2026, 12, 12)->setTime(9, 0));
    config([
        'app.mode' => 'particulier',
        'retention.agents_inactive_months' => 12,
        'retention.agents_anonymize_after_days' => 30,
    ]);

    $user = User::factory()->create([
        'name' => 'Alice Particulier',
        'email' => 'alice@exemple.test',
        'last_login_at' => now()->subMonths(13),
    ]);

    $this->artisan('agents:review-inactive')->assertSuccessful();
    $this->travel(31)->days();
    $this->artisan('agents:review-inactive')->assertSuccessful();

    $fresh = $user->fresh();
    expect($fresh->anonymized_at)->toBeNull('Un compte ne doit pas être anonymisé sans qu\'un administrateur ait été alerté.')
        ->and($fresh->email)->toBe('alice@exemple.test')
        ->and($fresh->isActive())->toBeTrue();
});
