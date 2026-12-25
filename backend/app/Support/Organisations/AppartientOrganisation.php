<?php

namespace App\Support\Organisations;

use App\Models\Organisation;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modèle propre à une organisation : lecture filtrée, création rattachée à
 * l'organisation courante. `organisation_id` n'est jamais assignable en masse.
 */
trait AppartientOrganisation
{
    protected static function bootAppartientOrganisation(): void
    {
        static::addGlobalScope(new PorteeOrganisation);

        static::creating(function ($modele) {
            if ($modele->organisation_id === null && ! Contexte::enModePlateforme()) {
                $modele->organisation_id = Contexte::exiger();
            }
        });
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }
}
