<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Écritures remises au comptable. Un export ne se modifie pas : le dernier s'annule, avec un motif. */
class ExportComptable extends Model
{
    use AppartientOrganisation;

    protected $table = 'exports_comptables';

    public $timestamps = false;

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return ['jusqu_au' => 'date', 'exporte_le' => 'datetime', 'annule_le' => 'datetime', 'plan' => 'array', 'numero' => 'integer', 'nb_pieces' => 'integer', 'total' => 'integer'];
    }

    public function pieces(): HasMany
    {
        return $this->hasMany(PieceComptable::class, 'export_id')->orderBy('rang');
    }
}
