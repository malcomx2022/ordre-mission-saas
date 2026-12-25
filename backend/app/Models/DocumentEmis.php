<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ordre de mission émis : données figées et scellées, code de vérification du QR. */
class DocumentEmis extends Model
{
    use AppartientOrganisation;

    protected $table = 'documents_emis';

    public $timestamps = false;

    protected $guarded = ['id', 'organisation_id'];

    protected function casts(): array
    {
        return [
            'donnees' => 'array',
            'version' => 'integer',
            'emis_le' => 'datetime',
            'retire_le' => 'datetime',
        ];
    }

    public function ordreMission(): BelongsTo
    {
        return $this->belongsTo(OrdreMission::class);
    }

    public function modeleVersion(): BelongsTo
    {
        return $this->belongsTo(ModeleOmVersion::class);
    }
}
