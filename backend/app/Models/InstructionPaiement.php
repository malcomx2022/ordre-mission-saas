<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Ordre de payer UN versement, transmis au prestataire sous une référence unique. */
class InstructionPaiement extends Model
{
    use AppartientOrganisation;

    protected $table = 'instructions_paiement';

    /** Terminées sans paiement : le versement redevient payable. */
    public const SANS_PAIEMENT = ['ECHOUEE', 'ANNULEE'];

    public const TERMINEES = ['REUSSIE', 'ECHOUEE', 'ANNULEE'];

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return [
            'montant' => 'integer', 'tentative' => 'integer', 'verifications' => 'integer',
            'transmise_le' => 'datetime', 'ordonnee_le' => 'datetime', 'prochaine_verif_le' => 'datetime', 'terminee_le' => 'datetime',
        ];
    }

    /** Payée ou susceptible de l'être : son versement ne part nulle part ailleurs. */
    public function scopeEnVie(Builder $query): Builder
    {
        return $query->whereNotIn('statut', self::SANS_PAIEMENT);
    }

    public function scopeEnSuspens(Builder $query): Builder
    {
        return $query->whereNotIn('statut', self::TERMINEES);
    }

    public function terminee(): bool
    {
        return in_array($this->statut, self::TERMINEES, true);
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(LotPaiement::class, 'lot_id');
    }

    public function versement(): BelongsTo
    {
        return $this->belongsTo(Versement::class);
    }

    public function connexion(): BelongsTo
    {
        return $this->belongsTo(ConnexionPaiement::class);
    }

    public function evenements(): HasMany
    {
        return $this->hasMany(EvenementPaiement::class, 'instruction_id')->orderBy('id');
    }
}
