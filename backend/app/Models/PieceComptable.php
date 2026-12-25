<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Écriture équilibrée, sortie dans un export. `source` dit quel fait elle traduit. */
class PieceComptable extends Model
{
    use AppartientOrganisation;

    protected $table = 'pieces_comptables';

    public $timestamps = false;

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return ['date_piece' => 'date', 'lignes' => 'array', 'montant' => 'integer', 'annulee' => 'boolean', 'rang' => 'integer'];
    }

    /** Toujours dans les livres : ni export annulé, ni écriture contre-passée. */
    public function scopeEnVigueur(Builder $q): Builder
    {
        return $q->where('annulee', false)->whereNull('contrepassee_par');
    }
}
