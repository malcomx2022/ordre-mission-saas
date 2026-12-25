<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;

/** Projet ou affaire, avec son bailleur éventuel. */
class Projet extends Model
{
    use AppartientOrganisation;

    protected $table = 'projets';

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return ['actif' => 'boolean', 'date_debut' => 'date:Y-m-d', 'date_fin' => 'date:Y-m-d'];
    }
}
