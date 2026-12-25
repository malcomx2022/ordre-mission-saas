<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;

/** Catégorie de bénéficiaire (indice, fonction…), propre à l'organisation. */
class Categorie extends Model
{
    use AppartientOrganisation;

    protected $table = 'categories';

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return ['actif' => 'boolean', 'indice_min' => 'integer', 'salaire_min' => 'integer'];
    }
}
