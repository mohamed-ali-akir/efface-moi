<?php

namespace App\Http\Requests;

use App\Enums\Channel;
use App\Enums\DataType;
use App\Enums\ProcessingBasis;
use App\Enums\RequestKind;
use App\Models\Beneficiary;
use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreErasureRequestRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        // Lu avant la validation : une valeur qui n'est pas une chaîne (tableau) sera refusée par la règle "kind".
        $input = $this->input('kind', RequestKind::Erasure->value);
        $kind = (is_string($input) ? RequestKind::tryFrom($input) : null) ?? RequestKind::Erasure;

        return [
            'url' => ['required', 'url:https,http', 'max:2048'],
            'organization_id' => ['required', 'integer', 'exists:organizations,id'],
            'kind' => ['sometimes', Rule::enum(RequestKind::class)],
            // Une demande d'accès porte sur toutes les données : cocher des types est alors facultatif.
            'data_types' => $kind->requiresDataTypes() ? ['required', 'array', 'min:1'] : ['sometimes', 'array'],
            'data_types.*' => ['distinct', Rule::enum(DataType::class)],
            // Correction demandée (rectification) ou motif (limitation).
            'details' => $kind->requiresDetails() ? ['required', 'string', 'max:2000'] : ['prohibited'],
            // Questions sur l'origine des données (servent à LegalAdvisor).
            'self_published' => ['boolean'],
            'has_account' => ['boolean'],
            // Base légale déclarée (art. 6.1) : seule à décider des motifs d'effacement proposés.
            'processing_basis' => ['sometimes', Rule::enum(ProcessingBasis::class)],
            'marketing' => ['boolean'],
            // Bloc « vérification d'identité » (art. 12.6) dans la lettre.
            'identity_block' => ['boolean'],
            'channel' => ['nullable', Rule::enum(Channel::class)],
            // Mode structure : la demande est faite au nom d'un usager de l'agent, sous mandat.
            // Sinon, anti-abus : case « je fais cette demande pour mes propres données ».
            ...(config('app.mode') === 'structure'
                ? ['beneficiary_id' => ['required', 'integer', Rule::exists('beneficiaries', 'id')->where('user_id', $this->user()?->id)]]
                : ['beneficiary_id' => ['prohibited'], 'own_data_confirmed' => ['accepted']]),
        ];
    }

    /**
     * Règle qui dépend de plusieurs champs : le canal Gmail exige une adresse e-mail de contact.
     *
     * @return list<\Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (! $this->filled('beneficiary_id') || $validator->errors()->has('beneficiary_id')) {
                    return;
                }
                if (Beneficiary::find($this->integer('beneficiary_id'))?->hasValidMandate() !== true) {
                    $validator->errors()->add('beneficiary_id', 'Aucun mandat en vigueur pour cet usager : téléversez un mandat signé avant de rédiger.');
                }
            },
            function (Validator $validator) {
                if ($this->input('channel') !== Channel::Gmail->value || $validator->errors()->isNotEmpty()) {
                    return;
                }
                $organization = Organization::find($this->input('organization_id'));
                $refusal = $organization === null ? Organization::NO_CONTACT_MESSAGE : $organization->gmailRefusalFor($this->user());
                if ($refusal !== null) {
                    $validator->errors()->add('channel', $refusal);
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'own_data_confirmed.accepted' => 'Vous devez confirmer que la demande concerne vos propres données.',
            'data_types.required' => 'Sélectionnez au moins un type de donnée.',
            'details.required' => 'Précisez la correction demandée ou le motif de la limitation.',
            'details.prohibited' => 'Ce champ ne concerne que la rectification et la limitation.',
        ];
    }
}
