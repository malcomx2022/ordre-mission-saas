<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;

/** Cours d'une devise étrangère : unités de la devise de l'organisation pour une unité étrangère. */
class TauxChange extends Model
{
    use AppartientOrganisation;

    public const UPDATED_AT = null;

    protected $table = 'taux_change';

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return ['date_effet' => 'date'];
    }
}
