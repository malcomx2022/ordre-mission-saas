<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;

/**
 * Une mission (événement) regroupe N ordres de mission individuels
 * (participants + CAV), retranscrits depuis le système externe.
 */
class Mission extends Model
{
    use AppartientOrganisation;
    use HasFactory;

    protected $table = 'missions';

    protected $fillable = [
        'objet',
        'destination',
        'zone_code',
        'date_depart',
        'date_retour',
        'imputation_budgetaire',
        'prise_en_charge_tiers',
        'observations',
        'origine',
        'projet_id',
        'centre_cout_id',
        'vehicule_id',
        'annulee_le',
        'motif_annulation',
        'close_le',
        'close_par_nom',
        'cloture_synthese',
        'cloture_sceau',
    ];

    protected function casts(): array
    {
        return [
            'date_depart' => 'date',
            'date_retour' => 'date',
            'prise_en_charge_tiers' => 'boolean',
            'annulee_le' => 'datetime',
            'close_le' => 'datetime',
            'cloture_synthese' => 'array',
        ];
    }

    public function ordresMission(): HasMany
    {
        return $this->hasMany(OrdreMission::class);
    }

    /** Créée dans la plateforme (demande approuvée), ou reprise d'un système externe. */
    public function estInterne(): bool
    {
        return $this->origine === 'INTERNE';
    }

    public function passages(): HasMany
    {
        return $this->hasMany(Pointage::class)->orderBy('date_passage')->orderBy('id');
    }

    /** Ordres en vigueur. */
    public function ordresActifs(): HasMany
    {
        return $this->ordresMission()->whereNotIn('statut', ['REJETE', 'ANNULE'])->orderBy('id');
    }

    /** Cette personne part-elle dans la mission ? Alors elle n'y constate, ne vérifie ni ne valide rien. */
    public function comprend(User $user): bool
    {
        return $user->agent_id !== null && $this->ordresMission()->where('agent_id', $user->agent_id)->exists();
    }

    public function exigerEnVigueur(): void
    {
        $motif = match (true) {
            $this->annulee_le !== null => 'Cette mission est annulée.',
            $this->close_le !== null => 'Le dossier de cette mission est clos : il ne reçoit plus aucune écriture.',
            default => null,
        };
        if ($motif !== null) {
            throw ValidationException::withMessages(['mission' => [$motif]]);
        }
    }

    /** Demande d'origine et avenants. */
    public function demandes(): HasMany
    {
        return $this->hasMany(Demande::class)->orderBy('id');
    }

    /** Itinéraire en vigueur. */
    public function etapes(): HasMany
    {
        return $this->hasMany(Etape::class)->orderBy('rang');
    }

    public function livrables(): HasMany
    {
        return $this->hasMany(Livrable::class)->orderBy('id');
    }

    public function rapport(): HasOne
    {
        return $this->hasOne(Rapport::class);
    }

    public function projet(): BelongsTo
    {
        return $this->belongsTo(Projet::class);
    }

    public function centreCout(): BelongsTo
    {
        return $this->belongsTo(CentreCout::class);
    }

    public function vehicule(): BelongsTo
    {
        return $this->belongsTo(Vehicule::class);
    }

    /** États de paiement de la mission (un par tranche : avances, reliquats). */
    public function etatsPaiement(): HasMany
    {
        return $this->hasMany(EtatPaiement::class);
    }

    /**
     * État des AVANCES : le premier document du circuit, celui dont la
     * validation rend les OM payables. Conservé en hasOne pour les écrans
     * qui n'affichent que l'avancement principal.
     */
    public function etatPaiement(): HasOne
    {
        return $this->hasOne(EtatPaiement::class)->where('tranche', EtatPaiement::TRANCHE_AVANCE);
    }

    /** État d'une tranche donnée (null tant que le récapitulatif n'est pas établi). */
    public function etatPourTranche(string $tranche): ?EtatPaiement
    {
        return $this->etatsPaiement()->where('tranche', $tranche)->first();
    }

    /**
     * Part d'avance RÉELLE de la mission, en % : celle de ses OM, figée à la
     * retranscription, et non le réglage courant (Parametres::partAvance), qui
     * a pu changer depuis. Les écrans qui décrivent une mission existante (état
     * de paiement, aperçu d'un lot) l'affichent, comme le PDF de l'OM.
     *
     * Même règle que PdfGenerator::libellesRepartition : un OM amendé dont
     * l'avance est engagée n'a plus de pourcentage (le reliquat a absorbé
     * l'écart), il est écarté ; les OM rejetés ou annulés aussi.
     *
     * @return int|null null sans montant à répartir (mission exonérée, sans OM)
     */
    public function partAvanceReelle(): ?int
    {
        $ordres = $this->ordresMission()
            ->whereNotIn('statut', ['REJETE', 'ANNULE'])
            ->where('montant_total', '>', 0)
            ->where(fn ($q) => $q->whereNull('avance_engagee')->orWhereDoesntHave('amendements'))
            ->get(['avance', 'montant_total']);

        $total = (int) $ordres->sum('montant_total');

        return $total > 0 ? (int) round($ordres->sum('avance') * 100 / $total) : null;
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(ZoneGeographique::class, 'zone_code', 'code');
    }
}
