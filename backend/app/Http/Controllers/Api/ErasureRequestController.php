<?php

namespace App\Http\Controllers\Api;

use App\Actions\CreateDraftRequest;
use App\Actions\DraftInput;
use App\Enums\Channel;
use App\Enums\DataType;
use App\Enums\ProcessingBasis;
use App\Enums\RequestKind;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreErasureRequestRequest;
use App\Http\Requests\UpdateErasureRequestRequest;
use App\Http\Resources\ErasureRequestResource;
use App\Models\Beneficiary;
use App\Models\ErasureRequest;
use App\Models\Organization;
use App\Services\LegalAdvisor;
use App\Services\LetterGenerator;
use App\Services\Letters\LetterData;
use App\Services\SecurityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ErasureRequestController extends Controller
{
    public const PER_PAGE = 25;

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', Rule::enum(RequestStatus::class)]]);

        // On part de $request->user()->erasureRequests() : impossible de lister celles des autres.
        // Pages de 25 ({ data, links, meta }) : la liste ne grossit pas sans limite avec le nombre de demandes.
        $requests = $request->user()->erasureRequests()
            ->with('organization')
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->latest()
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return ErasureRequestResource::collection($requests);
    }

    /**
     * Crée un brouillon : fondements suggérés, lettre générée (voir CreateDraftRequest).
     */
    public function store(StoreErasureRequestRequest $request, CreateDraftRequest $createDraft): JsonResponse
    {
        $data = $request->validated();
        $kind = RequestKind::from($data['kind'] ?? RequestKind::Erasure->value);

        $erasureRequest = $createDraft->handle(
            $request->user(),
            Organization::findOrFail($data['organization_id']),
            new DraftInput(
                url: $data['url'],
                kind: $kind,
                dataTypes: array_map(fn (string $t) => DataType::from($t), $data['data_types'] ?? []),
                details: $kind->requiresDetails() ? $data['details'] : null,
                selfPublished: $request->boolean('self_published'),
                hasAccount: $request->boolean('has_account'),
                channel: isset($data['channel']) ? Channel::from($data['channel']) : null,
                processingBasis: ProcessingBasis::from($data['processing_basis'] ?? ProcessingBasis::Unknown->value),
                marketing: $request->boolean('marketing'),
                identityBlock: $request->boolean('identity_block'),
                // On garde la trace de la case « mes propres données », ou du mandat de l'usager.
                context: isset($data['beneficiary_id']) ? ['on_behalf' => true] : ['own_data_confirmed' => true],
                beneficiary: isset($data['beneficiary_id']) ? Beneficiary::findOrFail($data['beneficiary_id']) : null,
            ),
        );

        return (new ErasureRequestResource($erasureRequest->load(ErasureRequest::DETAIL_RELATIONS)))
            ->response()
            ->setStatusCode(201);
    }

    public function show(ErasureRequest $erasureRequest): ErasureRequestResource
    {
        return new ErasureRequestResource($erasureRequest->load(ErasureRequest::DETAIL_RELATIONS));
    }

    /**
     * Modifier un brouillon (texte, données, fondements, canal).
     */
    public function update(UpdateErasureRequestRequest $request, ErasureRequest $erasureRequest, LetterGenerator $letters, LegalAdvisor $advisor): ErasureRequestResource
    {
        abort_unless($erasureRequest->isDraft(), 409, 'Seul un brouillon peut être modifié.');
        // Au nom d'un usager, la lettre n'est réécrite que sous mandat en vigueur (sinon elle perdrait la mention du mandat).
        abort_if(
            $request->boolean('regenerate_letter') && $erasureRequest->beneficiary !== null && ! $erasureRequest->beneficiary->hasValidMandate(),
            409,
            'Aucun mandat en vigueur pour cet usager : la lettre ne peut pas être régénérée.',
        );

        $erasureRequest->fill($request->safe()->except('regenerate_letter'));

        // Base légale ou prospection changée sans motifs fournis : les motifs suivent la nouvelle base,
        // sinon un retrait du consentement ou une opposition devenus faux resteraient dans la lettre.
        if ($erasureRequest->isDirty(['processing_basis', 'marketing']) && ! $request->has('legal_grounds')) {
            $erasureRequest->legal_grounds = collect($advisor->advise(
                $erasureRequest->organization,
                $erasureRequest->kind,
                $erasureRequest->processing_basis,
                $erasureRequest->marketing,
            )->legalGrounds);
        }

        // Les motifs sont écrits dans la lettre : les changer sans la régénérer laisserait un texte faux.
        if ($erasureRequest->isDirty(['processing_basis', 'marketing', 'legal_grounds']) && ! $request->boolean('regenerate_letter')) {
            throw ValidationException::withMessages([
                'regenerate_letter' => 'Changer la base légale, la prospection ou les motifs impose de régénérer la lettre.',
            ]);
        }

        if ($request->boolean('regenerate_letter')) {
            $letter = $letters->initial(LetterData::fromRequest($erasureRequest, null, $request->user()));
            $erasureRequest->subject = $letter->subject;
            $erasureRequest->body = $letter->body;
        }

        $erasureRequest->save();

        return new ErasureRequestResource($erasureRequest->load(ErasureRequest::DETAIL_RELATIONS));
    }

    public function destroy(ErasureRequest $erasureRequest): Response
    {
        // L'historique part avec (clé étrangère en cascade).
        $erasureRequest->delete();
        app(SecurityLog::class)->record(SecurityLog::DELETED, request()->user(), $erasureRequest);

        return response()->noContent();
    }
}
