<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;

/** Lieu de mission habituel et son contact d'accueil. */
class Site extends Model
{
    use AppartientOrganisation;

    protected $table = 'sites';

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return ['actif' => 'boolean', 'latitude' => 'float', 'longitude' => 'float'];
    }
}
