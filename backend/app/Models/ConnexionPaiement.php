<?php

namespace App\Models;

use App\Support\Organisations\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;

/** Compte de l'organisation chez un prestataire de paiement. Les secrets sont chiffrés et ne ressortent jamais. */
class ConnexionPaiement extends Model
{
    use AppartientOrganisation;

    protected $table = 'connexions_paiement';

    protected $guarded = ['id', 'organisation_id'];

    protected $hidden = ['cle_api', 'secret_webhook'];

    protected function casts(): array
    {
        return [
            'cle_api' => 'encrypted', 'secret_webhook' => 'encrypted', 'operateurs' => 'array',
            'actif' => 'boolean', 'double_controle' => 'boolean', 'verifiee_le' => 'datetime',
        ];
    }

    /** Connexion qui paie cet opérateur, s'il y en a une : un opérateur n'a qu'un prestataire actif. */
    public static function pour(string $operateur): ?self
    {
        return self::where('actif', true)->orderBy('id')->get()->first(fn (self $c) => in_array($operateur, $c->operateurs, true));
    }

    public function libelle(): string
    {
        return (string) config("paiement.prestataires.{$this->prestataire}.libelle", $this->prestataire);
    }
}
