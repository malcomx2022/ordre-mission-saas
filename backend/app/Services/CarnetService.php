<?php

namespace App\Services;

use App\Models\Livrable;
use App\Models\Mission;
use App\Models\Rapport;
use App\Models\User;
use App\Support\FichierControle;
use App\Support\HorsConnexion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Carnet de mission d'une personne, rapport et livrables, puis leur validation.
 *
 * Valider un rapport constate le TRAVAIL rendu. Cela ne constate pas la présence et n'ouvre
 * aucun paiement : le reliquat reste soumis à sa preuve de mission et à son état.
 */
class CarnetService
{
    private const RUBRIQUES = ['depart_reel', 'retour_reel', 'activites', 'resultats', 'difficultes', 'recommandations'];

    public function __construct(private readonly NotificationService $notifications) {}

    /** Missions où cette personne a un ordre en vigueur (ou annulé : elle doit l'apprendre). */
    public function missions(User $user): Builder
    {
        return Mission::query()->whereHas('ordresMission', fn (Builder $q) => $q->where('agent_id', $user->agent_id ?? 0));
    }

    public function mission(int $id, User $user): Mission
    {
        return $this->missions($user)->findOrFail($id);
    }

    public function enregistrerRapport(Mission $mission, array $data, User $user): Rapport
    {
        $transmission = HorsConnexion::champs($data);

        return DB::transaction(function () use ($mission, $data, $user, $transmission) {
            $cle = $data['cle_saisie'] ?? null;
            Mission::lockForUpdate()->findOrFail($mission->id);
            if ($cle !== null && ($deja = Rapport::where('mission_id', $mission->id)->firstWhere('cle_saisie', $cle)) !== null) {
                return $deja;   // même saisie, déjà reçue
            }
            $rapport = $this->rapportModifiable($mission, $user);
            // Un rapport peut s'écrire à plusieurs, ou sur deux appareils : on n'écrase pas ce que l'on n'a pas lu.
            if (isset($data['version']) && (int) $data['version'] !== ($rapport->exists ? $rapport->version : 0)) {
                abort(409, 'Ce rapport a été modifié entre-temps, par vous sur un autre appareil ou par une autre personne en mission.');
            }
            $rapport->fill(array_intersect_key($data, array_flip(self::RUBRIQUES)) + $transmission + ['cle_saisie' => $cle, 'version' => $rapport->exists ? $rapport->version + 1 : 1]);
            $rapport->save();

            return $rapport;
        });
    }

    public function soumettreRapport(Mission $mission, User $user): Rapport
    {
        return DB::transaction(function () use ($mission, $user) {
            $rapport = $this->rapportModifiable($mission, $user);
            $erreurs = [];
            foreach (['depart_reel' => 'la date de départ réelle', 'retour_reel' => 'la date de retour réelle', 'activites' => 'les activités réalisées', 'resultats' => 'les résultats obtenus'] as $champ => $libelle) {
                if (blank($rapport->{$champ})) {
                    $erreurs[$champ][] = "Renseignez {$libelle}.";
                }
            }
            if ($rapport->retour_reel && $rapport->depart_reel > $rapport->retour_reel) {
                $erreurs['retour_reel'][] = 'Le retour précède le départ.';
            }
            if ($rapport->retour_reel?->isFuture()) {
                $erreurs['retour_reel'][] = 'Le rapport se rend au retour de mission.';
            }
            if ($erreurs !== []) {
                throw ValidationException::withMessages($erreurs);
            }

            // L'auteur est la personne qui rend le rapport : c'est elle qui en répond.
            $rapport->fill(['statut' => 'SOUMIS', 'soumis_le' => now(), 'auteur_id' => $user->id, 'auteur_nom' => $user->name])->save();
            AuditService::log($user, 'SUBMIT_RAPPORT', 'mission', $mission->id, ['objet' => $mission->objet]);
            $this->notifications->rapportSoumis($rapport);

            return $rapport;
        });
    }

    /** VALIDE ou A_COMPLETER (motif obligatoire), par quelqu'un qui n'a pas pris part à la mission. */
    public function decider(Rapport $rapport, string $decision, ?string $commentaire, User $user): Rapport
    {
        return DB::transaction(function () use ($rapport, $decision, $commentaire, $user) {
            $rapport = Rapport::lockForUpdate()->findOrFail($rapport->id);
            if ($rapport->statut !== 'SOUMIS') {
                throw ValidationException::withMessages(['statut' => ['Ce rapport n’attend pas de décision.']]);
            }
            if (! $this->peutDecider($rapport, $user)) {
                throw ValidationException::withMessages(['validateur' => ['Vous avez rédigé ce rapport ou pris part à la mission : sa validation revient à une autre personne.']]);
            }

            $le = now()->startOfSecond();
            $rapport->update([
                'statut' => $decision, 'decide_par' => $user->id, 'decide_par_nom' => $user->name, 'decide_le' => $le, 'commentaire' => $commentaire,
                'sceau' => $decision === 'VALIDE' ? hash_hmac('sha256', implode('|', [
                    $rapport->mission_id, $user->id, $le->toISOString(), $rapport->depart_reel->toDateString(), $rapport->retour_reel->toDateString(),
                    $rapport->activites, $rapport->resultats, $rapport->difficultes, $rapport->recommandations,
                    Livrable::where('mission_id', $rapport->mission_id)->orderBy('id')->pluck('empreinte')->implode(','),
                ]), (string) config('app.key')) : null,
            ]);
            AuditService::log($user, $decision === 'VALIDE' ? 'VALIDATE_RAPPORT' : 'RETURN_RAPPORT', 'mission', $rapport->mission_id, array_filter(['objet' => $rapport->mission->objet, 'motif' => $commentaire]));
            $this->notifications->rapportDecide($rapport);

            return $rapport;
        });
    }

    public function peutDecider(Rapport $rapport, User $user): bool
    {
        return $rapport->auteur_id !== $user->id
            && ($user->agent_id === null || ! $rapport->mission->ordresMission()->where('agent_id', $user->agent_id)->exists());
    }

    /** Remet un livrable prévu, ou en ajoute un. Un nouveau fichier remplace le précédent. */
    public function remettreLivrable(Mission $mission, ?Livrable $livrable, ?string $intitule, UploadedFile $fichier, User $user): Livrable
    {
        [$mime, $extension] = FichierControle::verifier($fichier, 'fichier');
        $chemin = "livrables/{$mission->id}/".Str::uuid().'.'.$extension;
        $disque = Storage::disk('local');
        $disque->put($chemin, file_get_contents($fichier->getRealPath()));

        try {
            [$livrable, $ancien] = DB::transaction(function () use ($mission, $livrable, $intitule, $fichier, $user, $mime, $chemin) {
                // Une pièce que le bailleur attend encore se remet même après le rapport : sans elle, le dossier ne se clôt pas.
                $attendue = $livrable !== null && $livrable->exige_par !== null && $livrable->chemin === null;
                $this->exigerRapportOuvert($mission, $attendue);
                $livrable ??= new Livrable(['mission_id' => $mission->id, 'intitule' => $intitule]);
                $ancien = $livrable->chemin;
                $livrable->fill([
                    'statut' => 'REMIS', 'chemin' => $chemin, 'mime' => $mime, 'taille' => (int) $fichier->getSize(),
                    'nom_original' => Str::limit(FichierControle::nomPropre($fichier->getClientOriginalName(), 'livrable'), 250, ''),
                    'empreinte' => hash_file('sha256', $fichier->getRealPath()), 'depose_par_nom' => $user->name, 'depose_le' => now(),
                ])->save();
                AuditService::log($user, 'DEPOSE_LIVRABLE', 'mission', $mission->id, ['livrable' => $livrable->intitule, 'empreinte' => $livrable->empreinte]);

                return [$livrable, $ancien];
            });
        } catch (\Throwable $e) {
            $disque->delete($chemin);
            throw $e;
        }
        if ($ancien !== null) {
            $disque->delete($ancien);
        }

        return $livrable;
    }

    private function rapportModifiable(Mission $mission, User $user): Rapport
    {
        $this->exigerRapportOuvert($mission);

        return Rapport::firstOrNew(['mission_id' => $mission->id], ['auteur_id' => $user->id, 'auteur_nom' => $user->name, 'statut' => 'BROUILLON']);
    }

    /** À appeler dans une transaction : la mission verrouillée sérialise saisie et décision. */
    private function exigerRapportOuvert(Mission $mission, bool $pieceAttendue = false): void
    {
        $mission = Mission::lockForUpdate()->findOrFail($mission->id);
        $statut = Rapport::where('mission_id', $mission->id)->lockForUpdate()->value('statut');
        $motif = match (true) {
            $mission->annulee_le !== null => 'Cette mission est annulée.',
            $mission->close_le !== null => 'Le dossier de cette mission est clos.',
            $pieceAttendue => null,
            $statut === 'SOUMIS' => 'Le rapport est en cours d’examen : il se modifie si le validateur vous le renvoie.',
            $statut === 'VALIDE' => 'Le rapport est validé : il ne se modifie plus.',
            default => null,
        };
        if ($motif !== null) {
            throw ValidationException::withMessages(['rapport' => [$motif]]);
        }
    }
}
