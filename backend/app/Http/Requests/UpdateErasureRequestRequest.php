<?php

namespace App\Http\Requests;

use App\Enums\Channel;
use App\Enums\DataType;
use App\Enums\LegalGround;
use App\Enums\ProcessingBasis;
use App\Enums\RequestKind;
use App\Models\ErasureRequest;
use App\Services\LegalAdvisor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use LogicException;

/**
 * Modification d'un brouillon. "sometimes" : on ne valide un champ que s'il est envoyé.
 * Les règles dépendent du droit exercé par la demande (le type ne se modifie pas après création).
 */
class UpdateErasureRequestRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $kind = $this->erasureRequest()->kind;

        return [
            'subject' => ['sometimes', 'required', 'string', 'max:255'],
            'body' => ['sometimes', 'required', 'string', 'max:20000'],
            'data_types' => $kind->requiresDataTypes() ? ['sometimes', 'required', 'array', 'min:1'] : ['sometimes', 'array'],
            'data_types.*' => ['distinct', Rule::enum(DataType::class)],
            // Les motifs de l'art. 17 n'ont de sens que pour un effacement.
            'legal_grounds' => $kind === RequestKind::Erasure ? ['sometimes', 'required', 'array', 'min:1'] : ['prohibited'],
            'legal_grounds.*' => ['distinct', Rule::enum(LegalGround::class)],
            'processing_basis' => ['sometimes', Rule::enum(ProcessingBasis::class)],
            'marketing' => ['sometimes', 'boolean'],
            'identity_block' => ['sometimes', 'boolean'],
            'details' => $kind->requiresDetails() ? ['sometimes', 'required', 'string', 'max:2000'] : ['prohibited'],
            'channel' => ['sometimes', 'required', Rule::enum(Channel::class)],
            // true : réécrit la lettre à partir des données et fondements (écrase le texte modifié).
            'regenerate_letter' => ['sometimes', 'boolean'],
        ];
    }

    /** @return list<\Closure> */
    public function after(): array
    {
        return [
            // Un motif n'est accepté que si la base légale déclarée le permet (art. 17.1.b, 21.1, 21.2).
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty() || ! is_array($this->input('legal_grounds'))) {
                    return;
                }
                $request = $this->erasureRequest();
                $basis = ProcessingBasis::tryFrom((string) $this->input('processing_basis')) ?? $request->processing_basis;
                $marketing = $this->has('marketing') ? $this->boolean('marketing') : $request->marketing;
                $grounds = array_map(fn ($g) => LegalGround::from($g), $this->input('legal_grounds'));
                $refused = app(LegalAdvisor::class)->incompatibleGrounds($grounds, $basis, $marketing);
                if ($refused !== []) {
                    $validator->errors()->add('legal_grounds', 'Motif incompatible avec la base légale déclarée : '
                        .implode(', ', array_map(fn (LegalGround $g) => $g->article(), $refused)).'.');
                }
            },
            function (Validator $validator) {
                if ($this->input('channel') !== Channel::Gmail->value) {
                    return;
                }
                $refusal = $this->erasureRequest()->organization->gmailRefusalFor($this->user());
                if ($refusal !== null) {
                    $validator->errors()->add('channel', $refusal);
                }
            },
        ];
    }

    public function erasureRequest(): ErasureRequest
    {
        $request = $this->route('erasureRequest');

        return $request instanceof ErasureRequest ? $request : throw new LogicException('Route sans demande.');
    }
}
