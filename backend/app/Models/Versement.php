<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Versement extends Model
{
    use AppartientOrganisation;
    use HasFactory;

    protected $table = 'versements';

    protected $fillable = [
        'ordre_mission_id',
        'lot_id',
        'type',          // AVANCE | RELIQUAT
        'montant',
        'operateur',     // MTN | MOOV
        'telephone',
        'statut',        // EN_ATTENTE | GENERE | CONFIRME | ANNULE | A_RECOUVRER | RECOUVRE
        'date_paiement',
        'reference_operateur',   // transaction relevée au rapprochement
    ];

    protected function casts(): array
    {
        return [
            'montant' => 'integer',
            'date_paiement' => 'datetime',
        ];
    }

    public function ordreMission(): BelongsTo
    {
        return $this->belongsTo(OrdreMission::class);
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(LotPaiement::class, 'lot_id');
    }

    public function instructions(): HasMany
    {
        return $this->hasMany(InstructionPaiement::class);
    }

    /**
     * Versements éligibles à un lot : mission × tranche × opérateur, statut != CONFIRME,
     * dont l'OM est VALIDE. Un OM non validé (IMPORTE) ou rejeté/annulé n'est jamais
     * payable : la validation est un prérequis au paiement.
     *
     * Verrou par tranche : dès que la mission a des états de paiement, le versement
     * n'est éligible que si l'état DE SA TRANCHE est validé par le Directeur
     * Général — la validation des avances n'ouvre PAS les reliquats. Une mission
     * sans aucun état relève de la reprise de données : le périmètre par OM fait
     * alors foi, comme avant l'introduction des états.
     * Agent eager-loadé pour la génération.
     */
    public function scopeEligiblesLot(Builder $query, int $missionId, string $tranche, string $operateur): Builder
    {
        return $query
            ->where('type', $tranche)
            ->where('operateur', $operateur)
            // Ni déjà payé, ni annulé (OM rejeté), ni en régularisation (trop-perçu).
            ->whereNotIn('statut', ['CONFIRME', 'ANNULE', 'A_RECOUVRER', 'RECOUVRE'])
            // Un montant nul ou négatif (reliquat de trop-perçu après amendement)
            // ne part jamais dans un fichier : il relève d'une régularisation.
            ->where('montant', '>', 0)
            // Seconde barrière anti-double-paiement : un versement déjà porté par un lot
            // CONFIRME, ou TRANSMIS au prestataire, ne repart jamais dans un autre lot.
            ->where(fn (Builder $q) => $q
                ->whereNull('lot_id')
                ->orWhereHas('lot', fn (Builder $l) => $l->whereNotIn('statut', ['CONFIRME', 'TRANSMIS'])))
            ->whereDoesntHave('instructions', fn (Builder $i) => $i->enVie())
            ->whereHas('ordreMission', fn (Builder $q) => $q
                ->where('mission_id', $missionId)
                ->where('statut', 'VALIDE')
                ->where(fn (Builder $qq) => $qq
                    ->whereDoesntHave('mission.etatsPaiement')
                    ->orWhereHas('mission.etatsPaiement', fn (Builder $e) => $e
                        ->where('tranche', $tranche)
                        ->where('statut', 'VALIDE'))))
            // Preuves de mission : le RELIQUAT n'est dû que sur justification.
            ->when($tranche === 'RELIQUAT', fn (Builder $q) => self::exigerAvanceVersee(self::exigerJustification($q, $missionId)))
            ->with('ordreMission.agent')
            ->orderBy('id');
    }

    /**
     * Ordre des tranches : le RELIQUAT ne part qu'une fois l'AVANCE de l'OM
     * réglée (CONFIRME). Une avance nulle (part d'avance à 0 %) ou absente ne
     * retient rien. Cf. docs/preuves-mission.md.
     */
    private static function exigerAvanceVersee(Builder $query): Builder
    {
        return $query->whereHas('ordreMission', fn (Builder $om) => $om->avanceReglee());
    }

    /**
     * Verrou des preuves de mission sur le RELIQUAT (cf. docs/preuves-mission.md) :
     *   1. l'OM a au moins une preuve ACCEPTEE (vaut pour les deux circuits) ;
     *   2. si la mission a un état des reliquats, l'OM figure dans son tableau
     *      figé : on ne paie que ce que les signataires ont vu et signé. Un OM
     *      justifié APRÈS la signature de l'état n'y figure pas : il reste dû,
     *      hors de cet état.
     */
    private static function exigerJustification(Builder $query, int $missionId): Builder
    {
        $query->whereHas('ordreMission', fn (Builder $om) => $om->justifies());

        $etat = EtatPaiement::where('mission_id', $missionId)
            ->where('tranche', EtatPaiement::TRANCHE_RELIQUAT)
            ->first();

        if ($etat !== null) {
            $references = $etat->referencesOm();
            $query->whereHas('ordreMission', fn (Builder $om) => $om->whereIn('reference_om', $references));
        }

        return $query;
    }
}
