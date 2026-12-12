<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    /**
     * Instance d'une structure : inscription fermée, refusée avant toute validation
     * (une erreur « adresse déjà prise » révélerait qui a un compte).
     */
    public function authorize(): bool
    {
        return config('app.mode') !== 'structure';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            // Pas de règle unique : « adresse déjà prise » révélerait qui a un compte (OWASP-F4), voir AuthController::register.
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }
}
