<?php

namespace App\Services;

use App\Jobs\ExecuterInstructionJob;
use App\Jobs\SuivreInstructionJob;
use App\Models\ConnexionPaiement;
use App\Models\EvenementPaiement;
use App\Models\InstructionPaiement;
use App\Models\LotPaiement;
use App\Models\OrdreMission;
use App\Models\User;
use App\Models\Versement;
use App\Services\Paiement\Prestataires\Connecteur;
use App\Services\Paiement\Prestataires\Notification;
use App\Services\Paiement\Prestataires\PrestataireInjoignable;
use App\Services\Paiement\Prestataires\PrestataireRefus;
use App\Services\Paiement\Prestataires\Prestataires;
use App\Services\Paiement\Prestataires\Reponse;
use App\Support\Pays;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Transmission d'un lot généré au prestataire de paiement, et suivi de chaque versement.
 *
 * Une personne transmet ; le prestataire exécute ; l'application enregistre ce qu'il répond.
 * Jamais deux paiements pour un versement, quels que soient les appels répétés et les réponses
 * perdues :
 *   - un lot transmis ne se transmet, ne se régénère et ne se confirme plus à la main ;
 *   - un versement n'a qu'UNE instruction en vie ou réglée (index unique en base) ;
 *   - l'heure de l'ordre s'écrit en base AVANT de le donner, et ne se réécrit pas : après une
 *     coupure, on CONSULTE le prestataire, on ne redonne jamais l'ordre ;
 *   - un délai dépassé rend l'instruction INCERTAINE, pas échouée.
 *
 * Aucun appel réseau n'a lieu dans une transaction. Ordre des verrous : lot, instruction, versement.
 */
class TransmissionService
{
    /** Attente avant la prochaine consultation, en minutes, selon le nombre déjà faites. */
    private const ATTENTES = [1, 2, 5, 10, 30, 60, 240];

    /** Un échange plus vieux que cela a été interrompu (minutes). */
    private const ECHANGE_MAX = 10;

    public function __construct(private readonly LotPaiementService $lots, private readonly NotificationService $notifications) {}

    // ── Décision humaine ──

    /** Répéter l'appel rend le même lot : rien n'est transmis deux fois. */
    public function transmettre(LotPaiement $lot, User $user): LotPaiement
    {
        [$lot, $ids] = DB::transaction(function () use ($lot, $user) {
            $lot = LotPaiement::lockForUpdate()->findOrFail($lot->id);
            if ($lot->statut === 'TRANSMIS') {
                return [$lot, []];
            }
            if ($lot->statut !== 'GENERE') {
                throw ValidationException::withMessages(['lot' => ["Ce lot est au statut « {$lot->statut} » : seul un lot généré se transmet."]]);
            }
            app(AbonnementService::class)->exigerModule('PAIEMENT_PRESTATAIRE');
            LotPaiementService::exigerOperateurActif($lot->operateur);
            $connexion = $this->connexion($lot->operateur);

            $versements = Versement::with('ordreMission.agent')->where('lot_id', $lot->id)->where('statut', 'GENERE')->orderBy('id')->lockForUpdate()->get();
            $this->lots->exigerPayeurNonBeneficiaire($versements, $user, 'sa transmission');
            if ($connexion->double_controle && $lot->genere_par === $user->id) {
                throw ValidationException::withMessages(['payeur' => ['Vous avez généré ce lot : sa transmission revient à une autre personne.']]);
            }
            $this->exigerLotFidele($lot, $versements);

            $ids = $versements->map(fn (Versement $v) => $this->creer($lot, $v, $connexion, $user)->id)->all();
            $lot->update(['statut' => 'TRANSMIS', 'transmis_le' => now(), 'transmis_par' => $user->id, 'transmis_par_nom' => $user->name, 'prestataire' => $connexion->prestataire]);
            AuditService::log($user, 'TRANSMIT_LOT', 'lot_paiement', $lot->id, [
                'prestataire' => $connexion->prestataire, 'environnement' => $connexion->environnement,
                'nb_lignes' => count($ids), 'montant_total' => $lot->montant_total,
            ]);

            return [$lot, $ids];
        });

        foreach ($ids as $id) {
            ExecuterInstructionJob::dispatch($id);
        }

        return $lot->refresh();
    }

    /**
     * Renonce à une instruction qui n'aboutit pas, pour rendre le versement payable. Seulement si
     * le prestataire confirme que l'argent n'est pas parti.
     */
    public function abandonner(InstructionPaiement $i, string $motif, User $user): InstructionPaiement
    {
        $this->lots->exigerPayeurNonBeneficiaire([$i->versement], $user, 'l’abandon de cette instruction');
        if ($i->terminee()) {
            throw ValidationException::withMessages(['instruction' => ['Cette instruction est terminée.']]);
        }
        if ($i->ordonnee_le === null) {
            // Rien n'a pu partir : l'ordre n'a jamais été donné, et ne pourra plus l'être.
            return $this->clore($i, 'ANNULEE', $motif, $user);
        }
        if ($i->ordonnee_le->gt(now()->subMinutes((int) config('paiement.abandon_apres')))) {
            throw ValidationException::withMessages(['instruction' => ['L’ordre de paiement vient de partir : attendez '.config('paiement.abandon_apres').' minutes avant de l’abandonner.']]);
        }

        try {
            $connecteur = $this->connecteur($i);
            $reponse = $connecteur->consulter($i);
            if ($reponse->statut === Reponse::EN_ATTENTE) {
                $connecteur->retirer($i);
                $reponse = $connecteur->consulter($i);
            }
        } catch (PrestataireInjoignable|PrestataireRefus $e) {
            throw ValidationException::withMessages(['instruction' => ["Le prestataire n’a pas pu confirmer que rien n’est payé : {$e->getMessage()} Réessayez plus tard."]]);
        }
        if ($reponse->statut === Reponse::INTROUVABLE) {
            return $this->clore($i, 'ECHOUEE', $motif, $user);
        }
        $i = $this->appliquer($i, $reponse, 'CONSULTATION');
        if (! $i->terminee()) {
            throw ValidationException::withMessages(['instruction' => ['Le prestataire traite encore ce paiement : il ne peut pas être abandonné.']]);
        }

        return $i;
    }

    // ── Échanges avec le prestataire (tâches de fond) ──

    /** Donne l'ordre de payer, une seule fois. Sans effet si l'instruction n'est plus à transmettre. */
    public function executer(InstructionPaiement $i): InstructionPaiement
    {
        if ($i->statut !== 'PREPAREE' || ! $this->peutPayer($i) || ! $this->prendre($i)) {
            return $i->refresh();
        }

        try {
            $connecteur = $this->connecteur($i);
            $reference = $connecteur->preparer($i);
        } catch (PrestataireInjoignable $e) {
            return $this->reporter($i, $e->getMessage());
        } catch (PrestataireRefus $e) {
            return $this->clore($i, 'ECHOUEE', $e->getMessage());
        }

        // Point de non-retour, écrit avant l'ordre : une coupure ensuite ne conduit qu'à consulter.
        $pris = InstructionPaiement::whereKey($i->id)->where('statut', 'TRANSMISE')->where('tentative', $i->tentative)->whereNull('ordonnee_le')
            ->update(['reference_prestataire' => $reference, 'ordonnee_le' => now(), 'prochaine_verif_le' => now()->addMinute()]);
        $i->refresh();
        if ($pris !== 1) {
            return $i;
        }

        try {
            $i = $this->appliquer($i, $connecteur->ordonner($i), 'ENVOI');
        } catch (PrestataireInjoignable $e) {
            $i = $this->douter($i, $e->getMessage());
        } catch (PrestataireRefus $e) {
            // L'ordre est refusé : l'opération préparée ne doit pas pouvoir partir plus tard.
            try {
                $connecteur->retirer($i);
            } catch (PrestataireInjoignable|PrestataireRefus) {
            }

            return $this->clore($i, 'ECHOUEE', $e->getMessage());
        }
        if (! $i->terminee()) {
            SuivreInstructionJob::dispatch($i->id)->delay(now()->addSeconds(20));
        }

        return $i;
    }

    /** Relit l'état d'une instruction chez le prestataire. N'ordonne jamais rien. */
    public function suivre(InstructionPaiement $i, string $source = 'CONSULTATION'): InstructionPaiement
    {
        if ($i->ordonnee_le === null || $i->statut === 'REUSSIE') {
            return $i;
        }
        try {
            return $this->appliquer($i, $this->connecteur($i)->consulter($i), $source);
        } catch (PrestataireInjoignable|PrestataireRefus $e) {
            // Même un refus ne dit rien du paiement : une clé changée n'annule pas un ordre donné.
            return $i->terminee() ? $i : $this->douter($i, $e->getMessage());
        }
    }

    /** Passage planifié : reprend ce qui a été interrompu et relit ce qui reste en suspens. */
    public function reprendre(): int
    {
        $limite = now()->subMinutes(self::ECHANGE_MAX);
        $nombre = 0;

        // Échange coupé AVANT l'ordre : aucun argent n'a pu partir, l'instruction se représente.
        InstructionPaiement::where('statut', 'TRANSMISE')->whereNull('ordonnee_le')->where('transmise_le', '<', $limite)
            ->update(['statut' => 'PREPAREE', 'prochaine_verif_le' => now()]);

        InstructionPaiement::where('statut', 'PREPAREE')
            ->where(fn ($q) => $q->where('prochaine_verif_le', '<=', now())->orWhere(fn ($r) => $r->whereNull('prochaine_verif_le')->where('created_at', '<', $limite)))
            ->orderBy('id')->pluck('id')->each(function (int $id) use (&$nombre) {
                ExecuterInstructionJob::dispatch($id);
                $nombre++;
            });
        InstructionPaiement::enSuspens()->whereNotNull('ordonnee_le')->where('prochaine_verif_le', '<=', now())
            ->orderBy('id')->pluck('id')->each(function (int $id) use (&$nombre) {
                SuivreInstructionJob::dispatch($id);
                $nombre++;
            });

        return $nombre;
    }

    /**
     * Notification authentifiée : enregistrée une fois, puis l'état se relit chez le prestataire.
     * Son contenu ne vaut jamais paiement.
     */
    public function recevoir(ConnexionPaiement $connexion, Notification $n): bool
    {
        $i = $n->referencePrestataire === null && $n->reference === null ? null : InstructionPaiement::where('connexion_id', $connexion->id)
            ->where(fn ($q) => $q->when($n->reference, fn ($r) => $r->orWhere('reference', $n->reference))
                ->when($n->referencePrestataire, fn ($r) => $r->orWhere('reference_prestataire', $n->referencePrestataire)))->first();
        try {
            DB::transaction(fn () => EvenementPaiement::create([
                'connexion_id' => $connexion->id, 'instruction_id' => $i?->id, 'source' => 'NOTIFICATION',
                'evenement' => $n->evenement, 'nom' => $n->nom, 'detail' => $i === null ? 'Sans instruction correspondante.' : null,
            ]));
        } catch (UniqueConstraintViolationException) {
            return false;
        }
        if ($i !== null) {
            SuivreInstructionJob::dispatch($i->id);
        }

        return true;
    }

    // ── Écritures ──

    private function creer(LotPaiement $lot, Versement $v, ConnexionPaiement $c, User $user): InstructionPaiement
    {
        $i = InstructionPaiement::create([
            'lot_id' => $lot->id, 'versement_id' => $v->id, 'connexion_id' => $c->id, 'prestataire' => $c->prestataire, 'environnement' => $c->environnement,
            'reference' => 'PAY-'.now()->format('Ymd').'-'.Str::upper(Str::random(12)), 'cle_idempotence' => (string) Str::uuid(),
            'beneficiaire' => $v->ordreMission->agent->nom_complet, 'operateur' => $v->operateur, 'telephone' => $v->telephone,
            'montant' => $v->montant, 'devise' => Pays::devise(), 'transmis_par_nom' => $user->name,
        ]);
        $this->consigner($i->refresh(), 'DECISION', 'transmission', null, null, $user->name);

        return $i;
    }

    /** Réserve l'échange : deux tâches simultanées sur la même instruction, une seule continue. */
    private function prendre(InstructionPaiement $i): bool
    {
        $pris = InstructionPaiement::whereKey($i->id)->where('statut', 'PREPAREE')
            ->update(['statut' => 'TRANSMISE', 'transmise_le' => now(), 'tentative' => DB::raw('tentative + 1')]);

        $i->refresh();

        return $pris === 1;
    }

    /** Injoignable avant l'ordre : rien n'est parti, un nouvel essai est sans risque. */
    private function reporter(InstructionPaiement $i, string $motif): InstructionPaiement
    {
        InstructionPaiement::whereKey($i->id)->where('statut', 'TRANSMISE')->where('tentative', $i->tentative)->whereNull('ordonnee_le')
            ->update(['statut' => 'PREPAREE', 'motif' => $motif, 'prochaine_verif_le' => now()->addMinutes(self::attente($i->tentative - 1))]);
        $this->consigner($i->refresh(), 'ENVOI', 'injoignable', 'TRANSMISE', $motif);

        return $i;
    }

    /** L'ordre est peut-être parti : on ne sait pas, et on le dit. */
    private function douter(InstructionPaiement $i, string $motif): InstructionPaiement
    {
        return DB::transaction(function () use ($i, $motif) {
            $i = InstructionPaiement::lockForUpdate()->findOrFail($i->id);
            if ($i->terminee()) {
                return $i;
            }
            $avant = $i->statut;
            $i->update(['statut' => 'INCERTAINE', 'motif' => $motif] + $this->prochaine($i));
            if ($avant !== 'INCERTAINE') {
                $this->consigner($i, 'CONSULTATION', 'sans réponse', $avant, $motif);
            }
            $this->alerterSiAncienne($i);

            return $i;
        });
    }

    /** Enregistre ce que dit le prestataire. Le répéter ne change rien. */
    private function appliquer(InstructionPaiement $i, Reponse $r, string $source): InstructionPaiement
    {
        [$i, $lot] = DB::transaction(function () use ($i, $r, $source) {
            $lot = LotPaiement::lockForUpdate()->findOrFail($i->lot_id);
            $i = InstructionPaiement::lockForUpdate()->findOrFail($i->id);
            $avant = $i->statut;
            if ($avant === 'REUSSIE' || ($i->terminee() && $r->statut !== Reponse::REUSSIE)) {
                return [$i, null];
            }
            if ($r->statut === Reponse::REUSSIE && $r->montant !== null && $r->montant !== $i->montant) {
                $this->alerter($i, "Le prestataire annonce {$r->montant} au lieu de {$i->montant} : à vérifier avec lui.");
                $i->update(['statut' => $i->terminee() ? $avant : 'INCERTAINE'] + $this->prochaine($i));

                return [$i, null];
            }

            return match ($r->statut) {
                Reponse::REUSSIE => [$i, $this->regler($i, $lot, $r, $source, $avant)],
                Reponse::ECHOUEE => [$i, $this->echouer($i, $lot, 'ECHOUEE', $r->motif ?? 'Paiement refusé.', $source, $avant)],
                default => [$this->patienter($i, $r, $source, $avant), null],
            };
        });
        $this->annoncer($lot);

        return $i->refresh();
    }

    private function regler(InstructionPaiement $i, LotPaiement $lot, Reponse $r, string $source, string $avant): ?LotPaiement
    {
        $v = Versement::with('ordreMission')->lockForUpdate()->findOrFail($i->versement_id);
        // Réussite tardive d'une instruction donnée pour échouée : le versement a pu repartir ailleurs.
        if ($i->terminee() && ($v->statut !== 'EN_ATTENTE' || InstructionPaiement::where('versement_id', $v->id)->enVie()->exists())) {
            $this->alerter($i, 'Le prestataire déclare payée une instruction close sans paiement, et le versement est reparti ailleurs : double paiement possible.');

            return null;
        }
        $i->update([
            'statut' => 'REUSSIE', 'terminee_le' => now(), 'prochaine_verif_le' => null, 'motif' => null, 'alerte' => null,
            'reference_operateur' => $r->referenceOperateur,
        ]);
        $v->update([
            'statut' => 'CONFIRME', 'lot_id' => $lot->id, 'date_paiement' => now(),
            'reference_operateur' => Str::limit($i->prestataire.'-'.($r->referenceOperateur ?? $i->reference_prestataire ?? $i->reference), 80, ''),
        ]);
        OrdreMission::solderSiRegle($v->ordre_mission_id);
        $this->consigner($i, $source, 'payé', $avant);
        AuditService::log(null, 'PAY_VERSEMENT', 'versement', $v->id, [
            'reference' => $i->reference, 'prestataire' => $i->prestataire, 'environnement' => $i->environnement, 'montant' => $i->montant,
        ]);

        // Réussite tardive : le lot avait été clos en erreur, il a finalement payé quelqu'un.
        if ($lot->statut === 'ERREUR') {
            $lot->update(['statut' => 'CONFIRME', 'confirme_le' => now(), 'confirme_par' => $lot->transmis_par]);
        }

        return $this->conclure($lot);
    }

    private function echouer(InstructionPaiement $i, LotPaiement $lot, string $statut, string $motif, string $source, string $avant, ?User $user = null): ?LotPaiement
    {
        $i->update(['statut' => $statut, 'terminee_le' => now(), 'prochaine_verif_le' => null, 'motif' => Str::limit($motif, 490)]);
        $v = Versement::with('ordreMission.agent')->lockForUpdate()->findOrFail($i->versement_id);
        if ($v->statut === 'GENERE' && $v->lot_id === $lot->id) {
            $this->lots->remettreAPayer($v, ['lot_id' => null]);
        }
        $this->consigner($i, $user ? 'DECISION' : $source, $statut === 'ANNULEE' ? 'annulé' : 'non payé', $avant, $motif, $user?->name);

        return $this->conclure($lot);
    }

    private function patienter(InstructionPaiement $i, Reponse $r, string $source, string $avant): InstructionPaiement
    {
        [$statut, $motif] = match ($r->statut) {
            Reponse::EN_COURS => ['EN_COURS', null],
            Reponse::EN_ATTENTE => ['INCERTAINE', 'Le prestataire a enregistré l’opération, mais ne l’a pas exécutée.'],
            default => ['INCERTAINE', 'Le prestataire ne retrouve pas cette opération.'],
        };
        $i->update(['statut' => $statut, 'motif' => $motif] + $this->prochaine($i));
        if ($statut !== $avant) {
            $this->consigner($i, $source, 'en suspens', $avant, $motif);
        }
        $this->alerterSiAncienne($i);

        return $i;
    }

    private function clore(InstructionPaiement $i, string $statut, string $motif, ?User $user = null): InstructionPaiement
    {
        [$i, $lot] = DB::transaction(function () use ($i, $statut, $motif, $user) {
            $lot = LotPaiement::lockForUpdate()->findOrFail($i->lot_id);
            $verrou = InstructionPaiement::lockForUpdate()->findOrFail($i->id);
            // L'ordre a été donné pendant que la personne annulait : on ne touche plus à rien.
            if ($verrou->terminee() || ($statut === 'ANNULEE' && $verrou->ordonnee_le !== null)) {
                throw ValidationException::withMessages(['instruction' => ['L’état de cette instruction vient de changer : rechargez la page.']]);
            }
            if ($user !== null) {
                AuditService::log($user, 'ABANDON_INSTRUCTION', 'instruction_paiement', $verrou->id, ['reference' => $verrou->reference, 'motif' => $motif]);
            }

            return [$verrou, $this->echouer($verrou, $lot, $statut, $motif, 'ENVOI', $verrou->statut, $user)];
        });
        $this->annoncer($lot);

        return $i->refresh();
    }

    /** Toutes les réponses sont là : le lot se clôt. Renvoie le lot s'il vient d'être clos. */
    private function conclure(LotPaiement $lot): ?LotPaiement
    {
        if ($lot->statut !== 'TRANSMIS' || InstructionPaiement::where('lot_id', $lot->id)->enSuspens()->exists()) {
            return null;
        }
        $regle = Versement::where('lot_id', $lot->id)->where('statut', 'CONFIRME')->exists();
        $lot->update($regle ? ['statut' => 'CONFIRME', 'confirme_le' => now(), 'confirme_par' => $lot->transmis_par] : ['statut' => 'ERREUR']);
        AuditService::log(null, $regle ? 'CONFIRM_LOT' : 'ERROR_LOT', 'lot_paiement', $lot->id, [
            'tranche' => $lot->tranche, 'operateur' => $lot->operateur, 'prestataire' => $lot->prestataire,
        ]);

        return $lot;
    }

    private function annoncer(?LotPaiement $lot): void
    {
        if ($lot === null) {
            return;
        }
        $lot->load('mission');
        if ($lot->statut === 'CONFIRME') {
            $this->notifications->lotConfirme($lot);
        }
        // Les échecs du dernier envoi de ce lot, dont le versement attend encore d'être payé.
        $echecs = InstructionPaiement::where('lot_id', $lot->id)->whereIn('statut', InstructionPaiement::SANS_PAIEMENT)
            ->whereHas('versement', fn ($v) => $v->where('statut', 'EN_ATTENTE'))->distinct()->count('versement_id');
        if ($echecs > 0) {
            $this->notifications->paiementsEchoues($lot, $echecs);
        }
    }

    // ── Gardes ──

    /**
     * Une instruction précédente, close sans paiement après un ordre donné, a-t-elle fini par
     * passer ? On le demande au prestataire avant de payer de nouveau ; sans réponse, on attend.
     *
     * @return bool vrai si l'on peut payer
     */
    private function peutPayer(InstructionPaiement $i): bool
    {
        $precedentes = InstructionPaiement::with('connexion')->where('versement_id', $i->versement_id)->where('id', '!=', $i->id)
            ->whereIn('statut', InstructionPaiement::SANS_PAIEMENT)->whereNotNull('ordonnee_le')->get();
        foreach ($precedentes as $p) {
            try {
                $r = $this->connecteur($p)->consulter($p);
            } catch (PrestataireInjoignable|PrestataireRefus $e) {
                $i->update(['motif' => "Vérification du paiement précédent impossible : {$e->getMessage()}", 'prochaine_verif_le' => now()->addMinutes(self::attente(++$i->verifications))]);

                return false;
            }
            if ($r->statut === Reponse::REUSSIE) {
                $this->clore($i, 'ANNULEE', "Déjà payé par l’instruction {$p->reference}.");
                $this->appliquer($p, $r, 'CONSULTATION');

                return false;
            }
            if ($r->statut === Reponse::EN_COURS) {
                $i->update(['motif' => "Le prestataire traite encore l’instruction précédente {$p->reference}.", 'prochaine_verif_le' => now()->addMinutes(self::attente(++$i->verifications))]);

                return false;
            }
        }

        return true;
    }

    private function connexion(string $operateur): ConnexionPaiement
    {
        $c = ConnexionPaiement::pour($operateur) ?? throw ValidationException::withMessages([
            'prestataire' => ["Aucun prestataire de paiement n’est actif pour {$operateur} : déposez le fichier, ou branchez un prestataire dans les Paramètres."],
        ]);
        if ($c->environnement === 'TEST' && ! Prestataires::testsAutorises()) {
            throw ValidationException::withMessages(['prestataire' => ['Cette connexion est un compte d’essai : elle ne paie personne.']]);
        }

        return $c;
    }

    /** Ce qui part est exactement ce qui a été généré, encore dû et encore autorisé. */
    private function exigerLotFidele(LotPaiement $lot, Collection $versements): void
    {
        $eligibles = Versement::eligiblesLot($lot->mission_id, $lot->tranche, $lot->operateur)->pluck('id');
        $fidele = $versements->isNotEmpty() && $versements->count() === $lot->nb_lignes && (int) $versements->sum('montant') === $lot->montant_total
            && $versements->pluck('id')->diff($eligibles)->isEmpty();
        // Reliquat : ce qui est déjà versé, plus ce qui part, ne dépasse pas le total de l'ordre.
        $depasse = $lot->tranche === 'RELIQUAT' && $versements->contains(fn (Versement $v) => $v->montant + (int) Versement::where('ordre_mission_id', $v->ordre_mission_id)
            ->where('statut', 'CONFIRME')->sum('montant') > (int) $v->ordreMission->montant_total);
        if (! $fidele || $depasse) {
            throw ValidationException::withMessages(['lot' => ['Le contenu de ce lot a changé depuis sa génération : régénérez-le avant de le transmettre.']]);
        }
    }

    private function connecteur(InstructionPaiement $i): Connecteur
    {
        try {
            return Prestataires::connecteur($i->connexion);
        } catch (DecryptException) {
            throw new PrestataireInjoignable('Les clés du prestataire sont illisibles : ressaisissez-les dans les Paramètres.');
        }
    }

    // ── Outils ──

    private static function attente(int $n): int
    {
        return self::ATTENTES[max(0, min($n, count(self::ATTENTES) - 1))];
    }

    /** @return array{verifications:int, prochaine_verif_le:mixed} */
    private function prochaine(InstructionPaiement $i): array
    {
        return ['verifications' => $i->verifications + 1, 'prochaine_verif_le' => now()->addMinutes(self::attente($i->verifications))];
    }

    private function alerterSiAncienne(InstructionPaiement $i): void
    {
        if ($i->alerte === null && $i->ordonnee_le?->lt(now()->subDay())) {
            $this->alerter($i, 'Aucune issue depuis plus de 24 heures : interrogez le prestataire avec cette référence.');
        }
    }

    private function alerter(InstructionPaiement $i, string $texte): void
    {
        if ($i->alerte === $texte) {
            return;
        }
        $i->update(['alerte' => $texte]);
        $this->consigner($i, 'CONSULTATION', 'alerte', $i->statut, $texte);
        DB::afterCommit(fn () => $this->notifications->paiementAVerifier($i));
    }

    private function consigner(InstructionPaiement $i, string $source, string $nom, ?string $avant, ?string $detail = null, ?string $par = null): void
    {
        EvenementPaiement::create([
            'connexion_id' => $i->connexion_id, 'instruction_id' => $i->id, 'source' => $source, 'nom' => $nom,
            'statut_avant' => $avant, 'statut_apres' => $i->statut, 'detail' => $detail === null ? null : Str::limit($detail, 490), 'par_nom' => $par,
        ]);
    }
}
