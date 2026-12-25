<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Demande de mission, ou avenant à une mission déjà autorisée (type AVENANT). */
class Demande extends Model
{
    use AppartientOrganisation;

    protected $table = 'demandes';

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return [
            'date_depart' => 'date',
            'date_retour' => 'date',
            'prise_en_charge_tiers' => 'boolean',
            'autres_frais' => 'integer',
            'montant_estime' => 'integer',
            'tour' => 'integer',
            'soumise_le' => 'datetime',
            'decidee_le' => 'datetime',
        ];
    }

    /** Statuts où le demandeur garde la main. */
    public const MODIFIABLES = ['BROUILLON', 'A_CORRIGER'];

    public function demandeur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'demandeur_id');
    }

    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class);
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

    public function modeleOm(): BelongsTo
    {
        return $this->belongsTo(ModeleOm::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(DemandeParticipant::class)->orderBy('id');
    }

    public function etapes(): HasMany
    {
        return $this->hasMany(Etape::class)->orderBy('rang');
    }

    public function livrables(): HasMany
    {
        return $this->hasMany(Livrable::class)->orderBy('id');
    }

    public function approbations(): HasMany
    {
        return $this->hasMany(Approbation::class)->orderBy('tour')->orderBy('rang');
    }

    public function estAvenant(): bool
    {
        return $this->type === 'AVENANT';
    }

    public function modifiable(): bool
    {
        return in_array($this->statut, self::MODIFIABLES, true);
    }

    /** Étape du circuit qui attend une décision, ou null. */
    public function approbationCourante(): ?Approbation
    {
        return $this->statut !== 'SOUMISE' ? null
            : $this->approbations->where('tour', $this->tour)->where('statut', 'EN_ATTENTE')->sortBy('rang')->first();
    }
}
