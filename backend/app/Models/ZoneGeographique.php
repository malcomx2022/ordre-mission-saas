<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;

class ZoneGeographique extends Model
{
    use AppartientOrganisation;

    protected $table = 'zones_geographiques';

    protected $fillable = [
        'code',
        'libelle',
        'libelle_court',
        'portee',
        'mots_cles',
        'jumelle',
        'rang',
        'actif',
    ];

    protected function casts(): array
    {
        return ['mots_cles' => 'array', 'actif' => 'boolean'];
    }

    /** La zone est-elle de portée extérieure  ? */
    public function estExterieure(): bool
    {
        return $this->portee === 'EXTERIEUR';
    }

    /** Libellé court d'une zone, ou son code brut si elle est inconnue. */
    public static function libellePour(?string $code): string
    {
        $zone = $code === null ? null : self::where('code', $code)->first();

        return $zone?->libelle_court ?: $zone?->libelle ?: (string) $code;
    }
}
