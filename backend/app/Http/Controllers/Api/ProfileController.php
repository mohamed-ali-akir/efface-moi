<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\ProfileResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProfileController extends Controller
{
    public function show(Request $request): ProfileResource
    {
        return new ProfileResource($request->user()->profile()->firstOrNew());
    }

    public function update(UpdateProfileRequest $request): ProfileResource
    {
        $user = $request->user();
        $data = $request->validated();

        // Le nom du compte (affiché dans l'en-tête, repris dans l'export) suit le prénom et le nom du profil,
        // comme à l'inscription (AuthController::register). Transaction : les deux changent ensemble ou pas du tout.
        $profile = DB::transaction(function () use ($user, $data) {
            $user->update(['name' => $data['first_name'].' '.$data['last_name']]);

            return $user->profile()->updateOrCreate([], $data);
        });

        return new ProfileResource($profile);
    }
}
