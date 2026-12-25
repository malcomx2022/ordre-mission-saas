<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Rapport d'une mission : un par mission, rédigé par un participant. */
class Rapport extends Model
{
    use AppartientOrganisation;

    protected $table = 'rapports';

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return [
            'version' => 'integer', 'hors_connexion' => 'boolean', 'declare_le' => 'datetime',
            'depart_reel' => 'date',
            'retour_reel' => 'date',
            'soumis_le' => 'datetime',
            'decide_le' => 'datetime',
        ];
    }

    public const MODIFIABLES = ['BROUILLON', 'A_COMPLETER'];

    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class);
    }
}
