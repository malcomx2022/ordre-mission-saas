<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Offre du catalogue de l'exploitant. Écrite dans le seul contexte de la plateforme (règle PostgreSQL). */
class Offre extends Model
{
    /** Fonctions qu'une offre ouvre en plus du socle. */
    public const MODULES = ['PAIEMENT_PRESTATAIRE' => 'Paiement par un prestataire', 'EXPORT_COMPTABLE' => 'Export comptable'];

    protected $table = 'offres';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['modules' => 'array', 'actif' => 'boolean', 'prix_mensuel' => 'integer', 'prix_annuel' => 'integer', 'max_utilisateurs' => 'integer', 'max_missions' => 'integer'];
    }
}
