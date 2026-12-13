<?php

use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\SecurityLog;
use Illuminate\Support\Facades\Notification;

it('sonde C8.6 : un changement de rôle par team:admin et une anonymisation par agents:review-inactive sont écrits au journal de sécurité', function () {
    Notification::fake();
    config(['app.mode' => 'structure', 'retention.agents_inactive_months' => 12, 'retention.agents_anonymize_after_days' => 30]);
    User::factory()->admin()->create(['last_login_at' => now()]);
    $promoted = User::factory()->create(['last_login_at' => now(), 'deactivated_at' => now()->subDay()]);
    $idle = User::factory()->create(['last_login_at' => now()->subMonths(13)]);

    $this->artisan('team:admin', ['email' => $promoted->email])->assertSuccessful();
    $this->artisan('agents:review-inactive')->assertSuccessful();
    $this->travel(31)->days();
    $this->artisan('agents:review-inactive')->assertSuccessful();
    expect($promoted->fresh()->isAdmin())->toBeTrue()->and($idle->fresh()->anonymized_at)->not->toBeNull();

    $roleLogged = SecurityEvent::where('type', SecurityLog::ROLE_CHANGED)->where('subject_id', $promoted->id)->exists();
    $anonLogged = SecurityEvent::whereIn('type', [SecurityLog::USER_ANONYMIZED, SecurityLog::USER_DEACTIVATED, SecurityLog::DELETED])->where('subject_id', $idle->id)->exists();
    expect($roleLogged && $anonLogged)->toBeTrue(
        'journal de sécurité : promotion admin '.($roleLogged ? 'tracée' : 'absente').', anonymisation '.($anonLogged ? 'tracée' : 'absente')
        .' (types présents : '.SecurityEvent::pluck('type')->implode(',').')');
});
