<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;

/** Centre de coûts. */
class CentreCout extends Model
{
    use AppartientOrganisation;

    protected $table = 'centres_couts';

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }
}
