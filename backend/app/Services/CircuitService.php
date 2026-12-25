<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\Approbation;
use App\Models\Circuit;
use App\Models\CircuitEtape;
use App\Models\Delegation;
use App\Models\Demande;
use App\Models\Projet;
use App\Models\User;
use App\Support\Organisations\Contexte;
use App\Support\Permissions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Circuit d'approbation de l'organisation : des étapes ordonnées, chacune avec ses conditions.
 *
 * On travaille sur un brouillon, on simule, puis on publie. Les demandes déjà soumises
 * gardent les étapes de la version sous laquelle elles sont parties.
 *
 * Ce circuit autorise le DÉPLACEMENT. Il n'ouvre aucun paiement : celui-ci garde son propre
 * circuit, sur l'état de paiement (docs/circuits-validation.md).
 */
class CircuitService
{
    /** Installe et publie le circuit d'un modèle d'organisation, si elle n'en a aucun. */
    public function installer(array $etapes): void
    {
        if (Circuit::exists()) {
            return;
        }
        $circuit = Circuit::create(['version' => 1, 'statut' => 'BROUILLON']);
        $this->remplacerEtapes($circuit, $etapes);
        $circuit->update(['statut' => 'PUBLIE', 'publie_le' => now(), 'publie_par_nom' => 'Modèle d’organisation']);
    }

    public function publie(): ?Circuit
    {
        return Circuit::with('etapes.utilisateur')->where('statut', 'PUBLIE')->first();
    }

    /** Brouillon en cours, ou copie de la version publiée. */
    public function brouillon(): Circuit
    {
        return DB::transaction(function () {
            // Deux ouvertures simultanées de l'éditeur ne créent pas deux brouillons.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['circuit:'.Contexte::exiger()]);

            $brouillon = Circuit::where('statut', 'BROUILLON')->first();
            if ($brouillon === null) {
                $brouillon = Circuit::create(['version' => (int) Circuit::max('version') + 1, 'statut' => 'BROUILLON']);
                $this->remplacerEtapes($brouillon, $this->publie()?->etapes->map->only([
                    'libelle', 'approbateur', 'role', 'utilisateur_id', 'montant_min', 'zones', 'projets', 'sur_projet',
                ])->all() ?? []);
            }

            return $brouillon->load('etapes.utilisateur');
        });
    }

    /** @param  list<array<string,mixed>>  $etapes */
    public function enregistrer(array $etapes, User $user): Circuit
    {
        $circuit = $this->brouillon();
        DB::transaction(function () use ($circuit, $etapes, $user) {
            $this->remplacerEtapes($circuit, $etapes);
            AuditService::log($user, 'UPDATE_CIRCUIT', 'circuit', $circuit->id, ['version' => $circuit->version, 'etapes' => count($etapes)]);
        });

        return $circuit->load('etapes.utilisateur');
    }

    /** Met le brouillon en service. Refusé tant qu'une étape n'a personne pour décider. */
    public function publier(User $user): Circuit
    {
        return DB::transaction(function () use ($user) {
            $circuit = Circuit::with('etapes.utilisateur')->where('statut', 'BROUILLON')->lockForUpdate()->first();
            if ($circuit === null) {
                throw ValidationException::withMessages(['circuit' => ['Aucune modification à publier.']]);
            }

            $erreurs = $this->anomalies($circuit);
            if ($erreurs !== []) {
                throw ValidationException::withMessages(['circuit' => $erreurs]);
            }

            Circuit::where('statut', 'PUBLIE')->update(['statut' => 'ARCHIVE']);
            $circuit->update(['statut' => 'PUBLIE', 'publie_le' => now(), 'publie_par_nom' => $user->name]);
            AuditService::log($user, 'PUBLISH_CIRCUIT', 'circuit', $circuit->id, [
                'version' => $circuit->version, 'etapes' => $circuit->etapes->pluck('libelle')->all(),
            ]);

            return $circuit;
        });
    }

    /** @return list<string> */
    public function anomalies(Circuit $circuit): array
    {
        $erreurs = [];
        if ($circuit->etapes->every(fn (CircuitEtape $e) => $this->conditionnelle($e))) {
            $erreurs[] = 'Gardez au moins une étape sans condition : sans elle, une demande pourrait n’être approuvée par personne.';
        }
        foreach ($circuit->etapes as $e) {
            if ($e->approbateur !== 'RESPONSABLE' && $this->designes($e->approbateur, $e->role, $e->utilisateur)->isEmpty()) {
                $erreurs[] = "Étape « {$e->libelle} » : aucun compte actif ne peut décider (il faut le droit « Approuver les demandes »).";
            }
        }

        return $erreurs;
    }

    /**
     * Étapes requises pour une demande.
     *
     * @return Collection<int,CircuitEtape>
     */
    public function retenues(Circuit $circuit, int $montant, string $zone, ?int $projet): Collection
    {
        return $circuit->etapes->filter(fn (CircuitEtape $e) => ($e->montant_min === null || $montant >= $e->montant_min)
            && ($e->zones === [] || in_array($zone, $e->zones, true))
            && (! $e->sur_projet || $projet !== null)
            && ($e->projets === [] || in_array($projet, $e->projets, true)))->values();
    }

    /**
     * Essai du circuit avant publication : étapes retenues, écartées, et qui décidera.
     *
     * @return list<array<string,mixed>>
     */
    public function simuler(Circuit $circuit, int $montant, string $zone, ?int $projet, ?Agent $agent): array
    {
        $retenues = $this->retenues($circuit, $montant, $zone, $projet)->pluck('id');

        return $circuit->etapes->map(function (CircuitEtape $e) use ($retenues, $agent) {
            $designes = $e->approbateur === 'RESPONSABLE'
                ? $this->designes('UTILISATEUR', null, $this->responsable($agent))
                : $this->designes($e->approbateur, $e->role, $e->utilisateur);

            return [
                'rang' => $e->rang,
                'libelle' => $e->libelle,
                'requise' => $retenues->contains($e->id),
                'approbateurs' => $designes->reject(fn (User $u) => $agent !== null && $u->agent_id === $agent->id)->pluck('name')->values()->all(),
            ];
        })->all();
    }

    /**
     * Comptes pouvant décider de l'étape en attente : les désignés et leurs délégataires,
     * jamais le demandeur ni une personne en mission. Une délégation ne permet pas de
     * contourner cette règle : le délégataire d'un bénéficiaire est écarté avec lui.
     *
     * @return Collection<int,array{user:User, pour:?User}> par identifiant de compte
     */
    public function approbateurs(Demande $demande, Approbation $etape): Collection
    {
        $enMission = $demande->participants->pluck('agent_id')->all();
        $interesse = fn (User $u) => $u->id === $demande->demandeur_id || ($u->agent_id !== null && in_array($u->agent_id, $enMission, true));

        $designes = $this->designes($etape->approbateur === 'ROLE' ? 'ROLE' : 'UTILISATEUR', $etape->role, $etape->utilisateur)->reject($interesse);
        $resultat = $designes->mapWithKeys(fn (User $u) => [$u->id => ['user' => $u, 'pour' => null]]);

        Delegation::enCours()->with(['delegant', 'delegataire'])->whereIn('delegant_id', $designes->pluck('id'))->get()
            ->each(function (Delegation $d) use ($resultat, $interesse) {
                $u = $d->delegataire;
                if ($u !== null && ! $resultat->has($u->id) && ! $interesse($u) && $this->habilite($u)) {
                    $resultat->put($u->id, ['user' => $u, 'pour' => $d->delegant]);
                }
            });

        return $resultat;
    }

    /** Compte du responsable hiérarchique d'un agent. */
    public function responsable(?Agent $agent): ?User
    {
        return $agent?->responsable_id === null ? null : User::where('agent_id', $agent->responsable_id)->where('actif', true)->first();
    }

    /** @return Collection<int,User> */
    private function designes(string $approbateur, ?string $role, ?User $compte): Collection
    {
        $comptes = $approbateur === 'ROLE'
            ? User::where('role', $role)->where('actif', true)->with('permissionOverrides')->orderBy('name')->get()
            : collect([$compte])->filter();

        return $comptes->filter(fn (User $u) => $this->habilite($u))->values();
    }

    private function habilite(User $u): bool
    {
        return $u->actif && $u->hasPermission(Permissions::DEMANDES_APPROUVER);
    }

    private function conditionnelle(CircuitEtape $e): bool
    {
        return $e->montant_min > 0 || $e->zones !== [] || $e->projets !== [] || $e->sur_projet;
    }

    /** @param  list<array<string,mixed>>  $etapes */
    private function remplacerEtapes(Circuit $circuit, array $etapes): void
    {
        $circuit->etapes()->delete();
        foreach (array_values($etapes) as $i => $e) {
            $circuit->etapes()->create([
                'rang' => $i + 1,
                'libelle' => $e['libelle'],
                'approbateur' => $e['approbateur'],
                // Seule la désignation correspondant au type d'approbateur est conservée.
                'role' => $e['approbateur'] === 'ROLE' ? $e['role'] : null,
                'utilisateur_id' => $e['approbateur'] === 'UTILISATEUR' ? $e['utilisateur_id'] : null,
                'montant_min' => ($e['montant_min'] ?? null) ?: null,
                'zones' => array_values($e['zones'] ?? []),
                'projets' => Projet::whereIn('id', $e['projets'] ?? [])->pluck('id')->all(),
                'sur_projet' => (bool) ($e['sur_projet'] ?? false),
            ]);
        }
        $circuit->unsetRelation('etapes');
    }
}
