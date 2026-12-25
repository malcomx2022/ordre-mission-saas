<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Personne en mission : un participant donnera un ordre de mission. */
class DemandeParticipant extends Model
{
    use AppartientOrganisation;

    protected $table = 'demande_participants';

    public $timestamps = false;

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return [
            'nb_jours' => 'integer',
            'montant_transport' => 'integer',
            'montant_estime' => 'integer',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function demande(): BelongsTo
    {
        return $this->belongsTo(Demande::class);
    }
}
