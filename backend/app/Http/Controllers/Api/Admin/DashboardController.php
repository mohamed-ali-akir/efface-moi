<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\Mandate;
use App\Models\Organization;
use App\Models\User;
use App\Services\SecurityLog;
use App\Support\CsvCell;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tableau de bord de la structure (admins) : charge par agent, délais dépassés, mandats qui expirent, contacts à
 * revérifier ; export CSV de l'activité pour le rapport annuel. Aucune donnée personnelle d'usager : les dossiers
 * n'apparaissent que par leur identifiant. Le nombre de requêtes SQL ne dépend pas du nombre de dossiers.
 */
class DashboardController extends Controller
{
    /** Mandats signalés quand ils expirent dans ce nombre de jours. */
    public const EXPIRING_DAYS = 30;

    public function show(): JsonResponse
    {
        $open = [RequestStatus::Sent, RequestStatus::Extended, RequestStatus::Overdue, RequestStatus::Complaint];

        $beneficiaries = Beneficiary::query()->selectRaw('user_id, count(*) as total')->groupBy('user_id')->pluck('total', 'user_id');
        $requests = ErasureRequest::query()
            ->selectRaw('user_id, status, count(*) as total')
            ->groupBy('user_id', 'status')
            ->get();

        $agents = User::query()->orderBy('id')->get(['id', 'name', 'role', 'deactivated_at'])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->map(function (User $u) use ($beneficiaries, $requests, $open) {
            $mine = $requests->where('user_id', $u->id);

            return [
                'id' => $u->id,
                'name' => $u->name,
                'role' => $u->role->value,
                'active' => $u->isActive(),
                'beneficiaries' => (int) ($beneficiaries[$u->id] ?? 0),
                'open_requests' => (int) $mine->whereIn('status', $open)->sum('total'),
                'overdue_requests' => (int) $mine->where('status', RequestStatus::Overdue)->sum('total'),
            ];
        })->values();

        $overdue = ErasureRequest::query()
            ->where('status', RequestStatus::Overdue)
            ->with('organization:id,name')
            ->orderBy('due_at')
            ->get(['id', 'user_id', 'beneficiary_id', 'organization_id', 'due_at'])
            ->map(fn (ErasureRequest $r) => [
                'request_id' => $r->id,
                'beneficiary_id' => $r->beneficiary_id,
                'agent_id' => $r->user_id,
                'organization' => $r->organization->name,
                'due_at' => $r->due_at?->toIso8601String(),
            ])->values();

        $limit = now()->addDays(self::EXPIRING_DAYS)->toDateString();
        $expiring = Mandate::query()->valid()->whereDate('expires_on', '<=', $limit)
            ->join('beneficiaries', 'beneficiaries.id', '=', 'mandates.beneficiary_id')
            ->orderBy('expires_on')
            ->get(['mandates.id', 'mandates.beneficiary_id', 'beneficiaries.user_id as agent_id', 'mandates.expires_on'])
            ->map(fn (Mandate $m) => [
                'mandate_id' => $m->id,
                'beneficiary_id' => $m->beneficiary_id,
                'agent_id' => (int) $m->getAttribute('agent_id'),
                'expires_on' => $m->expires_on->toDateString(),
            ])->values();

        $reverify = Organization::query()
            ->where('verified_at', '<', now()->subMonths(Organization::reverifyAfterMonths()))
            ->orderBy('verified_at')
            ->get(['id', 'name', 'verified_at'])
            ->map(fn (Organization $o) => ['id' => $o->id, 'name' => $o->name, 'verified_at' => $o->verified_at?->toDateString()])
            ->values();

        return response()->json([
            'agents' => $agents,
            'overdue' => $overdue,
            'expiring_mandates' => $expiring,
            'contacts_to_reverify' => $reverify,
            'expiring_days' => self::EXPIRING_DAYS,
        ]);
    }

    /** Une ligne par demande, sans donnée d'usager : identifiants, type, statut, dates. */
    public function activity(): StreamedResponse
    {
        app(SecurityLog::class)->record(SecurityLog::EXPORTED, request()->user(), null, ['export' => 'activity_csv']);

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            assert($out !== false);
            fputcsv($out, ['demande', 'dossier', 'agent', 'organisme', 'type', 'canal', 'statut', 'creee_le', 'envoyee_le', 'echeance', 'modifiee_le'], ';', '"', '');
            DB::table('erasure_requests')
                ->leftJoin('organizations', 'organizations.id', '=', 'erasure_requests.organization_id')
                ->orderBy('erasure_requests.id')
                ->select(['erasure_requests.id', 'beneficiary_id', 'user_id', 'organizations.name as organization', 'kind', 'channel', 'status',
                    'erasure_requests.created_at', 'sent_at', 'due_at', 'erasure_requests.updated_at'])
                ->chunkById(500, function ($rows) use ($out) {
                    foreach ($rows as $r) {
                        fputcsv($out, CsvCell::row([$r->id, $r->beneficiary_id, $r->user_id, $r->organization, $r->kind, $r->channel, $r->status,
                            $r->created_at, $r->sent_at, $r->due_at, $r->updated_at]), ';', '"', '');
                    }
                }, 'erasure_requests.id', 'id');
            fclose($out);
        }, 'activite-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
