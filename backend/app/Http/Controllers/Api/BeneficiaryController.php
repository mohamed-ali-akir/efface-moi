<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BeneficiaryRequest;
use App\Http\Resources\BeneficiaryResource;
use App\Http\Resources\ErasureRequestResource;
use App\Http\Resources\MandateResource;
use App\Models\Beneficiary;
use App\Models\Finding;
use App\Services\SecurityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Dossiers d'usagers (mode structure) : un agent voit et modifie les siens, un admin voit tous (BeneficiaryPolicy).
 */
class BeneficiaryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        // Un admin voit tous les dossiers de l'instance ; un agent, les siens.
        $query = $request->user()->isAdmin() ? Beneficiary::query() : $request->user()->beneficiaries();
        $beneficiaries = $query->with('mandates')->latest('id')->get();

        return BeneficiaryResource::collection($beneficiaries);
    }

    public function store(BeneficiaryRequest $request): JsonResponse
    {
        $beneficiary = $request->user()->beneficiaries()->create($request->validated());

        return (new BeneficiaryResource($beneficiary->load('mandates')))->response()->setStatusCode(201);
    }

    public function show(Beneficiary $beneficiary): BeneficiaryResource
    {
        return new BeneficiaryResource($beneficiary->load('mandates'));
    }

    public function update(BeneficiaryRequest $request, Beneficiary $beneficiary): BeneficiaryResource
    {
        $beneficiary->fill($request->validated());

        // Le mandat a été signé par cette personne : changer son nom le ferait valoir pour quelqu'un d'autre.
        abort_if(
            $beneficiary->isDirty(['first_name', 'last_name']) && $beneficiary->mandates()->whereNull('revoked_at')->exists(),
            409,
            'Le mandat en cours a été signé sous cette identité : révoquez-le avant de changer le nom, puis téléversez le mandat de la personne concernée.',
        );

        $beneficiary->save();

        return new BeneficiaryResource($beneficiary->load('mandates'));
    }

    /**
     * Export des données de l'usager (art. 15 et 20) : identité, mandats (fichier compris),
     * demandes avec leur historique, recherches et leurs résultats.
     */
    public function export(Beneficiary $beneficiary): JsonResponse
    {
        $beneficiary->load(['mandates', 'erasureRequests.organization', 'erasureRequests.events', 'erasureRequests.checks', 'scans']);

        app(SecurityLog::class)->record(SecurityLog::EXPORTED, request()->user(), $beneficiary);
        $findings = Finding::whereIn('scan_id', $beneficiary->scans->pluck('id'))->get();

        return response()->json([
            'exported_at' => now()->toIso8601String(),
            'beneficiary' => [
                'first_name' => $beneficiary->first_name,
                'last_name' => $beneficiary->last_name,
                'email' => $beneficiary->email,
                'postal_address' => $beneficiary->postal_address,
                'phone' => $beneficiary->phone,
                'created_at' => $beneficiary->created_at?->toIso8601String(),
            ],
            'mandates' => $beneficiary->mandates->map(fn ($mandate) => [
                ...(new MandateResource($mandate))->resolve(),
                'file_base64' => base64_encode($mandate->contents()),
            ])->all(),
            'requests' => ErasureRequestResource::collection($beneficiary->erasureRequests)->resolve(),
            'scans' => $beneficiary->scans->map(fn ($scan) => [
                'id' => $scan->id,
                'status' => $scan->status->value,
                'created_at' => $scan->created_at->toIso8601String(),
            ])->all(),
            'findings' => $findings->map(fn ($finding) => [
                'url' => $finding->url,
                'title' => $finding->title,
                'status' => $finding->status->value,
            ])->all(),
        ]);
    }

    /** Effacement du dossier : demandes, historique, recherches, résultats, mandats et fichiers. */
    public function destroy(Beneficiary $beneficiary): Response
    {
        $beneficiary->purge();
        app(SecurityLog::class)->record(SecurityLog::DELETED, request()->user(), $beneficiary);

        return response()->noContent();
    }
}
