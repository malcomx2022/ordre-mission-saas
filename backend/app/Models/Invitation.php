<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;

/** Invitation à rejoindre l'organisation ; seule l'empreinte du secret est conservée. */
class Invitation extends Model
{
    use AppartientOrganisation;

    protected $table = 'invitations';

    protected $guarded = ['id', 'organisation_id'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['expire_le' => 'datetime', 'acceptee_le' => 'datetime', 'revoquee_le' => 'datetime'];
    }
}
