<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\TeamMemberResource;
use App\Models\Invitation;
use App\Models\User;
use App\Notifications\InvitationSent;
use App\Services\SecurityLog;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Administration de l'équipe (routes /api/admin, middleware role:admin).
 * Règle constante : il reste toujours au moins un admin actif.
 */
class TeamController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return TeamMemberResource::collection(User::query()->orderBy('id')->get());
    }

    public function invite(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', function (string $attribute, mixed $value, Closure $fail) {
                if (User::where('email', $value)->exists()) {
                    $fail('Un compte existe déjà pour cette adresse.');
                }
            }],
            'role' => ['required', Rule::enum(UserRole::class)],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        [$invitation, $token] = Invitation::issue($data['email'], UserRole::from($data['role']), $admin);
        Notification::route('mail', $data['email'])->notify(new InvitationSent($invitation, url('/invitations/'.$token)));
        app(SecurityLog::class)->record(SecurityLog::INVITATION_SENT, $request->user(), $invitation, ['role' => $invitation->role->value]);

        // Le jeton n'est pas renvoyé : seul le destinataire de l'e-mail peut accepter.
        return response()->json([
            'id' => $invitation->id,
            'role' => $invitation->role,
            'expires_at' => $invitation->expires_at->toIso8601String(),
        ], 201);
    }

    public function update(Request $request, User $user): TeamMemberResource
    {
        $role = UserRole::from($request->validate(['role' => ['required', Rule::enum(UserRole::class)]])['role']);
        abort_if($user->anonymized_at !== null, 409, 'Ce compte a été anonymisé : son rôle ne peut plus changer.');

        $this->keepingAnActiveAdmin($user, function (User $locked) use ($role) {
            if ($role !== UserRole::Admin) {
                $this->ensureAnotherActiveAdmin($locked);
            }
            $locked->forceFill(['role' => $role])->save();
        });

        app(SecurityLog::class)->record(SecurityLog::ROLE_CHANGED, $request->user(), $user, ['role' => $role->value]);

        return new TeamMemberResource($user->fresh());
    }

    public function deactivate(User $user): TeamMemberResource
    {
        $this->keepingAnActiveAdmin($user, function (User $locked) {
            if ($locked->isAdmin()) {
                $this->ensureAnotherActiveAdmin($locked);
            }
            $locked->forceFill(['deactivated_at' => $locked->deactivated_at ?? now()])->save();
        });

        app(SecurityLog::class)->record(SecurityLog::USER_DEACTIVATED, request()->user(), $user);

        return new TeamMemberResource($user->fresh());
    }

    public function reactivate(User $user): TeamMemberResource
    {
        abort_if($user->anonymized_at !== null, 409, 'Ce compte a été anonymisé : il ne peut plus être réactivé.');
        // last_login_at remis à aujourd'hui : sinon agents:review-inactive le signalerait de nouveau dès le lendemain.
        $user->forceFill(['deactivated_at' => null, 'inactivity_notified_at' => null, 'last_login_at' => now()])->save();
        app(SecurityLog::class)->record(SecurityLog::USER_REACTIVATED, request()->user(), $user);

        return new TeamMemberResource($user->fresh());
    }

    /**
     * Verrouille les admins pendant le changement : deux admins qui se rétrogradent en même temps
     * ne peuvent pas laisser l'instance sans admin.
     *
     * @param  Closure(User): void  $change
     */
    private function keepingAnActiveAdmin(User $user, Closure $change): void
    {
        DB::transaction(function () use ($user, $change) {
            User::where('role', UserRole::Admin)->lockForUpdate()->get();
            $change(User::lockForUpdate()->findOrFail($user->id));
        });
    }

    private function ensureAnotherActiveAdmin(User $user): void
    {
        $others = User::operationalAdmins()->whereKeyNot($user->id)->count();

        if ($others === 0) {
            throw ValidationException::withMessages(['role' => 'L\'instance doit garder au moins un administrateur actif.']);
        }
    }
}
