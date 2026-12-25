<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ouverture d'un pays aux inscriptions. Lue et écrite dans le seul contexte de la plateforme (règle PostgreSQL). */
class OuverturePays extends Model
{
    protected $table = 'ouvertures_pays';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['juridique_le' => 'date', 'securite_le' => 'date', 'ouvert_le' => 'datetime', 'ferme_le' => 'datetime'];
    }
}
