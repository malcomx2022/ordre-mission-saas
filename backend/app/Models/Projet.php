<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Projet ou affaire, avec son bailleur et son budget éventuels. */
class Projet extends Model
{
    use AppartientOrganisation;

    protected $table = 'projets';

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return ['actif' => 'boolean', 'budget' => 'integer', 'date_debut' => 'date:Y-m-d', 'date_fin' => 'date:Y-m-d'];
    }

    public function bailleur(): BelongsTo
    {
        return $this->belongsTo(Bailleur::class);
    }
}
