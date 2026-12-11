<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrganizationResource;
use App\Models\Organization;
use App\Services\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Annuaire modéré, pour les admins : seul un admin valide le contact d'un organisme (e-mail ou formulaire
 * DPO, page officielle où il a été relevé, date de vérification). Un contact saisi par un agent reste
 * « en attente » : masqué aux autres agents et jamais utilisé pour un envoi automatique.
 */
class OrganizationModerationController extends Controller
{
    public function __construct(private readonly SecurityLog $log) {}

    /** ?status=pending (contacts saisis non vérifiés), to_reverify (vérifiés il y a trop longtemps), verified. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $status = (string) ($request->validate(['status' => ['nullable', Rule::in(['pending', 'to_reverify', 'verified'])]])['status'] ?? 'pending');

        $query = Organization::query()->orderBy('name');
        if ($status === 'pending') {
            $query->whereNull('verified_at')
                ->where(fn (Builder $q) => $q->whereNotNull('privacy_email')->orWhereNotNull('privacy_form_url'));
        } elseif ($status === 'to_reverify') {
            $query->where('verified_at', '<', now()->subMonths(Organization::reverifyAfterMonths()));
        } else {
            $query->whereNotNull('verified_at');
        }

        return OrganizationResource::collection($query->limit(200)->get());
    }

    /** Valide (ou revérifie) le contact : l'admin le corrige au besoin et cite sa source. */
    public function verify(Request $request, Organization $organization): OrganizationResource
    {
        $data = $request->validate([
            'privacy_email' => ['nullable', 'email', 'max:255', 'required_without:privacy_form_url'],
            'privacy_form_url' => ['nullable', 'url:https,http', 'max:2048', 'required_without:privacy_email'],
            'dpo_name' => ['nullable', 'string', 'max:255'],
            'contact_source_url' => ['required', 'url:https,http', 'max:2048'],
        ]);

        // Le contact validé remplace entièrement celui en attente : un champ absent de la validation est effacé
        // (sinon l'e-mail saisi par l'agent, jamais contrôlé, deviendrait « vérifié » avec le formulaire).
        $organization->forceFill([
            'privacy_email' => $data['privacy_email'] ?? null,
            'privacy_form_url' => $data['privacy_form_url'] ?? null,
            'dpo_name' => $data['dpo_name'] ?? null,
            'contact_source_url' => $data['contact_source_url'],
            'verified_at' => now(),
            'verified_by' => $request->user()->id,
        ])->save();
        $this->log->record(SecurityLog::CONTACT_VERIFIED, $request->user(), $organization);

        return new OrganizationResource($organization);
    }

    /** Refuse un contact en attente : il est effacé, l'organisme reste (envoi manuel seulement). */
    public function reject(Request $request, Organization $organization): OrganizationResource
    {
        abort_if($organization->isVerified(), 409, 'Ce contact est déjà vérifié : corrigez-le plutôt.');

        $organization->forceFill(['privacy_email' => null, 'privacy_form_url' => null, 'dpo_name' => null, 'contact_source_url' => null])->save();
        $this->log->record(SecurityLog::CONTACT_REJECTED, $request->user(), $organization);

        return new OrganizationResource($organization);
    }
}
