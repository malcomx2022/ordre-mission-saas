<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;

/** Journal des paiements par prestataire, en ajout seul. Aucune donnée personnelle n'y est recopiée. */
class EvenementPaiement extends Model
{
    use AppartientOrganisation;

    protected $table = 'evenements_paiement';

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'organisation_id'];
}
