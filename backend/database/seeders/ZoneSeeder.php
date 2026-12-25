<?php

namespace Database\Seeders;

use App\Services\ReferentielService;
use Illuminate\Database\Seeder;

/** Catégories, zones et types du modèle « administration béninoise », employés par la démonstration. */
class ZoneSeeder extends Seeder
{
    public function run(): void
    {
        app(ReferentielService::class)->installer('ADMINISTRATION_BJ');
    }
}
