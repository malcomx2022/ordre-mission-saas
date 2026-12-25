<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Étape ordonnée d'un circuit ; ses conditions (montant, zones, projet) sont cumulatives. */
class CircuitEtape extends Model
{
    use AppartientOrganisation;

    protected $table = 'circuit_etapes';

    public $timestamps = false;

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return [
            'zones' => 'array',
            'projets' => 'array',
            'sur_projet' => 'boolean',
            'montant_min' => 'integer',
            'rang' => 'integer',
        ];
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'utilisateur_id');
    }
}
