<?php

namespace App\Http\Requests;

use App\Enums\SendMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MarkSentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Date d'envoi réelle (ex. courrier posté hier). Par défaut : maintenant.
            'sent_at' => ['nullable', 'date', 'before_or_equal:now', 'after:-1 year'],
            // Formulaire du site ou e-mail : reçu le jour même. Courrier : reçu à la date de l'accusé de réception.
            'send_method' => ['sometimes', Rule::enum(SendMethod::class)],
            // Courrier dont l'accusé est déjà revenu : date de réception connue dès maintenant.
            'received_at' => ['nullable', 'date', 'before_or_equal:now', 'after_or_equal:sent_at'],
        ];
    }

    public function sendMethod(): SendMethod
    {
        return SendMethod::from($this->input('send_method', SendMethod::Form->value));
    }
}
