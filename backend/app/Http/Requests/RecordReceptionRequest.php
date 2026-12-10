<?php

namespace App\Http\Requests;

use App\Models\ErasureRequest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Date de l'accusé de réception d'un courrier : point de départ du délai d'un mois (art. 12.3).
 */
class RecordReceptionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var ErasureRequest $request */
        $request = $this->route('erasureRequest');
        $sentOn = $request->sent_at?->toDateString() ?? 'today';

        return [
            'received_at' => ['required', 'date', 'before_or_equal:now', 'after_or_equal:'.$sentOn],
        ];
    }

    public function messages(): array
    {
        return [
            'received_at.after_or_equal' => 'La date de réception ne peut pas précéder la date d\'envoi.',
            'received_at.before_or_equal' => 'La date de réception ne peut pas être dans le futur.',
        ];
    }
}
