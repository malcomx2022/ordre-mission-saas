<?php

namespace App\Services;

use App\Models\Organisation;
use App\Models\OuverturePays;
use App\Models\User;
use App\Support\Organisations\Contexte;
use App\Support\Pays;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pays où une organisation peut s'inscrire. Avoir un profil dans config/pays.php ne suffit pas :
 * l'exploitant consigne d'abord l'analyse juridique et l'analyse de sécurité du pays. L'application
 * garde la trace de ces analyses ; elle ne les remplace pas.
 */
class PaysService
{
    /** @return list<string> */
    public function ouverts(): array
    {
        $ouverts = Contexte::plateforme(fn () => OuverturePays::whereNull('ferme_le')->pluck('pays')->all());

        return array_values(array_intersect(array_keys(config('pays')), [Pays::origine(), ...$ouverts]));
    }

    public function exigerOuvert(string $pays, string $modele): void
    {
        if (! in_array($pays, $this->ouverts(), true)) {
            throw ValidationException::withMessages(['pays' => ['La plateforme n’est pas encore ouverte dans ce pays.']]);
        }
        $reserve = config("modeles_organisation.{$modele}.pays");
        if ($reserve !== null && ! in_array($pays, $reserve, true)) {
            throw ValidationException::withMessages(['modele' => ['Ce modèle ne convient pas au pays choisi.']]);
        }
    }

    /** @return list<array<string,mixed>> tous les profils, ouverts ou non */
    public function lister(): array
    {
        $ouvertures = OuverturePays::orderByDesc('id')->get()->groupBy('pays');
        $nombres = Organisation::groupBy('pays')->selectRaw('pays, count(*) as nb')->pluck('nb', 'pays');

        return collect(config('pays'))->map(function (array $p, string $code) use ($ouvertures, $nombres) {
            $historique = $ouvertures->get($code, collect());

            return [
                'code' => $code, 'nom' => $p['nom'], 'devise' => $p['devise'], 'indicatif' => $p['indicatif'], 'operateurs' => array_column($p['operateurs'], 'libelle'),
                'origine' => $code === Pays::origine(), 'ouvert' => $code === Pays::origine() || $historique->contains(fn (OuverturePays $o) => $o->ferme_le === null),
                'nb_organisations' => (int) ($nombres[$code] ?? 0),
                'historique' => $historique->map(fn (OuverturePays $o) => $o->only(['id', 'juridique_par', 'juridique_reference', 'securite_par', 'conclusions', 'ouvert_par_nom', 'ferme_par_nom', 'motif_fermeture']) + [
                    'juridique_le' => $o->juridique_le->toDateString(), 'securite_le' => $o->securite_le->toDateString(),
                    'ouvert_le' => $o->ouvert_le->toISOString(), 'ferme_le' => $o->ferme_le?->toISOString(),
                ])->values()->all(),
            ];
        })->values()->all();
    }

    public function ouvrir(string $pays, array $analyses, User $user): OuverturePays
    {
        return DB::transaction(function () use ($pays, $analyses, $user) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["pays:{$pays}"]);
            if (in_array($pays, $this->ouverts(), true)) {
                throw ValidationException::withMessages(['pays' => ['Ce pays est déjà ouvert.']]);
            }
            $o = OuverturePays::create($analyses + ['pays' => $pays, 'ouvert_par_nom' => $user->name, 'ouvert_le' => now()]);
            AuditService::log($user, 'OUVRIR_PAYS', 'ouverture_pays', $o->id, ['pays' => $pays] + $analyses);

            return $o;
        });
    }

    /** Plus de nouvelle organisation ; celles qui y travaillent continuent. */
    public function fermer(string $pays, string $motif, User $user): void
    {
        $o = OuverturePays::where('pays', $pays)->whereNull('ferme_le')->first() ?? throw ValidationException::withMessages(['pays' => ['Ce pays n’est pas ouvert, ou c’est celui de la plateforme.']]);
        $o->update(['ferme_le' => now(), 'ferme_par_nom' => $user->name, 'motif_fermeture' => $motif]);
        AuditService::log($user, 'FERMER_PAYS', 'ouverture_pays', $o->id, ['pays' => $pays, 'motif' => $motif]);
    }
}
