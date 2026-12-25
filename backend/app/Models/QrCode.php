<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** QR code temporaire, affiché sur un site ou remis pour une mission. Preuve de passage, à durée limitée. */
class QrCode extends Model
{
    use AppartientOrganisation;

    protected $table = 'qr_codes';

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return ['expire_le' => 'datetime', 'revoque_le' => 'datetime'];
    }

    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
