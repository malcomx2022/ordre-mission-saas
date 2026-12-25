<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Bailleur de fonds et ses règles : ce qu'il finance, et les pièces qu'il exige. */
class Bailleur extends Model
{
    use AppartientOrganisation;

    protected $table = 'bailleurs';

    protected $guarded = ['id', 'organisation_id'];

    protected $attributes = ['natures' => '[]', 'pieces' => '[]'];

    protected function casts(): array
    {
        return ['actif' => 'boolean', 'natures' => 'array', 'pieces' => 'array', 'indemnites' => 'boolean', 'justificatif_obligatoire' => 'boolean'];
    }

    public function projets(): HasMany
    {
        return $this->hasMany(Projet::class);
    }
}
