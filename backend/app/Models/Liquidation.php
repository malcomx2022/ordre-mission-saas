<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Compte final d'un ordre : ce qui est dû, moins l'avance versée. Préparé par une personne, validé par une autre. */
class Liquidation extends Model
{
    use AppartientOrganisation;

    protected $table = 'liquidations';

    public $timestamps = false;

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return ['jours_prevus' => 'integer', 'jours_realises' => 'integer', 'jours_retenus' => 'integer', 'lignes_prevues' => 'array', 'indemnites' => 'integer', 'frais' => 'integer', 'total' => 'integer', 'avance' => 'integer', 'solde' => 'integer', 'preparee_le' => 'datetime', 'decidee_le' => 'datetime'];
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
