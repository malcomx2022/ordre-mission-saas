<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Étape de l'itinéraire. mission_id est renseigné tant que l'étape est en vigueur. */
class Etape extends Model
{
    use AppartientOrganisation;

    protected $table = 'etapes';

    public $timestamps = false;

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return [
            'date_arrivee' => 'date',
            'date_depart' => 'date',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
