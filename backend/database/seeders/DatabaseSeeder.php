<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(OrganizationSeeder::class);

        // Mode démo (APP_DEMO=true) : compte fictif partagé et ses demandes (voir DemoSeeder).
        if (config('app.demo')) {
            $this->call(DemoSeeder::class);

            return;
        }

        // Compte de démonstration, uniquement en développement local.
        if (app()->environment('local')) {
            User::factory()->create([
                'name' => 'Camille Demo',
                'email' => 'demo@example.test',
                // mot de passe : "password" (voir UserFactory)
            ]);
        }
    }
}
