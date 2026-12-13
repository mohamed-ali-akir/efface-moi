<?php

use App\Enums\UserRole;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

it('sonde 2 : après anonymisation, l\'adresse de l\'agent ne subsiste ni dans les invitations ni dans les jetons de réinitialisation', function () {
    Notification::fake();
    config([
        'app.mode' => 'structure',
        'retention.agents_inactive_months' => 12,
        'retention.agents_anonymize_after_days' => 30,
    ]);
    $admin = User::factory()->admin()->create(['last_login_at' => now()]);

    [$invitation] = Invitation::issue('camille.agent@exemple.test', UserRole::Agent, $admin);
    $invitation->forceFill(['accepted_at' => now()->subMonths(14)])->save();
    $agent = User::factory()->create([
        'email' => 'camille.agent@exemple.test',
        'last_login_at' => now()->subMonths(13),
    ]);
    DB::table('password_reset_tokens')->insert([
        'email' => 'camille.agent@exemple.test',
        'token' => Hash::make('jeton'),
        'created_at' => now(),
    ]);

    $this->artisan('agents:review-inactive')->assertSuccessful();
    $this->travel(31)->days();
    $this->artisan('agents:review-inactive')->assertSuccessful();

    expect($agent->fresh()->anonymized_at)->not->toBeNull()
        ->and(Invitation::all()->contains(fn (Invitation $i) => $i->email === 'camille.agent@exemple.test'))->toBeFalse()
        ->and(DB::table('password_reset_tokens')->where('email', 'camille.agent@exemple.test')->exists())->toBeFalse();
});
