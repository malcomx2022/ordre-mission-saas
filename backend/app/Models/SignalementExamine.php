<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;

/** Signalement regardé par quelqu'un, avec sa conclusion. */
class SignalementExamine extends Model
{
    use AppartientOrganisation;

    public $timestamps = false;

    protected $table = 'signalements_examines';

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return ['examine_le' => 'datetime'];
    }
}
