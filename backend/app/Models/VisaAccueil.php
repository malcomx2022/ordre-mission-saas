<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Visa d'accueil : un lien limité à UNE attestation de passage, remis à la personne qui reçoit la mission. */
class VisaAccueil extends Model
{
    use AppartientOrganisation;

    protected $table = 'visas_accueil';

    protected $guarded = ['id', 'organisation_id'];

    protected $hidden = ['jeton_hash'];

    protected function casts(): array
    {
        return ['emis_par_responsable' => 'boolean', 'expire_le' => 'datetime', 'revoque_le' => 'datetime', 'ordres' => 'array', 'arrivee' => 'date', 'depart' => 'date', 'signe_le' => 'datetime'];
    }

    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class);
    }

    public function etape(): BelongsTo
    {
        return $this->belongsTo(Etape::class);
    }
}
