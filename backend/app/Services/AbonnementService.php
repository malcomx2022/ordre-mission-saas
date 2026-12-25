<?php

namespace App\Services;

use App\Models\Abonnement;
use App\Models\EcheanceAbonnement;
use App\Models\Mission;
use App\Models\Offre;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Organisations\Contexte;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Abonnement des organisations à la plateforme.
 *
 * Une limite atteinte ou une échéance dépassée n'arrête que le NOUVEAU : comptes, demandes,
 * missions. Les dossiers ouverts se terminent, l'argent parti se suit, les données se consultent
 * et s'exportent. Une organisation sans abonnement n'a aucune limite.
 */
class AbonnementService
{
    // ── Côté organisation ──

    public function courant(): ?Abonnement
    {
        return Abonnement::where('organisation_id', Contexte::exiger())->where('statut', '!=', 'RESILIE')->first();
    }

    public function exigerCompte(): void
    {
        $a = $this->courant();
        $this->exigerAJour($a);
        if ($a?->max_utilisateurs !== null && User::where('organisation_id', Contexte::exiger())->where('actif', true)->count() >= $a->max_utilisateurs) {
            throw ValidationException::withMessages(['abonnement' => ["Votre offre « {$a->offre_nom} » comprend {$a->max_utilisateurs} compte(s) actif(s) : désactivez-en un, ou changez d’offre."]]);
        }
    }

    public function exigerMission(): void
    {
        $a = $this->courant();
        $this->exigerAJour($a);
        if ($a?->max_missions !== null && $this->missionsDuMois() >= $a->max_missions) {
            throw ValidationException::withMessages(['abonnement' => ["Votre offre « {$a->offre_nom} » comprend {$a->max_missions} mission(s) par mois, atteintes ce mois-ci : changez d’offre ou attendez le mois prochain."]]);
        }
    }

    public function exigerModule(string $module): void
    {
        $a = $this->courant();
        if ($a !== null && ! in_array($module, $a->modules, true)) {
            throw ValidationException::withMessages(['abonnement' => ['« '.Offre::MODULES[$module]." » ne fait pas partie de votre offre « {$a->offre_nom} »."]]);
        }
    }

    /** @return array{utilisateurs:int, missions:int} nombres seulement : l'exploitant ne voit aucun dossier */
    public function usage(int $organisation): array
    {
        return Contexte::pour($organisation, fn () => ['utilisateurs' => User::where('actif', true)->count(), 'missions' => $this->missionsDuMois()]);
    }

    private function missionsDuMois(): int
    {
        return Mission::where('created_at', '>=', now()->startOfMonth())->count();
    }

    private function exigerAJour(?Abonnement $a): void
    {
        if ($a?->etat() === 'ECHU') {
            throw ValidationException::withMessages(['abonnement' => ["Votre abonnement est échu depuis le {$a->fin->format('d/m/Y')} : aucun nouveau compte ni nouvelle mission jusqu’à son règlement. Les dossiers en cours restent ouverts."]]);
        }
    }

    // ── Côté exploitant (contexte de la plateforme) ──

    /** Souscrit, ou change les conditions en cours sans toucher à la période déjà réglée. */
    public function souscrire(Organisation $organisation, Offre $offre, string $periodicite, int $essai, User $user): Abonnement
    {
        return DB::transaction(function () use ($organisation, $offre, $periodicite, $essai, $user) {
            Organisation::whereKey($organisation->id)->lockForUpdate()->firstOrFail();
            $conditions = [
                'offre_id' => $offre->id, 'offre_nom' => $offre->nom, 'periodicite' => $periodicite, 'prix' => $periodicite === 'ANNUEL' ? $offre->prix_annuel : $offre->prix_mensuel,
                'devise' => config('paiement.devise'), 'max_utilisateurs' => $offre->max_utilisateurs, 'max_missions' => $offre->max_missions, 'modules' => $offre->modules,
            ];
            $a = Abonnement::where('organisation_id', $organisation->id)->where('statut', '!=', 'RESILIE')->first();
            if ($a === null) {
                // Sans essai, rien n'est encore couvert : la première échéance court dès aujourd'hui.
                $a = Abonnement::create($conditions + [
                    'organisation_id' => $organisation->id, 'statut' => $essai > 0 ? 'ESSAI' : 'ACTIF',
                    'debut' => today(), 'fin' => $essai > 0 ? today()->addDays($essai - 1) : today()->subDay(),
                ]);
            } else {
                $a->update($conditions);
                $a->echeances()->where('statut', 'A_REGLER')->update(['statut' => 'ANNULEE']);
            }
            $this->echeance($a);
            $this->tracer($user, 'SOUSCRIRE_ABONNEMENT', $a, ['offre' => $offre->code, 'periodicite' => $periodicite, 'prix' => $a->prix, 'essai_jours' => $essai]);

            return $a->refresh();
        });
    }

    /** Règlement constaté par l'exploitant : prolonge l'abonnement, une seule fois. */
    public function regler(EcheanceAbonnement $echeance, string $le, string $reference, User $user): Abonnement
    {
        return DB::transaction(function () use ($echeance, $le, $reference, $user) {
            $a = Abonnement::lockForUpdate()->findOrFail($echeance->abonnement_id);
            $echeance = EcheanceAbonnement::lockForUpdate()->findOrFail($echeance->id);
            if ($echeance->statut !== 'A_REGLER') {
                throw ValidationException::withMessages(['echeance' => [$echeance->statut === 'REGLEE' ? 'Cette échéance est déjà réglée.' : 'Cette échéance est annulée.']]);
            }
            $echeance->update(['statut' => 'REGLEE', 'reglee_le' => $le, 'reference' => $reference, 'reglee_par_nom' => $user->name]);
            $a->update(['statut' => 'ACTIF', 'fin' => $echeance->au]);
            $this->echeance($a);
            $this->tracer($user, 'REGLER_ECHEANCE', $a, ['du' => $echeance->du->toDateString(), 'au' => $echeance->au->toDateString(), 'montant' => $echeance->montant, 'reference' => $reference]);

            return $a->refresh();
        });
    }

    public function resilier(Abonnement $a, string $motif, User $user): Abonnement
    {
        return DB::transaction(function () use ($a, $motif, $user) {
            $a = Abonnement::lockForUpdate()->findOrFail($a->id);
            if ($a->statut === 'RESILIE') {
                throw ValidationException::withMessages(['abonnement' => ['Cet abonnement est déjà résilié.']]);
            }
            $a->echeances()->where('statut', 'A_REGLER')->update(['statut' => 'ANNULEE']);
            $a->update(['statut' => 'RESILIE', 'resilie_le' => now(), 'motif_resiliation' => $motif]);
            $this->tracer($user, 'RESILIER_ABONNEMENT', $a, ['motif' => $motif]);

            return $a;
        });
    }

    /** Prochaine période à régler, dès que la fin approche. Répétable. */
    public function echeance(Abonnement $a): ?EcheanceAbonnement
    {
        $du = $a->fin->copy()->addDay();
        if ($a->statut === 'RESILIE' || $du->gt(today()->addDays((int) config('plateforme.abonnement.preavis_jours')))
            || $a->echeances()->where('du', $du->toDateString())->where('statut', '!=', 'ANNULEE')->exists()) {
            return null;
        }

        return EcheanceAbonnement::create([
            'organisation_id' => $a->organisation_id, 'abonnement_id' => $a->id, 'montant' => $a->prix, 'devise' => $a->devise,
            // addMonthNoOverflow : le 31 janvier mène au 27 février, jamais en mars.
            'du' => $du, 'au' => ($a->periodicite === 'ANNUEL' ? $du->copy()->addYearNoOverflow() : $du->copy()->addMonthNoOverflow())->subDay(),
        ]);
    }

    public function tracer(User $user, string $action, Abonnement $a, array $donnees): void
    {
        Contexte::avecPlateformeSeule(fn () => AuditService::log($user, $action, 'abonnement', $a->id, ['code' => Organisation::whereKey($a->organisation_id)->value('code')] + $donnees));
    }
}
