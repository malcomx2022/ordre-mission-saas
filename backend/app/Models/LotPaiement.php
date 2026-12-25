<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lot de paiement = 1 mission × 1 tranche [AVANCE|RELIQUAT] × 1 opérateur [MTN|MOOV]
 * × 1 séquence (1 = lot initial, 2.. = lot complémentaire après confirmation).
 * (Généré en phase Paiements ; modèle déclaré ici pour les relations.)
 */
class LotPaiement extends Model
{
    use AppartientOrganisation;

    protected $table = 'lots_paiement';

    protected $fillable = [
        'mission_id',
        'tranche',
        'operateur',
        'sequence',
        'statut',
        'nom_fichier',
        'nb_lignes',
        'montant_total',
        'genere_le',
        'genere_par',
        'confirme_le',
        'confirme_par',
        'transmis_le',
        'transmis_par',
        'transmis_par_nom',
        'prestataire',
    ];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'nb_lignes' => 'integer',
            'montant_total' => 'integer',
            'genere_le' => 'datetime',
            'confirme_le' => 'datetime',
            'transmis_le' => 'datetime',
        ];
    }

    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class);
    }

    public function versements(): HasMany
    {
        return $this->hasMany(Versement::class, 'lot_id');
    }

    public function releves(): HasMany
    {
        return $this->hasMany(RelevePaiement::class, 'lot_id');
    }

    /** Confirmé, ou passé par un prestataire : ses versements et son montant ne se réécrivent plus. */
    public function fige(): bool
    {
        return $this->statut === 'CONFIRME' || $this->transmis_le !== null;
    }

    /** Instructions transmises au prestataire de paiement. */
    public function instructions(): HasMany
    {
        return $this->hasMany(InstructionPaiement::class, 'lot_id');
    }
}
