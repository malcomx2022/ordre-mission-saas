<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Relevé d'un opérateur, importé pour rapprocher un lot déposé. L'application propose, une personne confirme. */
class RelevePaiement extends Model
{
    use AppartientOrganisation;

    protected $table = 'releves_paiement';

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return ['lignes' => 'array', 'decisions' => 'array', 'applique_le' => 'datetime'];
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(LotPaiement::class, 'lot_id');
    }
}
