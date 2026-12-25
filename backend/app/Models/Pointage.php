<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Passage (arrivée ou départ) d'une personne en mission. Un constat, qui n'ouvre jamais seul un paiement. */
class Pointage extends Model
{
    use AppartientOrganisation;

    protected $table = 'pointages';

    public $timestamps = false;

    protected $guarded = ['id', 'organisation_id'];

    protected $hidden = ['chemin'];

    protected function casts(): array
    {
        return ['date_passage' => 'date', 'enregistre_le' => 'datetime', 'latitude' => 'float', 'longitude' => 'float', 'position_effacee_le' => 'datetime', 'decide_le' => 'datetime', 'conteste_le' => 'datetime', 'hors_connexion' => 'boolean', 'declare_le' => 'datetime'];
    }

    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class);
    }

    public function ordreMission(): BelongsTo
    {
        return $this->belongsTo(OrdreMission::class);
    }

    public function etape(): BelongsTo
    {
        return $this->belongsTo(Etape::class);
    }

    public function visa(): BelongsTo
    {
        return $this->belongsTo(VisaAccueil::class, 'visa_id');
    }
}
