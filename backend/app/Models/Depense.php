<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Frais réel engagé en mission, avec sa pièce. Il n'est dû qu'une fois retenu dans la liquidation. */
class Depense extends Model
{
    use AppartientOrganisation;

    protected $table = 'depenses';

    public const NATURES = [
        'TRANSPORT' => 'Transport', 'CARBURANT' => 'Carburant et péage', 'HEBERGEMENT' => 'Hébergement', 'RESTAURATION' => 'Restauration',
        'COMMUNICATION' => 'Communication', 'FOURNITURES' => 'Fournitures', 'AUTRE' => 'Autre',
    ];

    protected $guarded = ['id', 'organisation_id'];

    protected $hidden = ['chemin'];

    protected function casts(): array
    {
        return ['date_depense' => 'date', 'montant' => 'integer', 'montant_retenu' => 'integer', 'verifiee_le' => 'datetime', 'autorisee_le' => 'datetime', 'taux_date' => 'date'];
    }

    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class);
    }

    public function ordreMission(): BelongsTo
    {
        return $this->belongsTo(OrdreMission::class);
    }
}
