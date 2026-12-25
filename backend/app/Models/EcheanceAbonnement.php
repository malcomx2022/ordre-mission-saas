<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Période d'abonnement à régler. Suivi de l'exploitant, pas une facture fiscale. */
class EcheanceAbonnement extends Model
{
    protected $table = 'echeances_abonnement';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['du' => 'date', 'au' => 'date', 'reglee_le' => 'date', 'montant' => 'integer'];
    }

    public function abonnement(): BelongsTo
    {
        return $this->belongsTo(Abonnement::class);
    }
}
