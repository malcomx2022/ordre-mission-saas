<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Version du circuit d'approbation. Une seule est publiée ; une version publiée ne change plus. */
class Circuit extends Model
{
    use AppartientOrganisation;

    protected $table = 'circuits';

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return [
            'publie_le' => 'datetime',
        ];
    }

    public function etapes(): HasMany
    {
        return $this->hasMany(CircuitEtape::class)->orderBy('rang');
    }
}
