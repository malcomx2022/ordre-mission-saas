<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;

/** Type de prise en charge du barème (repas, journée, nuitée…). */
class TypePriseEnCharge extends Model
{
    use AppartientOrganisation;

    protected $table = 'types_prise_en_charge';

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }
}
