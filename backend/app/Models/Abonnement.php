<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Abonnement d'une organisation à la plateforme, aux conditions convenues. L'organisation lit le
 * sien ; seul l'exploitant écrit (règles PostgreSQL).
 */
class Abonnement extends Model
{
    protected $table = 'abonnements';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['modules' => 'array', 'debut' => 'date', 'fin' => 'date', 'resilie_le' => 'datetime', 'prix' => 'integer', 'max_utilisateurs' => 'integer', 'max_missions' => 'integer'];
    }

    public function echeances(): HasMany
    {
        return $this->hasMany(EcheanceAbonnement::class)->orderByDesc('du');
    }

    public function offre(): BelongsTo
    {
        return $this->belongsTo(Offre::class);
    }

    /** A_JOUR, EN_RETARD (période dépassée, délai de grâce) ou ECHU (délai de grâce dépassé). */
    public function etat(): string
    {
        return match (true) {
            $this->fin->gte(today()) => 'A_JOUR',
            $this->limiteGrace()->gte(today()) => 'EN_RETARD',
            default => 'ECHU',
        };
    }

    public function limiteGrace(): CarbonInterface
    {
        return $this->fin->copy()->addDays((int) config('plateforme.abonnement.grace_jours'));
    }

    /** Revenu ramené au mois ; un essai ou un abonnement échu n'en apporte pas. */
    public function revenuMensuel(): float
    {
        return $this->statut !== 'ACTIF' || $this->etat() === 'ECHU' ? 0 : ($this->periodicite === 'ANNUEL' ? $this->prix / 12 : $this->prix);
    }
}
