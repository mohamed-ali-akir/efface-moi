<?php

use App\Models\User;
use App\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

it('[J2.5] interdit la réinitialisation du mot de passe d\'un agent désactivé', function () {
    Notification::fake();
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);

    $agent = User::factory()->create([
        'email' => 'parti@asso.test',
        'deactivated_at' => now(),
    ]);
    $oldHash = $agent->password;

    // Réponse neutre (anti-énumération), mais aucun jeton créé ni e-mail envoyé.
    fromSpa()->postJson('/api/forgot-password', ['email' => 'parti@asso.test'])->assertOk();

    Notification::assertNotSentTo($agent, ResetPassword::class);
    expect(DB::table('password_reset_tokens')->where('email', 'parti@asso.test')->exists())->toBeFalse();

    // Même avec un jeton créé avant la désactivation, la réinitialisation est refusée.
    $token = Password::broker()->createToken($agent);
    fromSpa()->postJson('/api/reset-password', [
        'token' => $token,
        'email' => 'parti@asso.test',
        'password' => 'nouveau-mot-de-passe-solide-42',
        'password_confirmation' => 'nouveau-mot-de-passe-solide-42',
    ])->assertUnprocessable();

    expect($agent->fresh()->password)->toBe($oldHash)
        ->and(Hash::check('nouveau-mot-de-passe-solide-42', $agent->fresh()->password))->toBeFalse();
});
