<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Modèle d'ordre de mission de l'organisation ; son contenu vit dans des versions. */
class ModeleOm extends Model
{
    use AppartientOrganisation;

    protected $table = 'modeles_om';

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return [
            'par_defaut' => 'boolean',
            'actif' => 'boolean',
        ];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ModeleOmVersion::class, 'modele_id')->orderByDesc('version');
    }

    public function publiee(): HasOne
    {
        return $this->hasOne(ModeleOmVersion::class, 'modele_id')->where('statut', 'PUBLIE');
    }
}
