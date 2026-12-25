<?php

namespace App\Support;

use App\Support\Organisations\Contexte;
use Illuminate\Support\Facades\DB;

/**
 * Numérotation continue par organisation. À appeler DANS la transaction de l'écriture : un
 * échec rend le numéro, et deux créations simultanées s'attendent au lieu de se doubler.
 */
final class Compteur
{
    public static function suivant(string $cle): int
    {
        return (int) DB::selectOne(
            'insert into compteurs (organisation_id, cle, valeur) values (?, ?, 1)
             on conflict (organisation_id, cle) do update set valeur = compteurs.valeur + 1 returning valeur',
            [Contexte::exiger(), $cle],
        )->valeur;
    }
}
