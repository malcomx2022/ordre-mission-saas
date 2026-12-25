<?php

namespace App\Models;

use Database\Factories\OrganisationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Une organisation cliente : l'unité de cloisonnement de toute l'application.
 *
 * `reglages` porte les paramètres de l'écran Paramètres (cf. App\Support\Parametres).
 * Une organisation ne se supprime pas, elle se suspend : ses ordres, ses paiements
 * et son journal d'audit restent des pièces comptables.
 */
class Organisation extends Model
{
    /** @use HasFactory<OrganisationFactory> */
    use HasFactory;

    /** Couleur principale par défaut (interface et PDF). */
    public const COULEUR = '#1F5F8B';

    /** Identité modifiable par l'organisation elle-même. */
    public const IDENTITE = ['nom', 'sigle', 'mention', 'adresse', 'telephone', 'email', 'couleur'];

    protected $fillable = [...self::IDENTITE, 'code', 'pays', 'devise'];

    protected $hidden = ['reglages'];

    protected function casts(): array
    {
        return ['actif' => 'boolean', 'reglages' => 'array', 'suspendue_le' => 'datetime'];
    }
}
