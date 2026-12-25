<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Délégation temporaire : le délégataire approuve à la place du délégant, entre deux dates. */
class Delegation extends Model
{
    use AppartientOrganisation;

    protected $table = 'delegations';

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return [
            'du' => 'date',
            'au' => 'date',
            'revoquee_le' => 'datetime',
        ];
    }

    public function delegant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegant_id');
    }

    public function delegataire(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegataire_id');
    }

    /** @param  Builder<Delegation>  $query */
    public function scopeEnCours(Builder $query): void
    {
        $query->whereNull('revoquee_le')->whereDate('du', '<=', today())->whereDate('au', '>=', today());
    }
}
