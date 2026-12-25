<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Version d'un modèle d'ordre. Publiée, elle est figée (également en base). */
class ModeleOmVersion extends Model
{
    use AppartientOrganisation;

    protected $table = 'modele_om_versions';

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return [
            'contenu' => 'array',
            'version' => 'integer',
            'publie_le' => 'datetime',
        ];
    }

    public function modele(): BelongsTo
    {
        return $this->belongsTo(ModeleOm::class, 'modele_id');
    }
}
