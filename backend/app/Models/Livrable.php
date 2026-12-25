<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Livrable attendu d'une mission, remis sous forme de fichier privé. */
class Livrable extends Model
{
    use AppartientOrganisation;

    protected $table = 'livrables';

    public $timestamps = false;

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return [
            'echeance' => 'date',
            'taille' => 'integer',
            'depose_le' => 'datetime',
        ];
    }

    protected $hidden = ['chemin'];

    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class);
    }
}
