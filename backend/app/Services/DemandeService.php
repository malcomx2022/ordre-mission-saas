<?php

namespace App\Services;

use App\Models\Approbation;
use App\Models\Demande;
use App\Models\DemandeParticipant;
use App\Models\Mission;
use App\Models\OrdreMission;
use App\Models\User;
use App\Support\Compteur;
use App\Support\Permissions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Demande de mission : saisie, circuit d'approbation, puis création de la mission, des
 * ordres et de leurs documents.
 *
 *   BROUILLON ─soumettre▶ SOUMISE ─approuver (chaque étape)▶ APPROUVEE
 *                            ├─demander une correction▶ A_CORRIGER ─soumettre▶ SOUMISE (nouveau tour)
 *                            └─refuser▶ REFUSEE
 *
 * Un AVENANT est une demande rattachée à une mission : il repasse par le circuit, puis
 * modifie les dates, le lieu et l'itinéraire. Approuver autorise un DÉPLACEMENT ; le
 * paiement garde son propre circuit (EtatPaiementService).
 */
class DemandeService
{
    private const CHAMPS = [
        'objet', 'contexte', 'destination', 'zone_code', 'date_depart', 'date_retour', 'projet_id', 'centre_cout_id',
        'vehicule_id', 'modele_om_id', 'moyen_transport', 'prise_en_charge_tiers', 'autres_frais', 'motif',
    ];

    public function __construct(
        private readonly CircuitService $circuits,
        private readonly CalculIndemniteService $calcul,
        private readonly MissionService $missions,
        private readonly ModeleOmService $modeles,
        private readonly DocumentService $documents,
        private readonly NotificationService $notifications,
        private readonly BailleurService $bailleurs,
    ) {}

    public function creer(array $data, User $user): Demande
    {
        return DB::transaction(function () use ($data, $user) {
            // Brouillon commencé sans réseau : renvoyé deux fois, il n'est créé qu'une.
            if ($cle = $data['cle_saisie'] ?? null) {
                DB::select('select pg_advisory_xact_lock(hashtext(?))', [$cle]);
                if (($deja = Demande::where('demandeur_id', $user->id)->firstWhere('cle_saisie', $cle)) !== null) {
                    return $deja;
                }
            }
            $demande = new Demande(array_intersect_key($data, array_flip(self::CHAMPS)));
            $demande->fill(['type' => 'INITIALE', 'demandeur_id' => $user->id, 'demandeur_nom' => $user->name, 'numero' => $this->numero(), 'cle_saisie' => $cle]);
            $demande->save();
            $this->remplir($demande, $data);
            $this->tracer($user, 'CREATE_DEMANDE', $demande);

            return $demande;
        });
    }

    public function modifier(Demande $demande, array $data, User $user): Demande
    {
        return DB::transaction(function () use ($demande, $data, $user) {
            $demande = $this->verrouiller($demande);
            $this->exigerModifiable($demande);
            $champs = array_intersect_key($data, array_flip(self::CHAMPS));
            if ($demande->estAvenant()) {
                // L'avenant porte sur les dates, le lieu et l'itinéraire ; le reste est repris de la mission.
                $champs = array_intersect_key($champs, array_flip(['destination', 'zone_code', 'date_depart', 'date_retour', 'motif']));
                unset($data['livrables']);
            }
            $demande->update($champs);
            $this->remplir($demande, $data);
            $this->tracer($user, 'UPDATE_DEMANDE', $demande);

            return $demande;
        });
    }

    /** Ouvre un avenant prérempli avec l'état actuel de la mission. */
    public function ouvrirAvenant(Mission $mission, User $user): Demande
    {
        return DB::transaction(function () use ($mission, $user) {
            $mission = Mission::lockForUpdate()->findOrFail($mission->id);
            $this->exigerMissionInterneEnCours($mission);
            if (Demande::where('mission_id', $mission->id)->where('type', 'AVENANT')->whereIn('statut', ['BROUILLON', 'SOUMISE', 'A_CORRIGER'])->exists()) {
                throw ValidationException::withMessages(['mission' => ['Un avenant est déjà en cours pour cette mission.']]);
            }

            $origine = $mission->demandes()->where('statut', 'APPROUVEE')->latest('id')->firstOrFail();
            $demande = new Demande($origine->only(self::CHAMPS));
            $demande->fill([
                'type' => 'AVENANT', 'mission_id' => $mission->id, 'numero' => $this->numero(), 'motif' => null,
                'demandeur_id' => $user->id, 'demandeur_nom' => $user->name,
                'destination' => $mission->destination, 'zone_code' => $mission->zone_code,
                'date_depart' => $mission->date_depart, 'date_retour' => $mission->date_retour,
            ]);
            $demande->save();
            $duree = $this->calcul->nbJours($mission->date_depart, $mission->date_retour);
            foreach ($this->ordresActifs($mission) as $ordre) {
                $demande->participants()->create([
                    'agent_id' => $ordre->agent_id, 'role' => $ordre->role, 'type_prise_en_charge' => $ordre->type_prise_en_charge,
                    'nb_jours' => (int) $ordre->nb_jours === $duree ? null : $ordre->nb_jours, 'montant_transport' => $ordre->montant_transport,
                ]);
            }
            foreach ($mission->etapes as $e) {
                $demande->etapes()->create($e->only(['rang', 'lieu', 'site_id', 'date_arrivee', 'date_depart', 'activites', 'contact_nom', 'contact_telephone']));
            }
            $this->estimer($demande);
            $this->tracer($user, 'CREATE_AVENANT', $demande, ['mission' => $mission->objet]);

            return $demande;
        });
    }

    /** Envoie la demande dans le circuit : contrôle le dossier, puis fige les étapes à franchir. */
    public function soumettre(Demande $demande, User $user): Demande
    {
        return DB::transaction(function () use ($demande, $user) {
            $demande = $this->verrouiller($demande);
            $this->exigerModifiable($demande);
            $this->controlerDossier($demande);
            $this->estimer($demande, strict: true);

            $circuit = $this->circuits->publie();
            $etapes = $circuit === null ? collect() : $this->circuits->retenues($circuit, $demande->montant_estime, $demande->zone_code, $demande->projet_id);
            if ($etapes->isEmpty()) {
                throw ValidationException::withMessages(['circuit' => ['Aucune étape d’approbation ne s’applique à cette demande : votre administrateur doit compléter le circuit.']]);
            }

            $demande->update(['statut' => 'SOUMISE', 'tour' => $demande->tour + 1, 'circuit_id' => $circuit->id, 'soumise_le' => now(), 'decidee_le' => null]);

            foreach ($etapes as $i => $e) {
                $compte = $e->utilisateur_id;
                if ($e->approbateur === 'RESPONSABLE') {
                    $compte = $this->responsable($demande)->id;
                }
                $approbation = $demande->approbations()->create([
                    'tour' => $demande->tour, 'rang' => $i + 1, 'libelle' => $e->libelle,
                    'approbateur' => $e->approbateur, 'role' => $e->role, 'utilisateur_id' => $compte,
                ]);
                // Mieux vaut un refus maintenant qu'une demande que personne ne peut décider.
                if ($this->circuits->approbateurs($demande, $approbation)->isEmpty()) {
                    throw ValidationException::withMessages(['circuit' => ["Étape « {$e->libelle} » : personne ne peut décider. L’approbateur prévu est le demandeur, part lui-même en mission, ou n’a plus de compte actif. Voyez votre administrateur."]]);
                }
            }

            $this->tracer($user, 'SUBMIT_DEMANDE', $demande, ['tour' => $demande->tour, 'montant_estime' => $demande->montant_estime]);
            $this->avertirSuivant($demande->load('approbations'));

            return $demande;
        });
    }

    /**
     * Décision de l'étape en cours : APPROUVEE, REFUSEE ou CORRECTION (motif obligatoire pour
     * les deux dernières). La dernière approbation crée la mission ou applique l'avenant.
     */
    public function decider(Demande $demande, string $decision, ?string $commentaire, User $user): Demande
    {
        return DB::transaction(function () use ($demande, $decision, $commentaire, $user) {
            $demande = $this->verrouiller($demande);
            $etape = $demande->approbationCourante();
            if ($etape === null) {
                throw ValidationException::withMessages(['statut' => ['Cette demande n’attend aucune décision.']]);
            }
            $qualite = $this->circuits->approbateurs($demande, $etape)->get($user->id);
            abort_if($qualite === null, 403, 'Cette étape ne vous revient pas.');

            $le = now()->startOfSecond();
            $etape->update([
                'statut' => $decision, 'decidee_par' => $user->id, 'decidee_par_nom' => $user->name,
                'decidee_par_fonction' => $user->fonction ?: Permissions::LIBELLES[$user->role] ?? $user->role,
                'pour_nom' => $qualite['pour']?->name, 'commentaire' => $commentaire, 'decidee_le' => $le,
                'sceau' => $this->sceller($demande, $etape, $decision, $user, $le->toISOString()),
            ]);
            $this->tracer($user, 'DECIDE_DEMANDE', $demande, array_filter([
                'etape' => $etape->libelle, 'decision' => $decision, 'motif' => $commentaire, 'par_delegation_de' => $qualite['pour']?->name,
            ]));

            if ($decision !== 'APPROUVEE') {
                $demande->approbations()->where('tour', $demande->tour)->where('statut', 'EN_ATTENTE')->update(['statut' => 'SANS_OBJET']);
                $demande->update(['statut' => $decision === 'REFUSEE' ? 'REFUSEE' : 'A_CORRIGER', 'decidee_le' => $le]);
                $this->notifications->demandeDecidee($demande, $decision === 'REFUSEE' ? 'demande_refusee' : 'demande_a_corriger', $commentaire);

                return $demande->load('approbations');
            }

            $demande->load('approbations');
            if ($demande->approbationCourante() !== null) {
                $this->avertirSuivant($demande);

                return $demande;
            }

            $demande->update(['statut' => 'APPROUVEE', 'decidee_le' => $le]);
            $this->exigerMontantInchange($demande);
            $mission = $demande->estAvenant() ? $this->appliquerAvenant($demande, $user) : $this->creerMission($demande, $user);
            $this->notifications->demandeDecidee($demande, 'demande_approuvee');
            $this->notifications->ordresEmis($mission);

            return $demande;
        });
    }

    /** Le demandeur renonce, tant que la demande n'est pas tranchée. */
    public function annuler(Demande $demande, User $user): Demande
    {
        return DB::transaction(function () use ($demande, $user) {
            $demande = $this->verrouiller($demande);
            if (! in_array($demande->statut, ['BROUILLON', 'SOUMISE', 'A_CORRIGER'], true)) {
                throw ValidationException::withMessages(['statut' => ['Cette demande est déjà tranchée.']]);
            }
            $demande->approbations()->where('statut', 'EN_ATTENTE')->update(['statut' => 'SANS_OBJET']);
            $demande->update(['statut' => 'ANNULEE', 'decidee_le' => now()]);
            $this->tracer($user, 'CANCEL_DEMANDE', $demande);

            return $demande;
        });
    }

    /** Annule une mission autorisée : ses ordres et leurs documents ne valent plus rien. */
    public function annulerMission(Mission $mission, string $motif, User $user): Mission
    {
        return DB::transaction(function () use ($mission, $motif, $user) {
            $mission = Mission::lockForUpdate()->findOrFail($mission->id);
            $this->exigerMissionInterneEnCours($mission);
            $this->missions->annulerOrdres($mission, $motif, $user);
            $avenants = Demande::where('mission_id', $mission->id)->whereIn('statut', ['BROUILLON', 'SOUMISE', 'A_CORRIGER'])->pluck('id');
            Approbation::whereIn('demande_id', $avenants)->where('statut', 'EN_ATTENTE')->update(['statut' => 'SANS_OBJET']);
            Demande::whereIn('id', $avenants)->update(['statut' => 'ANNULEE', 'decidee_le' => now()]);
            $mission->update(['annulee_le' => now(), 'motif_annulation' => $motif]);
            AuditService::log($user, 'CANCEL_MISSION', 'mission', $mission->id, ['objet' => $mission->objet, 'motif' => $motif]);

            return $mission;
        });
    }

    /** Peut-elle décider maintenant ? */
    public function peutDecider(Demande $demande, User $user): bool
    {
        $etape = $demande->approbationCourante();

        return $etape !== null && $this->circuits->approbateurs($demande, $etape)->has($user->id);
    }

    /** Une demande dont l'étape en cours revient à cette personne, dans l'ordre d'arrivée. */
    public function aDecider(User $user)
    {
        // Le circuit d'une organisation tient en quelques dizaines de demandes en attente.
        return Demande::with(['participants.agent', 'approbations.utilisateur'])->where('statut', 'SOUMISE')->orderBy('soumise_le')->get()
            ->filter(fn (Demande $d) => $this->peutDecider($d, $user))->values();
    }

    /** Estimation au barème en vigueur. En saisie, un barème absent laisse la ligne à compléter. */
    public function estimer(Demande $demande, bool $strict = false): int
    {
        $duree = $this->calcul->nbJours($demande->date_depart, $demande->date_retour);
        $total = $demande->prise_en_charge_tiers ? 0 : (int) $demande->autres_frais;

        foreach ($demande->participants()->with('agent')->get() as $p) {
            try {
                $montant = $this->calcul->calculerDetaille(
                    $this->categorie($demande, $p), $demande->zone_code,
                    [['type' => $p->type_prise_en_charge, 'nb_jours' => $p->nb_jours ?? $duree]],
                    (bool) $demande->prise_en_charge_tiers, (int) $p->montant_transport,
                )['montant_total'];
            } catch (ValidationException $e) {
                if ($strict) {
                    throw ValidationException::withMessages(['participants' => ["{$p->agent->nom_complet} : ".$e->validator->errors()->first()]]);
                }
                $montant = null;
            }
            $p->update(['montant_estime' => $montant]);
            $total += (int) $montant;
        }
        $demande->update(['montant_estime' => $total]);

        return $total;
    }

    // ── Règles ──

    private function controlerDossier(Demande $demande): void
    {
        $demande->load(['participants.agent', 'etapes', 'livrables']);
        $erreurs = [];
        if ($demande->participants->isEmpty()) {
            $erreurs['participants'][] = 'Ajoutez au moins une personne en mission.';
        }
        foreach ($demande->participants as $p) {
            if (! $p->agent->actif) {
                $erreurs['participants'][] = "{$p->agent->nom_complet} n’est plus en activité.";
            }
        }
        foreach ($demande->etapes as $e) {
            if ($e->date_arrivee < $demande->date_depart || $e->date_depart > $demande->date_retour || $e->date_arrivee > $e->date_depart) {
                $erreurs['etapes'][] = "Étape « {$e->lieu} » : ses dates sortent de celles de la mission.";
            }
        }

        if ($demande->estAvenant()) {
            if (blank($demande->motif)) {
                $erreurs['motif'][] = 'Indiquez le motif de l’avenant.';
            }
            $mission = Mission::findOrFail($demande->mission_id);
            $this->exigerMissionInterneEnCours($mission);
            $this->ordresActifs($mission)->each(fn (OrdreMission $o) => $this->missions->exigerAmendementPossible($o));
        } else {
            $manque = fn (string $champ) => match ($champ) {
                'contact' => $demande->etapes->isEmpty() || $demande->etapes->contains(fn ($e) => blank($e->contact_nom)),
                'activites' => $demande->etapes->isEmpty() || $demande->etapes->contains(fn ($e) => blank($e->activites)),
                'livrables' => $demande->livrables->isEmpty(),
                'projet', 'centre_cout', 'vehicule' => $demande->{$champ.'_id'} === null,
                default => blank($demande->{$champ}),
            };
            foreach ($this->modeles->applicable($demande->modele_om_id)->contenu['champs_obligatoires'] as $champ) {
                if ($manque($champ)) {
                    $erreurs[$champ][] = ModeleOmService::CHAMPS[$champ].' : exigé par le modèle d’ordre de mission.';
                }
            }
        }
        if ($erreurs !== []) {
            throw ValidationException::withMessages($erreurs);
        }
    }

    /** Responsable du demandeur ; à défaut de fiche, celui de la première personne en mission. */
    private function responsable(Demande $demande): User
    {
        $agent = $demande->demandeur?->agent ?? $demande->participants->first()->agent;

        return $this->circuits->responsable($agent)
            ?? throw ValidationException::withMessages(['circuit' => ["Le responsable de {$agent->nom_complet} n’est pas renseigné sur sa fiche, ou n’a pas de compte actif."]]);
    }

    /** Ce qui a été approuvé est ce qui sera engagé : un barème changé entre-temps renvoie en correction. */
    private function exigerMontantInchange(Demande $demande): void
    {
        $approuve = (int) $demande->montant_estime;
        if ($this->estimer($demande, strict: true) !== $approuve) {
            throw ValidationException::withMessages(['montant' => ['Le barème a changé depuis la soumission : le montant approuvé n’est plus exact. Demandez une correction pour que la demande soit réévaluée.']]);
        }
    }

    private function creerMission(Demande $demande, User $user): Mission
    {
        $version = $this->modeles->applicable($demande->modele_om_id);
        $duree = $this->calcul->nbJours($demande->date_depart, $demande->date_retour);
        $demande->load(['participants.agent', 'projet', 'centreCout']);

        $mission = $this->missions->creerAvecOrdres([
            ...$demande->only(['objet', 'destination', 'zone_code', 'date_depart', 'date_retour', 'prise_en_charge_tiers', 'projet_id', 'centre_cout_id', 'vehicule_id']),
            'origine' => 'INTERNE',
            'imputation_budgetaire' => implode(' / ', array_filter([$demande->projet?->code, $demande->centreCout?->code])) ?: null,
            'ordres' => $demande->participants->map(fn (DemandeParticipant $p) => [
                'reference_om' => $this->documents->reference($version),
                'agent_id' => $p->agent_id, 'role' => $p->role, 'type_prise_en_charge' => $p->type_prise_en_charge,
                'nb_jours' => $p->nb_jours ?? $duree, 'montant_transport' => $p->montant_transport, 'moyen_transport' => $demande->moyen_transport,
            ])->all(),
        ], $user);

        $demande->update(['mission_id' => $mission->id]);
        $demande->etapes()->update(['mission_id' => $mission->id]);
        $demande->livrables()->update(['mission_id' => $mission->id]);
        $this->bailleurs->exigerPieces($mission);
        $mission->ordresMission->each(fn (OrdreMission $o) => $this->documents->emettre($o, $demande, $version));

        return $mission;
    }

    private function appliquerAvenant(Demande $demande, User $user): Mission
    {
        $mission = Mission::lockForUpdate()->findOrFail($demande->mission_id);
        $this->exigerMissionInterneEnCours($mission);
        $duree = $this->calcul->nbJours($demande->date_depart, $demande->date_retour);
        $apres = $demande->only(['date_depart', 'date_retour', 'destination', 'zone_code']);
        $avant = $mission->only(array_keys($apres));
        $participants = $demande->participants->keyBy('agent_id');
        $ordres = $this->ordresActifs($mission);
        if ($ordres->pluck('agent_id')->sort()->values()->all() !== $participants->keys()->sort()->values()->all()) {
            throw ValidationException::withMessages(['participants' => ['Un ordre de cette mission a changé depuis l’avenant : demandez une correction.']]);
        }

        $mission->update($apres);
        $mission->etapes()->update(['mission_id' => null]);
        $demande->etapes()->update(['mission_id' => $mission->id]);

        foreach ($ordres as $ordre) {
            $p = $participants->get($ordre->agent_id);
            $ordre = $this->missions->amender($ordre, [
                'lignes' => [['type' => $p->type_prise_en_charge, 'nb_jours' => $p->nb_jours ?? $duree]],
                'motif' => $demande->motif, 'zone_code' => $demande->zone_code, 'demande_id' => $demande->id,
                'avant' => $avant, 'apres' => $apres,
            ], $user);
            // L'ordre conserve son modèle, dans sa version publiée du moment.
            $this->documents->emettre($ordre, $demande, $this->modeles->applicable($demande->modele_om_id));
        }

        return $mission;
    }

    private function exigerMissionInterneEnCours(Mission $mission): void
    {
        $motif = match (true) {
            ! $mission->estInterne() => 'Cette mission est reprise d’un système externe : son avenant se retranscrit sur chaque ordre.',
            $mission->annulee_le !== null => 'Cette mission est annulée.',
            $mission->rapport?->statut === 'VALIDE' => 'Le rapport de cette mission est validé : elle est close.',
            default => null,
        };
        if ($motif !== null) {
            throw ValidationException::withMessages(['mission' => [$motif]]);
        }
    }

    private function exigerModifiable(Demande $demande): void
    {
        if (! $demande->modifiable()) {
            throw ValidationException::withMessages(['statut' => ['Cette demande n’est plus modifiable : un approbateur doit demander une correction.']]);
        }
    }

    // ── Écriture ──

    private function remplir(Demande $demande, array $data): void
    {
        if (array_key_exists('participants', $data)) {
            if ($demande->estAvenant()) {
                // Mêmes personnes : seuls le type et le nombre de jours changent.
                foreach ($data['participants'] as $p) {
                    $demande->participants()->where('agent_id', $p['agent_id'])->update(['type_prise_en_charge' => $p['type_prise_en_charge'], 'nb_jours' => $p['nb_jours'] ?? null]);
                }
            } else {
                $demande->participants()->delete();
                foreach ($data['participants'] as $p) {
                    $demande->participants()->create([
                        'agent_id' => $p['agent_id'], 'role' => $p['role'] ?? 'PARTICIPANT', 'type_prise_en_charge' => $p['type_prise_en_charge'],
                        'nb_jours' => $p['nb_jours'] ?? null, 'montant_transport' => $p['montant_transport'] ?? 0,
                    ]);
                }
            }
        }
        if (array_key_exists('etapes', $data)) {
            $demande->etapes()->delete();
            foreach (array_values($data['etapes']) as $i => $e) {
                $demande->etapes()->create(['rang' => $i + 1] + array_intersect_key($e, array_flip(['lieu', 'site_id', 'date_arrivee', 'date_depart', 'activites', 'contact_nom', 'contact_telephone'])));
            }
        }
        if (array_key_exists('livrables', $data)) {
            $demande->livrables()->delete();
            foreach ($data['livrables'] as $l) {
                $demande->livrables()->create(['intitule' => $l['intitule'], 'echeance' => $l['echeance'] ?? null]);
            }
        }
        $this->estimer($demande);
    }

    /** Catégorie retenue : pour un avenant, celle déjà figée sur l'ordre. */
    private function categorie(Demande $demande, DemandeParticipant $p): string
    {
        $figee = $demande->estAvenant()
            ? OrdreMission::where('mission_id', $demande->mission_id)->where('agent_id', $p->agent_id)->whereNotIn('statut', ['REJETE', 'ANNULE'])->value('categorie')
            : null;

        return $figee ?? $p->agent->categorie;
    }

    private function ordresActifs(Mission $mission)
    {
        return $mission->ordresMission()->whereNotIn('statut', ['REJETE', 'ANNULE'])->orderBy('id')->get();
    }

    private function avertirSuivant(Demande $demande): void
    {
        if ($etape = $demande->approbationCourante()) {
            $this->notifications->demandeAApprouver($demande, $etape, $this->circuits->approbateurs($demande, $etape)->pluck('user'));
        }
    }

    private function verrouiller(Demande $demande): Demande
    {
        return Demande::lockForUpdate()->with(['participants.agent', 'approbations.utilisateur', 'demandeur.agent'])->findOrFail($demande->id);
    }

    private function numero(): string
    {
        $annee = now()->format('Y');

        return sprintf('DEM-%s-%04d', $annee, Compteur::suivant("demande:{$annee}"));
    }

    /** Scellé de la décision : lie la personne, l'étape et l'essentiel de ce qu'elle a vu. */
    private function sceller(Demande $d, Approbation $a, string $decision, User $user, string $le): string
    {
        return hash_hmac('sha256', implode('|', [
            $d->numero, $a->tour, $a->rang, $decision, $user->id, $le, $d->objet, $d->destination, $d->zone_code,
            $d->date_depart->toDateString(), $d->date_retour->toDateString(), $d->montant_estime, $d->participants->pluck('agent_id')->sort()->implode(','),
        ]), (string) config('app.key'));
    }

    private function tracer(User $user, string $action, Demande $demande, array $donnees = []): void
    {
        AuditService::log($user, $action, 'demande', $demande->id, ['numero' => $demande->numero, 'objet' => $demande->objet] + $donnees);
    }
}
