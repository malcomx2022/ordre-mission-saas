<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;

/** Véhicule de l'organisation ; le code est l'immatriculation. */
class Vehicule extends Model
{
    use AppartientOrganisation;

    protected $table = 'vehicules';

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return ['actif' => 'boolean', 'places' => 'integer'];
    }
}
