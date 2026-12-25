<?php

namespace App\Services;

use App\Models\Demande;
use App\Models\Depense;
use App\Models\EtatPaiement;
use App\Models\Liquidation;
use App\Models\Mission;
use App\Models\OrdreMission;
use App\Models\User;
use App\Support\Permissions;
use App\Support\PieceJointe;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Dépenses réelles et liquidation d'un ordre.
 *
 *   dépense SOUMISE ──vérification──▶ ACCEPTEE | REFUSEE
 *                   └─ au-delà du budget ─▶ A_AUTORISER ──autre personne──▶ ACCEPTEE | REFUSEE
 *   rapport validé + dépenses décidées + avance réglée ─▶ liquidation préparée ─▶ validée
 *
 * Solde = indemnités + frais retenus − avance versée. La validation le reporte dans le RELIQUAT
 * de l'ordre, selon la règle déjà en vigueur : l'avance engagée ne bouge plus, le reliquat absorbe
 * l'écart, et devient un trop-perçu s'il est négatif. Le paiement garde son circuit : preuve de
 * mission acceptée, état des reliquats signé, puis fichier de l'opérateur.
 */
class LiquidationService
{
    public function __construct(
        private readonly MissionService $missions,
        private readonly CalculIndemniteService $calcul,
        private readonly NotificationService $notifications,
        private readonly ChangeService $change,
        private readonly BailleurService $bailleurs,
    ) {}

    // ── Dépenses ──

    /** @param  array<string,mixed>  $data  `montant`, ou `devise` et `montant_origine` pour une dépense en devise étrangère */
    public function declarer(OrdreMission $ordre, array $data, ?UploadedFile $fichier, User $user): Depense
    {
        $devise = $data['devise'] ?? null;
        $origine = $data['montant_origine'] ?? null;
        unset($data['devise'], $data['montant_origine']);
        if ($devise !== null) {
            $data = $this->change->convertir($devise, (string) $origine, $data['date_depense']) + $data;
        }
        $creer = function (array $piece = []) use ($ordre, $data, $user) {
            $this->exigerDepensesOuvertes($ordre);
            if ($piece !== [] && Depense::where('empreinte', $piece['empreinte'])->where('statut', '!=', 'REFUSEE')->exists()) {
                throw ValidationException::withMessages(['fichier' => ['Cette pièce justifie déjà une autre dépense.']]);
            }
            $depense = Depense::create($data + $piece + ['ordre_mission_id' => $ordre->id, 'mission_id' => $ordre->mission_id, 'saisie_par_nom' => $user->name]);
            AuditService::log($user, 'CREATE_DEPENSE', 'depense', $depense->id, $depense->only(['nature', 'libelle', 'montant', 'devise_origine', 'montant_origine', 'taux', 'empreinte']) + ['reference_om' => $ordre->reference_om]);

            return [$depense->refresh(), null];
        };
        $depense = $fichier !== null ? PieceJointe::ranger($fichier, "depenses/{$ordre->id}", $creer) : DB::transaction(fn () => $creer())[0];
        $this->notifications->depenseDeclaree($depense);

        return $depense;
    }

    /** Une dépense encore à examiner se retire ; décidée, elle reste au dossier. */
    public function retirer(Depense $depense, User $user): void
    {
        $chemin = DB::transaction(function () use ($depense, $user) {
            $this->exigerDepensesOuvertes($depense->ordreMission);
            $depense = Depense::lockForUpdate()->findOrFail($depense->id);
            if ($depense->statut !== 'SOUMISE') {
                throw ValidationException::withMessages(['depense' => ['Cette dépense a déjà été examinée : elle reste au dossier.']]);
            }
            $depense->delete();
            AuditService::log($user, 'DELETE_DEPENSE', 'depense', $depense->id, $depense->only(['nature', 'libelle', 'montant']));

            return $depense->chemin;
        });
        if ($chemin !== null) {
            Storage::disk('local')->delete($chemin);
        }
    }

    /** Vérification de la pièce : tout ou partie du montant. Au-delà du budget approuvé, une autre personne autorise. */
    public function verifier(Depense $depense, bool $accepte, ?int $montant, ?string $motif, User $user, ?string $horsBailleur = null): Depense
    {
        $depense = DB::transaction(function () use ($depense, $accepte, $montant, $motif, $user, $horsBailleur) {
            $this->exigerDepensesOuvertes($depense->ordreMission);
            $this->exigerTiers($depense->mission, $user);
            $depense = Depense::lockForUpdate()->findOrFail($depense->id);
            // Une décision se revoit tant que la liquidation n'est pas préparée.
            $retenu = $accepte ? ($montant ?? $depense->montant) : 0;
            if ($accepte && ($retenu < 1 || $retenu > $depense->montant)) {
                throw ValidationException::withMessages(['montant_retenu' => ['Le montant retenu va de 1 au montant déclaré.']]);
            }
            if ($retenu !== $depense->montant && blank($motif)) {
                throw ValidationException::withMessages(['motif' => ['Expliquez à la personne ce qui n’est pas retenu.']]);
            }
            $budget = $this->budget($depense->mission);
            $dejaRetenu = $this->fraisMission($depense->mission, $depense->id);
            $depense->update([
                'statut' => match (true) {
                    ! $accepte => 'REFUSEE', $dejaRetenu + $retenu > $budget => 'A_AUTORISER', default => 'ACCEPTEE'
                },
                'montant_retenu' => $retenu, 'motif' => $motif, 'verifiee_par' => $user->id, 'verifiee_par_nom' => $user->name, 'verifiee_le' => now(),
                'autorisee_par_nom' => null, 'autorisee_le' => null, 'motif_autorisation' => null,
            ] + ($accepte ? $this->bailleurs->charge($depense, $horsBailleur) : ['charge' => null, 'charge_motif' => null]));
            AuditService::log($user, 'CHECK_DEPENSE', 'depense', $depense->id, $depense->only(['statut', 'montant', 'montant_retenu', 'motif', 'charge']) + ['budget' => $budget]);

            return $depense;
        });
        $depense->statut === 'A_AUTORISER' ? $this->notifications->depassementAAutoriser($depense) : $this->notifications->depenseDecidee($depense);

        return $depense;
    }

    /** Dépassement du budget approuvé : décision motivée d'une autre personne que le vérificateur. */
    public function autoriser(Depense $depense, bool $accorde, string $motif, User $user): Depense
    {
        $depense = DB::transaction(function () use ($depense, $accorde, $motif, $user) {
            $this->exigerDepensesOuvertes($depense->ordreMission);
            $this->exigerTiers($depense->mission, $user);
            $depense = Depense::lockForUpdate()->findOrFail($depense->id);
            if ($depense->statut !== 'A_AUTORISER') {
                throw ValidationException::withMessages(['depense' => ['Cette dépense n’attend pas d’autorisation.']]);
            }
            if ($depense->verifiee_par === $user->id) {
                throw ValidationException::withMessages(['valideur' => ['Vous avez vérifié cette dépense : l’autorisation du dépassement revient à une autre personne.']]);
            }
            $depense->update([
                'statut' => $accorde ? 'ACCEPTEE' : 'REFUSEE', 'montant_retenu' => $accorde ? $depense->montant_retenu : 0,
                'autorisee_par_nom' => $user->name, 'autorisee_le' => now(), 'motif_autorisation' => $motif,
            ]);
            AuditService::log($user, 'AUTHORIZE_DEPENSE', 'depense', $depense->id, $depense->only(['statut', 'montant_retenu', 'motif_autorisation']));

            return $depense;
        });
        $this->notifications->depenseDecidee($depense);

        return $depense;
    }

    // ── Liquidation ──

    /**
     * Compte de l'ordre à cet instant, et ce qui empêche encore de le liquider.
     *
     * Une mission plus courte que prévu réduit d'autant les jours payés ; plus longue, elle
     * n'ajoute rien : seul un avenant approuvé étend l'autorisation.
     *
     * @return array{jours_prevus:int, jours_realises:?int, jours_proposes:int, jours_retenus:int, lignes_prevues:array<int,mixed>, indemnites:int, frais:int, total:int, avance:int, solde:int, budget:int, frais_mission:int, obstacles:list<string>}
     */
    public function compte(OrdreMission $ordre, ?int $jours = null): array
    {
        $mission = $ordre->mission;
        $rapport = $mission->rapport;
        $prevus = (int) $ordre->nb_jours;
        $duree = $this->calcul->nbJours($mission->date_depart, $mission->date_retour);
        $realises = $rapport?->depart_reel && $rapport->retour_reel ? $this->calcul->nbJours($rapport->depart_reel, $rapport->retour_reel) : null;
        $proposes = $realises === null ? $prevus : max(0, $prevus - max(0, $duree - $realises));
        $retenus = $jours ?? $proposes;

        $lignes = $ordre->lignes_per_diem ?? [];
        $indemnites = (int) $ordre->montant_total - (int) $ordre->frais_retenus - (array_sum(array_column($lignes, 'montant')) - array_sum(array_column(self::limiter($lignes, $retenus), 'montant')));
        $frais = (int) $ordre->depenses()->where('statut', 'ACCEPTEE')->sum('montant_retenu');
        $avance = (int) $ordre->versements()->where('type', 'AVANCE')->where('statut', 'CONFIRME')->sum('montant');
        $pendantes = $ordre->depenses()->whereIn('statut', ['SOUMISE', 'A_AUTORISER'])->count();

        return [
            'jours_prevus' => $prevus, 'jours_realises' => $realises, 'jours_proposes' => $proposes, 'jours_retenus' => $retenus, 'duree_prevue' => $duree, 'lignes_prevues' => $lignes,
            'indemnites' => $indemnites, 'frais' => $frais, 'total' => $indemnites + $frais, 'avance' => $avance, 'solde' => $indemnites + $frais - $avance,
            'budget' => $this->budget($mission), 'frais_mission' => $this->fraisMission($mission),
            'obstacles' => array_values(array_filter([
                $rapport?->statut !== 'VALIDE' ? 'Le rapport de mission n’est pas encore validé.' : null,
                $pendantes > 0 ? "{$pendantes} dépense(s) attendent une décision." : null,
                ! $this->avanceReglee($ordre) ? 'L’avance n’est pas encore réglée : validez l’état des avances et confirmez son paiement.' : null,
            ])),
        ];
    }

    /** Premières journées des lignes de per diem, au taux de l'ordre signé. */
    private static function limiter(array $lignes, int $jours): array
    {
        $gardees = [];
        foreach ($lignes as $l) {
            $n = min($jours, (int) $l['nb_jours']);
            $jours -= $n;
            if ($n > 0) {
                $gardees[] = ['nb_jours' => $n, 'montant' => $n * (int) $l['taux']] + $l;
            }
        }

        return $gardees;
    }

    public function preparer(OrdreMission $ordre, ?int $jours, ?string $observation, User $user): Liquidation
    {
        $liquidation = DB::transaction(function () use ($ordre, $jours, $observation, $user) {
            [$mission, $ordre] = $this->verrouiller($ordre);
            $this->exigerTiers($mission, $user);
            if ($ordre->liquidation()->exists()) {
                throw ValidationException::withMessages(['liquidation' => ['Cet ordre a déjà une liquidation en cours ou validée.']]);
            }
            $compte = $this->compte($ordre, $jours);
            if ($compte['obstacles'] !== []) {
                throw ValidationException::withMessages(['liquidation' => $compte['obstacles']]);
            }
            if ($compte['jours_retenus'] > $compte['jours_prevus']) {
                throw ValidationException::withMessages(['jours_retenus' => ["L’ordre autorise {$compte['jours_prevus']} jour(s) : au-delà, il aurait fallu un avenant."]]);
            }
            if (($compte['jours_retenus'] !== $compte['jours_proposes'] || $compte['jours_realises'] > $compte['duree_prevue']) && blank($observation)) {
                throw ValidationException::withMessages(['observation' => ["Le rapport indique {$compte['jours_realises']} jour(s) de mission pour {$compte['duree_prevue']} prévu(s) : expliquez les {$compte['jours_retenus']} jour(s) retenu(s)."]]);
            }
            $liquidation = Liquidation::create(array_diff_key($compte, array_flip(['budget', 'frais_mission', 'obstacles', 'jours_proposes', 'duree_prevue'])) + [
                'mission_id' => $mission->id, 'ordre_mission_id' => $ordre->id, 'observation' => $observation,
                'preparee_par' => $user->id, 'preparee_par_nom' => $user->name, 'preparee_le' => now(),
            ]);
            AuditService::log($user, 'PREPARE_LIQUIDATION', 'liquidation', $liquidation->id, $liquidation->only(['total', 'avance', 'solde']) + ['reference_om' => $ordre->reference_om]);

            return $liquidation->refresh();
        });
        $this->notifications->liquidationAValider($liquidation);

        return $liquidation;
    }

    /** Validation par une autre personne : le solde devient le reliquat de l'ordre. */
    public function decider(Liquidation $liquidation, bool $valide, ?string $commentaire, User $user): Liquidation
    {
        $liquidation = DB::transaction(function () use ($liquidation, $valide, $commentaire, $user) {
            [$mission, $ordre] = $this->verrouiller($liquidation->ordreMission);
            $this->exigerTiers($mission, $user);
            $liquidation = Liquidation::lockForUpdate()->findOrFail($liquidation->id);
            if ($liquidation->statut !== 'A_VALIDER') {
                throw ValidationException::withMessages(['liquidation' => ['Cette liquidation n’attend pas de décision.']]);
            }
            if ($liquidation->preparee_par === $user->id) {
                throw ValidationException::withMessages(['valideur' => ['Vous avez préparé cette liquidation : sa validation revient à une autre personne.']]);
            }
            if (! $valide && blank($commentaire)) {
                throw ValidationException::withMessages(['commentaire' => ['Indiquez ce qu’il faut corriger.']]);
            }

            $le = now()->startOfSecond();
            $champs = ['decidee_par' => $user->id, 'decidee_par_nom' => $user->name, 'decidee_par_fonction' => $user->fonction ?: (Permissions::LIBELLES[$user->role] ?? null), 'decidee_le' => $le, 'commentaire' => $commentaire];
            if ($valide) {
                // Ce qui est validé est ce qui a été préparé : un ordre modifié entre-temps renvoie en préparation.
                $compte = $this->compte($ordre, $liquidation->jours_retenus);
                foreach (['jours_prevus', 'indemnites', 'frais', 'avance', 'solde'] as $c) {
                    if ($compte[$c] !== $liquidation->{$c}) {
                        throw ValidationException::withMessages(['liquidation' => ['Les montants de l’ordre ont changé depuis la préparation : renvoyez la liquidation pour qu’elle soit refaite.']]);
                    }
                }
                $this->missions->liquider($ordre, self::limiter($ordre->lignes_per_diem ?? [], $liquidation->jours_retenus), $liquidation->jours_retenus, $liquidation->indemnites, $liquidation->frais);
                $champs['sceau'] = $this->sceller($liquidation, $user->id, $le->toISOString());
            }
            $liquidation->update($champs + ['statut' => $valide ? 'VALIDEE' : 'RENVOYEE']);
            // Exclus ou retenu : le brouillon de l'état des reliquats suit la décision.
            DB::afterCommit(fn () => app(EtatPaiementService::class)->synchroniser($mission->id));
            AuditService::log($user, $valide ? 'VALIDATE_LIQUIDATION' : 'RETURN_LIQUIDATION', 'liquidation', $liquidation->id,
                array_filter(['reference_om' => $ordre->reference_om, 'solde' => $liquidation->solde, 'motif' => $commentaire], fn ($v) => $v !== null));

            return $liquidation;
        });
        $this->notifications->liquidationDecidee($liquidation);

        return $liquidation;
    }

    /** Revenir sur une liquidation validée, tant que son solde n'est ni signé dans un état, ni payé, ni recouvré. */
    public function annuler(Liquidation $liquidation, string $motif, User $user): Liquidation
    {
        return DB::transaction(function () use ($liquidation, $motif, $user) {
            [$mission, $ordre] = $this->verrouiller($liquidation->ordreMission);
            $this->exigerTiers($mission, $user);
            $liquidation = Liquidation::lockForUpdate()->findOrFail($liquidation->id);
            if ($liquidation->statut !== 'VALIDEE') {
                throw ValidationException::withMessages(['liquidation' => ['Seule une liquidation validée s’annule.']]);
            }
            $etat = EtatPaiement::where('mission_id', $mission->id)->where('tranche', EtatPaiement::TRANCHE_RELIQUAT)->lockForUpdate()->first();
            if ($etat !== null && $etat->statut !== 'REJETE') {
                throw ValidationException::withMessages(['etat' => ['L’état des reliquats est établi : rejetez-le avant d’annuler cette liquidation.']]);
            }
            $lignes = $liquidation->lignes_prevues ?? [];
            $retire = array_sum(array_column($lignes, 'montant')) - array_sum(array_column($ordre->lignes_per_diem ?? [], 'montant'));
            $this->missions->liquider($ordre, $lignes, $liquidation->jours_prevus, $liquidation->indemnites + $retire, 0);
            $liquidation->update(['statut' => 'ANNULEE', 'commentaire' => $motif]);
            AuditService::log($user, 'CANCEL_LIQUIDATION', 'liquidation', $liquidation->id, ['reference_om' => $ordre->reference_om, 'motif' => $motif]);

            return $liquidation;
        });
    }

    public function intacte(Liquidation $l): bool
    {
        return $l->sceau !== null && hash_equals($l->sceau, $this->sceller($l, (int) $l->decidee_par, $l->decidee_le->toISOString()));
    }

    /** Autres frais prévus dans la dernière demande approuvée (avenant compris). */
    public function budget(Mission $mission): int
    {
        return (int) Demande::where('mission_id', $mission->id)->where('statut', 'APPROUVEE')->orderByDesc('id')->value('autres_frais');
    }

    /** Frais déjà retenus dans la mission, tous ordres confondus. */
    public function fraisMission(Mission $mission, ?int $sauf = null): int
    {
        return (int) Depense::where('mission_id', $mission->id)->where('statut', 'ACCEPTEE')->when($sauf, fn ($q) => $q->where('id', '!=', $sauf))->sum('montant_retenu');
    }

    // ── Règles ──

    /** Avance due et payée, ou aucune avance à payer sur un ordre dont le circuit est bouclé. */
    private function avanceReglee(OrdreMission $ordre): bool
    {
        return in_array($ordre->statut, ['VALIDE', 'SOLDE'], true) && $ordre->avanceReglee();
    }

    /** À appeler dans une transaction. Les dépenses se figent dès que la liquidation est préparée. */
    private function exigerDepensesOuvertes(OrdreMission $ordre): void
    {
        [$mission, $ordre] = $this->verrouiller($ordre);
        if ($ordre->liquidation()->exists()) {
            throw ValidationException::withMessages(['depense' => ['La liquidation de cet ordre est préparée : les dépenses ne changent plus, sauf si elle est renvoyée.']]);
        }
    }

    /** @return array{0:Mission,1:OrdreMission} toujours la mission d'abord, comme la génération d'un lot */
    private function verrouiller(OrdreMission $ordre): array
    {
        $mission = Mission::lockForUpdate()->findOrFail($ordre->mission_id);
        $mission->exigerEnVigueur();
        if (! $mission->estInterne()) {
            throw ValidationException::withMessages(['mission' => ['Cette mission est reprise d’un système externe : ses frais et sa liquidation y restent traités.']]);
        }
        $ordre = OrdreMission::lockForUpdate()->findOrFail($ordre->id)->setRelation('mission', $mission);
        if (in_array($ordre->statut, ['REJETE', 'ANNULE'], true)) {
            throw ValidationException::withMessages(['ordre' => ['Cet ordre de mission n’est plus en vigueur.']]);
        }

        return [$mission, $ordre];
    }

    private function exigerTiers(Mission $mission, User $user): void
    {
        if ($mission->comprend($user)) {
            throw ValidationException::withMessages(['valideur' => ['Vous prenez part à cette mission : ses comptes reviennent à une autre personne.']]);
        }
    }

    private function sceller(Liquidation $l, int $user, string $le): string
    {
        return hash_hmac('sha256', implode('|', [
            $l->id, $l->ordre_mission_id, $l->jours_prevus, $l->jours_realises, $l->jours_retenus, $l->indemnites, $l->frais, $l->total, $l->avance, $l->solde, $l->observation, $l->preparee_par_nom, $user, $le,
            Depense::where('ordre_mission_id', $l->ordre_mission_id)->where('statut', 'ACCEPTEE')->orderBy('id')->get(['id', 'montant_retenu', 'empreinte'])->map(fn ($d) => "{$d->id}:{$d->montant_retenu}:{$d->empreinte}")->implode(','),
        ]), (string) config('app.key'));
    }
}
