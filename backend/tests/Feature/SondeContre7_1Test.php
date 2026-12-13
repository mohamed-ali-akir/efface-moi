<?php

use App\Models\User;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

it('sonde 1 : l\'anonymisation d\'un agent inactif révoque son jeton Gmail chez Google', function () {
    Notification::fake();
    config([
        'app.mode' => 'structure',
        'services.mail_sender' => 'gmail',
        'retention.agents_inactive_months' => 12,
        'retention.agents_anonymize_after_days' => 30,
    ]);
    Http::fake(['https://oauth2.googleapis.com/revoke' => Http::response()]);
    User::factory()->admin()->create(['last_login_at' => now()]);

    $agent = verifiedUserWithGmail(); // jeton 'fake-refresh-token'
    $agent->forceFill(['last_login_at' => now()->subMonths(13)])->save();

    $this->artisan('agents:review-inactive')->assertSuccessful(); // signalement
    $this->travel(31)->days();
    $this->artisan('agents:review-inactive')->assertSuccessful(); // anonymisation

    expect($agent->fresh()->anonymized_at)->not->toBeNull()
        ->and($agent->fresh()->googleAccount)->toBeNull();
    Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://oauth2.googleapis.com/revoke'
        && $r['token'] === 'fake-refresh-token');
});
