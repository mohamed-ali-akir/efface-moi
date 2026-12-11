<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\MandateResource;
use App\Models\Beneficiary;
use App\Models\Mandate;
use App\Services\SecurityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mandats d'un usager : téléversement du PDF signé (chiffré au repos), révocation, consultation.
 */
class MandateController extends Controller
{
    public function __construct(private readonly SecurityLog $log) {}

    public function store(Request $request, Beneficiary $beneficiary): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:5120'],
            'signed_on' => ['required', 'date', 'before_or_equal:today'],
            'expires_on' => ['required', 'date', 'after:signed_on'],
        ], [
            'file.mimes' => 'Le mandat doit être un PDF.',
            'file.mimetypes' => 'Le mandat doit être un PDF.',
            'signed_on.before_or_equal' => 'La date de signature ne peut pas être dans le futur.',
            'expires_on.after' => 'La date de fin doit suivre la date de signature.',
        ]);

        $mandate = Mandate::store($beneficiary, $request->file('file'), $data['signed_on'], $data['expires_on']);
        $this->log->record(SecurityLog::MANDATE_UPLOADED, $request->user(), $mandate, ['beneficiary_id' => $beneficiary->id]);

        return (new MandateResource($mandate))->response()->setStatusCode(201);
    }

    public function revoke(Beneficiary $beneficiary, Mandate $mandate): MandateResource
    {
        abort_unless($mandate->beneficiary_id === $beneficiary->id, 404);
        if ($mandate->revoked_at === null) {
            $mandate->forceFill(['revoked_at' => now()])->save();
            $this->log->record(SecurityLog::MANDATE_REVOKED, request()->user(), $mandate, ['beneficiary_id' => $beneficiary->id]);
        }

        return new MandateResource($mandate);
    }

    /** Le PDF déchiffré, pour l'agent qui suit le dossier. */
    public function download(Beneficiary $beneficiary, Mandate $mandate): Response
    {
        abort_unless($mandate->beneficiary_id === $beneficiary->id, 404);
        $this->log->record(SecurityLog::MANDATE_VIEWED, request()->user(), $mandate, ['beneficiary_id' => $beneficiary->id]);

        return response($mandate->contents(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="mandat-'.$mandate->id.'.pdf"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
