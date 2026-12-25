<?php

namespace App\Services;

use App\Models\TauxChange;
use App\Models\User;
use App\Support\Devise;
use App\Support\Parametres;
use App\Support\Pays;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cours des devises étrangères et conversion d'une dépense.
 *
 * Le cours retenu est le dernier connu À LA DATE de la dépense ; il est recopié sur elle avec sa
 * date et sa source. Corriger ensuite le tableau des cours ne change aucune dépense déclarée.
 */
class ChangeService
{
    private const ECHELLE_TAUX = 1000000;

    /** @return list<string> devises étrangères admises */
    public static function etrangeres(): array
    {
        return array_values(array_diff(array_keys(config('devises')), [Pays::devise()]));
    }

    /** Parité fixe, sans saisie. */
    public static function parite(string $devise): ?string
    {
        $la_mienne = Pays::devise();
        // Deux monnaies à parité fixe avec l'euro le sont entre elles.
        $ancre = config('devises.EUR.parites');

        return config("devises.{$devise}.parites.{$la_mienne}")
            ?? (isset($ancre[$devise], $ancre[$la_mienne]) && $ancre[$devise] === $ancre[$la_mienne] ? '1' : null);
    }

    /** @return array{taux:string, date:string, source:string}|null */
    public function cours(string $devise, string $date): ?array
    {
        if ($parite = self::parite($devise)) {
            return ['taux' => $parite, 'date' => $date, 'source' => 'Parité fixe'];
        }
        $t = TauxChange::where('devise', $devise)->where('date_effet', '<=', $date)->orderByDesc('date_effet')->first();

        return $t ? ['taux' => $t->taux, 'date' => $t->date_effet->toDateString(), 'source' => $t->source] : null;
    }

    /** Devises utilisables aujourd'hui, avec leur cours. @return list<array{code:string, nom:string, taux:string, date:string, source:string}> */
    public function disponibles(): array
    {
        $jour = today()->toDateString();

        return collect(self::etrangeres())->map(fn (string $d) => ($c = $this->cours($d, $jour)) ? ['code' => $d, 'nom' => config("devises.{$d}.nom")] + $c : null)->filter()->values()->all();
    }

    /** Champs à figer sur la dépense, montant converti compris. @return array<string,mixed> */
    public function convertir(string $devise, string $montant, string $date): array
    {
        $cours = $this->cours($devise, $date) ?? throw ValidationException::withMessages(['devise' => ["Aucun cours n’est enregistré pour {$devise} à cette date : demandez à la comptabilité de l’ajouter."]]);
        $centimes = self::entier($montant, 100);
        $taux = self::entier($cours['taux'], self::ECHELLE_TAUX);
        if ($centimes / 100 * ($taux / self::ECHELLE_TAUX) > 1000000000) {
            throw ValidationException::withMessages(['montant_origine' => ['Ce montant dépasse ce qu’une dépense peut représenter.']]);
        }
        $regle = Parametres::arrondi();
        $converti = Devise::arrondir($centimes * $taux, 100 * self::ECHELLE_TAUX, $regle['sens'], $regle['pas']);
        if ($converti < 1) {
            throw ValidationException::withMessages(['montant_origine' => ['Ce montant est trop faible une fois converti.']]);
        }

        return ['montant' => $converti, 'devise_origine' => $devise, 'montant_origine' => $montant, 'taux' => $cours['taux'], 'taux_date' => $cours['date'], 'taux_source' => $cours['source']];
    }

    public function enregistrer(array $data, User $user): TauxChange
    {
        if (self::parite($data['devise']) !== null) {
            throw ValidationException::withMessages(['devise' => ['Cette devise a une parité fixe : aucun cours n’est à saisir.']]);
        }

        return DB::transaction(function () use ($data, $user) {
            $avant = TauxChange::where('devise', $data['devise'])->whereDate('date_effet', $data['date_effet'])->first();
            $taux = TauxChange::updateOrCreate(['devise' => $data['devise'], 'date_effet' => $data['date_effet']], ['taux' => $data['taux'], 'source' => $data['source'], 'saisi_par_nom' => $user->name]);
            AuditService::log($user, 'SET_TAUX_CHANGE', 'taux_change', $taux->id, $data + ($avant ? ['avant' => $avant->taux] : []));

            return $taux->refresh();
        });
    }

    public function supprimer(TauxChange $taux, User $user): void
    {
        $taux->delete();
        AuditService::log($user, 'DELETE_TAUX_CHANGE', 'taux_change', $taux->id, $taux->only(['devise', 'taux']) + ['date_effet' => $taux->date_effet->toDateString()]);
    }

    /** « 12,5 » décimal en texte → entier à l'échelle, sans passer par un flottant. */
    private static function entier(string $decimal, int $echelle): int
    {
        [$e, $d] = explode('.', $decimal.'.', 3);
        $chiffres = strlen((string) $echelle) - 1;

        return (int) $e * $echelle + (int) str_pad(substr($d, 0, $chiffres), $chiffres, '0');
    }
}
