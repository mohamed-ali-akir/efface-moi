<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Legal\LegalDocuments;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/legal (public) : mentions légales et politique de confidentialité d'une instance de structure, calculées
 * depuis sa configuration. N'existe qu'en mode structure : l'instance d'un particulier n'a pas d'éditeur déclaré.
 */
class LegalController extends Controller
{
    public function __invoke(LegalDocuments $documents): JsonResponse
    {
        abort_unless(config('app.mode') === 'structure', 404);

        return response()->json($documents->build());
    }
}
