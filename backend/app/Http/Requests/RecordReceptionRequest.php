<?php

namespace App\Http\Requests;

use App\Models\ErasureRequest;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * Date de l'accusé de réception d'un courrier : point de départ du délai d'un mois (art. 12.3).
 *
 * Une date seule (« 2026-12-05 ») vaut pour la journée : le jour de l'envoi est accepté et la réception est
 * alors fixée à l'heure d'envoi. Une date avec heure doit être postérieure ou égale à l'heure d'envoi.
 */
class RecordReceptionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'received_at' => ['required', 'date', 'before_or_equal:now', function (string $attribute, mixed $value, Closure $fail) {
                // Demande pas encore envoyée : le contrôleur répond 409.
                if (! is_string($value) || strtotime($value) === false || $this->sentAt() === null) {
                    return;
                }
                if ($this->resolve($value)->lt($this->sentAt())) {
                    $fail('La date de réception ne peut pas précéder la date d\'envoi.');
                }
            }],
        ];
    }

    public function messages(): array
    {
        return [
            'received_at.before_or_equal' => 'La date de réception ne peut pas être dans le futur.',
        ];
    }

    public function receivedAt(): Carbon
    {
        return $this->resolve((string) $this->input('received_at'));
    }

    private function resolve(string $value): Carbon
    {
        $parsed = Carbon::parse($value);
        $sentAt = $this->sentAt();
        $dateOnly = preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value)) === 1;

        // Date seule le jour de l'envoi : reçue au plus tôt à l'heure d'envoi.
        return $dateOnly && $sentAt !== null && $parsed->isSameDay($sentAt) ? $sentAt->copy() : $parsed;
    }

    private function sentAt(): ?Carbon
    {
        $request = $this->route('erasureRequest');

        return $request instanceof ErasureRequest ? $request->sent_at : null;
    }
}
