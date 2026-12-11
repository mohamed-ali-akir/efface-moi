<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/meta (public) : informations dont le front a besoin avant même la connexion.
 */
class MetaController extends Controller
{
    public function __invoke(): JsonResponse
    {
        // Aucun identifiant : en démo, on entre par le bouton « Essayer la démo » (POST /api/demo).
        return response()->json([
            'demo' => (bool) config('app.demo'),
            'mode' => config('app.mode') === 'structure' ? 'structure' : 'particulier',
            // Fermée en démo (compte partagé) et en mode structure (invitation seulement).
            'registration_open' => ! config('app.demo') && config('app.mode') !== 'structure',
            // Envoi par le SMTP de l'instance : les lettres partent de l'adresse de la structure, sans Gmail.
            'sender' => ! config('app.demo') && config('services.mail_sender') === 'smtp'
                ? ['channel' => 'smtp', 'address' => config('mail.from.address')]
                : ['channel' => 'gmail', 'address' => null],
        ]);
    }
}
