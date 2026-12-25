<?php

namespace App\Services;

use App\Models\EtatPaiement;
use App\Models\OmPreuve;
use App\Models\OrdreMission;
use App\Models\User;
use App\Models\Versement;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Preuves de mission : dépôt (agent sur le portail, ou comptabilité au guichet),
 * vérification (acceptation / refus motivé) et gel.
 *
 * RÈGLE : le reliquat d'un OM n'est payable qu'avec au moins une preuve
 * ACCEPTEE (Versement::scopeEligiblesLot), et l'état des reliquats ne reprend
 * que les OM justifiés (EtatPaiementService). Une preuve devient intouchable
 * (ni refus, ni suppression) dès que l'état des reliquats qui porte son OM est
 * signé : la pièce présentée aux signataires ne change plus.
 *
 * Aucun appel à de présence : le QR code d'une attestation se vérifie hors
 * application (règle d'or). Cf. docs/preuves-mission.md.
 */
class PreuveService
{
    public function __construct(
        private readonly EtatPaiementService $etats,
    ) {}

    /**
     * Dépose un ou plusieurs fichiers pour un OM, sous un même n° de dépôt.
     *
     * @param  list<UploadedFile>  $fichiers
     * @param  array{reference?:?string, date_realisation?:?string, lieu?:?string}  $meta
     * @return Collection<int,OmPreuve>
     */
    public function deposer(OrdreMission $om, array $fichiers, array $meta, string $source, ?User $user = null): Collection
    {
        $this->exigerReliquatAJustifier($om);

        $reference = $this->normaliserReference($meta['reference'] ?? null);
        if ($reference !== null) {
            $this->exigerReferenceLibre($reference, $om->id);
        }

        if ($fichiers === []) {
            throw ValidationException::withMessages(['fichiers' => ['Joignez au moins un fichier.']]);
        }

        $enAttente = OmPreuve::where('ordre_mission_id', $om->id)->where('statut', OmPreuve::SOUMISE)->count();
        if ($enAttente + count($fichiers) > OmPreuve::EN_ATTENTE_MAX) {
            throw ValidationException::withMessages(['fichiers' => [
                $enAttente.' pièce(s) de cet ordre de mission attendent déjà leur vérification (au plus '
                .OmPreuve::EN_ATTENTE_MAX.'). Attendez qu\'elles soient examinées avant d\'en déposer d\'autres.',
            ]]);
        }

        // Le contenu réel est vérifié AVANT toute écriture : un fichier refusé
        // n'interrompt pas un dépôt à moitié écrit sur le disque.
        $controles = array_map(fn (UploadedFile $f) => $this->controlerFichier($f), $fichiers);

        $ecrits = [];

        try {
            $preuves = DB::transaction(function () use ($om, $fichiers, $controles, $meta, $reference, $source, $user, &$ecrits) {
                $depot = null;
                $preuves = collect();

                foreach ($fichiers as $i => $fichier) {
                    [$mime, $extension] = $controles[$i];
                    $chemin = "preuves/{$om->mission_id}/{$om->id}/".Str::uuid().'.'.$extension;
                    Storage::disk('local')->put($chemin, file_get_contents($fichier->getRealPath()));
                    $ecrits[] = $chemin;

                    $preuve = OmPreuve::create([
                        'ordre_mission_id' => $om->id,
                        'depot' => $depot ?? 'EN-COURS',
                        'source' => $source,
                        'statut' => OmPreuve::SOUMISE,
                        'nom_original' => Str::limit($this->nomPropre($fichier->getClientOriginalName()), 250, ''),
                        'chemin' => $chemin,
                        'mime' => $mime,
                        'taille' => (int) $fichier->getSize(),
                        'empreinte' => hash_file('sha256', $fichier->getRealPath()),
                        // Les métadonnées de l'attestation sont portées par la
                        // première pièce : les suivantes sont des compléments.
                        'reference' => $i === 0 ? $reference : null,
                        'date_realisation' => $i === 0 ? ($meta['date_realisation'] ?? null) : null,
                        'lieu' => $i === 0 ? $this->texte($meta['lieu'] ?? null) : null,
                        'deposee_par' => $user?->id,
                    ]);

                    // N° de dépôt lisible, dérivé de la première pièce : DEP-2026-00318.
                    if ($depot === null) {
                        $depot = sprintf('DEP-%s-%05d', now()->format('Y'), $preuve->id);
                        $preuve->update(['depot' => $depot]);
                    }

                    $preuves->push($preuve);
                }

                AuditService::log($user, 'PREUVE_DEPOT', 'ordre_mission', $om->id, [
                    'reference_om' => $om->reference_om,
                    'depot' => $depot,
                    'source' => $source,
                    'nb_fichiers' => $preuves->count(),
                    'reference' => $reference,
                ]);

                return $preuves;
            });
        } catch (\Throwable $e) {
            foreach ($ecrits as $chemin) {
                Storage::disk('local')->delete($chemin);
            }
            throw $e;
        }

        return $preuves;
    }

    /**
     * Accepte une preuve (SOUMISE ou REFUSEE → ACCEPTEE). La comptabilité peut
     * compléter ou corriger les données de l'attestation au passage.
     *
     * @param  array{reference?:?string, date_realisation?:?string, lieu?:?string}  $meta
     */
    public function accepter(OmPreuve $preuve, User $user, array $meta = []): OmPreuve
    {
        $preuve = DB::transaction(function () use ($preuve, $user, $meta) {
            $preuve = OmPreuve::lockForUpdate()->findOrFail($preuve->id);
            $om = $preuve->ordreMission;
            $this->exigerVerificateurNonBeneficiaire($preuve, $user, 'l’acceptation');

            if ($preuve->statut === OmPreuve::ACCEPTEE) {
                throw ValidationException::withMessages(['statut' => ['Cette preuve est déjà acceptée.']]);
            }

            if (in_array($om->statut, ['REJETE', 'ANNULE'], true)) {
                throw ValidationException::withMessages(['statut' => ["L'ordre de mission est {$om->statut} : aucune preuve ne peut plus être acceptée."]]);
            }

            // Revenir sur un refus : la décision annulée est versée au journal.
            $decisionAnnulee = $this->decisionAnnulee($preuve);

            $champs = [
                'statut' => OmPreuve::ACCEPTEE,
                'motif_refus' => null,
                'verifiee_par' => $user->id,
                'verifiee_par_nom' => $user->name,
                'verifiee_le' => now(),
            ];

            if (array_key_exists('reference', $meta)) {
                $champs['reference'] = $this->normaliserReference($meta['reference']);
            }
            if (array_key_exists('date_realisation', $meta)) {
                $champs['date_realisation'] = $meta['date_realisation'] ?: null;
            }
            if (array_key_exists('lieu', $meta)) {
                $champs['lieu'] = $this->texte($meta['lieu']);
            }

            $reference = $champs['reference'] ?? $preuve->reference;
            if ($reference !== null) {
                $this->exigerReferenceLibre($reference, $om->id, $preuve->id);
            }

            $preuve->update($champs);

            AuditService::log($user, 'PREUVE_ACCEPTEE', 'ordre_mission', $om->id, [
                'reference_om' => $om->reference_om,
                'preuve' => $preuve->id,
                'depot' => $preuve->depot,
                'reference' => $preuve->reference,
            ] + $decisionAnnulee);

            return $preuve->fresh();
        });

        $this->resynchroniser($preuve);

        return $preuve;
    }

    /**
     * Décision qu'une nouvelle décision annule (preuve REFUSEE puis acceptée, ou
     * ACCEPTEE puis refusée), à verser à l'entrée d'audit : statut, auteur, date
     * et motif d'un refus. Vide pour une preuve encore SOUMISE.
     *
     * @return array<string, mixed>
     */
    private function decisionAnnulee(OmPreuve $preuve): array
    {
        if ($preuve->statut === OmPreuve::SOUMISE) {
            return [];
        }

        return ['decision_annulee' => array_filter([
            'statut' => $preuve->statut,
            'par' => $preuve->verifiee_par_nom,
            'le' => $preuve->verifiee_le?->copy()->utc()->toIso8601ZuluString(),
            'motif' => $preuve->statut === OmPreuve::REFUSEE ? $preuve->motif_refus : null,
        ], fn ($v) => $v !== null)];
    }

    /** Refus motivé (SOUMISE ou ACCEPTEE → REFUSEE) ; le motif est montré à l'agent. */
    public function refuser(OmPreuve $preuve, string $motif, User $user): OmPreuve
    {
        $preuve = DB::transaction(function () use ($preuve, $motif, $user) {
            $preuve = OmPreuve::lockForUpdate()->findOrFail($preuve->id);
            $this->exigerVerificateurNonBeneficiaire($preuve, $user, 'le refus');

            if ($preuve->statut === OmPreuve::REFUSEE) {
                throw ValidationException::withMessages(['statut' => ['Cette preuve est déjà refusée.']]);
            }

            $this->exigerNonFigee($preuve);

            // Revenir sur une acceptation : la décision annulée est versée au journal.
            $decisionAnnulee = $this->decisionAnnulee($preuve);

            $preuve->update([
                'statut' => OmPreuve::REFUSEE,
                'motif_refus' => trim($motif),
                'verifiee_par' => $user->id,
                'verifiee_par_nom' => $user->name,
                'verifiee_le' => now(),
            ]);

            AuditService::log($user, 'PREUVE_REFUSEE', 'ordre_mission', $preuve->ordre_mission_id, [
                'reference_om' => $preuve->ordreMission?->reference_om,
                'preuve' => $preuve->id,
                'depot' => $preuve->depot,
                'motif' => trim($motif),
            ] + $decisionAnnulee);

            return $preuve->fresh();
        });

        $this->resynchroniser($preuve);

        return $preuve;
    }

    /** Supprime une preuve (dépôt erroné), tant qu'elle n'est pas figée. */
    public function supprimer(OmPreuve $preuve, User $user): void
    {
        $chemin = DB::transaction(function () use ($preuve, $user) {
            $preuve = OmPreuve::lockForUpdate()->findOrFail($preuve->id);
            $this->exigerVerificateurNonBeneficiaire($preuve, $user, 'la suppression');
            $this->exigerNonFigee($preuve);

            AuditService::log($user, 'PREUVE_SUPPRIMEE', 'ordre_mission', $preuve->ordre_mission_id, [
                'reference_om' => $preuve->ordreMission?->reference_om,
                'preuve' => $preuve->id,
                'depot' => $preuve->depot,
                'nom' => $preuve->nom_original,
                'statut' => $preuve->statut,
            ]);

            $chemin = $preuve->chemin;
            $preuve->delete();

            return $chemin;
        });

        Storage::disk('local')->delete($chemin);
        $this->etats->synchroniser((int) $preuve->ordreMission?->mission_id);
    }

    /**
     * Une preuve est FIGÉE quand l'état des reliquats signé (contrôlé, visé ou
     * validé) porte son OM : la pièce vue par les signataires ne bouge plus.
     */
    public function estFigee(OmPreuve $preuve): bool
    {
        $om = $preuve->ordreMission;
        if (! $om) {
            return false;
        }

        $etat = EtatPaiement::where('mission_id', $om->mission_id)
            ->where('tranche', EtatPaiement::TRANCHE_RELIQUAT)
            ->first();

        return $etat !== null
            && $etat->estSigne()
            && in_array($om->reference_om, $etat->referencesOm(), true);
    }

    /**
     * Contrôles automatiques présentés à la comptabilité pour l'aider à décider.
     * Ils n'engagent rien : la décision reste humaine (nom de l'agent, QR code).
     *
     * @return list<array{cle:string, ok:bool, libelle:string, detail:string}>
     */
    public function controles(OmPreuve $preuve): array
    {
        $om = $preuve->ordreMission;
        $mission = $om?->mission;
        $controles = [];

        if ($preuve->reference) {
            $doublon = $this->referenceUtiliseeAilleurs($preuve->reference, (int) $preuve->ordre_mission_id, $preuve->id);
            $controles[] = [
                'cle' => 'reference_unique',
                'ok' => ! $doublon,
                'libelle' => $doublon ? 'Référence déjà utilisée' : 'Référence jamais utilisée',
                'detail' => $doublon
                    ? "La référence {$preuve->reference} figure sur la preuve d'un autre ordre de mission."
                    : "Aucun autre ordre de mission ne porte la référence {$preuve->reference}.",
            ];
        } else {
            $controles[] = [
                'cle' => 'reference_unique',
                'ok' => false,
                'libelle' => 'Référence absente',
                'detail' => 'Aucune référence de preuve saisie (ex. PDM-2026-…).',
            ];
        }

        if ($preuve->date_realisation && $mission?->date_depart && $mission?->date_retour) {
            $date = Carbon::parse($preuve->date_realisation)->startOfDay();
            $dans = $date->betweenIncluded(
                Carbon::parse($mission->date_depart)->startOfDay(),
                Carbon::parse($mission->date_retour)->startOfDay(),
            );
            $controles[] = [
                'cle' => 'date_periode',
                'ok' => $dans,
                'libelle' => $dans ? 'Date dans la période de mission' : 'Date hors de la période de mission',
                'detail' => sprintf(
                    'Preuve du %s, mission du %s au %s.',
                    $date->format('d/m/Y'),
                    Carbon::parse($mission->date_depart)->format('d/m/Y'),
                    Carbon::parse($mission->date_retour)->format('d/m/Y'),
                ),
            ];
        } else {
            $controles[] = [
                'cle' => 'date_periode',
                'ok' => false,
                'libelle' => 'Date de réalisation absente',
                'detail' => 'Renseignez la date figurant sur la preuve pour la comparer à la période de mission.',
            ];
        }

        return $controles;
    }

    /** Lecture du fichier sur le disque privé (contenu brut). */
    public function contenu(OmPreuve $preuve): string
    {
        if (! Storage::disk('local')->exists($preuve->chemin)) {
            abort(404, 'Fichier de preuve introuvable sur le serveur.');
        }

        return Storage::disk('local')->get($preuve->chemin);
    }

    // ── Gardes ──

    /**
     * Seul un OM vivant dont le reliquat reste à payer se justifie : un OM
     * rejeté/annulé, un reliquat nul (exonération, part d'avance à 100 %),
     * un trop-perçu ou un reliquat déjà payé n'attendent aucune preuve.
     */
    private function exigerReliquatAJustifier(OrdreMission $om): void
    {
        if (in_array($om->statut, ['REJETE', 'ANNULE'], true)) {
            throw ValidationException::withMessages([
                'ordre_mission' => ["Cet ordre de mission est {$om->statut} : aucune preuve n'est attendue."],
            ]);
        }

        if ((int) $om->reliquat <= 0) {
            throw ValidationException::withMessages([
                'ordre_mission' => ["Cet ordre de mission n'a pas de reliquat à payer : aucune preuve n'est attendue."],
            ]);
        }

        $paye = Versement::where('ordre_mission_id', $om->id)
            ->where('type', 'RELIQUAT')
            ->where('statut', 'CONFIRME')
            ->exists();

        if ($paye) {
            throw ValidationException::withMessages([
                'ordre_mission' => ['Le reliquat de cet ordre de mission est déjà payé.'],
            ]);
        }
    }

    /**
     * Vérificateur non bénéficiaire (pendant des règles signataire et payeur, cf.
     * EtatPaiementService, LotPaiementService) : on ne décide pas de la preuve qui
     * débloque son propre reliquat. Personne reconnue par `users.agent_id`.
     */
    private function exigerVerificateurNonBeneficiaire(OmPreuve $preuve, User $user, string $action): void
    {
        $om = $preuve->ordreMission;

        if ($user->agent_id !== null && $om !== null && (int) $om->agent_id === (int) $user->agent_id) {
            throw ValidationException::withMessages([
                'verificateur' => ["Vous êtes bénéficiaire de cet ordre de mission (OM {$om->reference_om}) : {$action} de sa preuve revient à une autre personne."],
            ]);
        }
    }

    private function exigerNonFigee(OmPreuve $preuve): void
    {
        if ($this->estFigee($preuve)) {
            throw ValidationException::withMessages([
                'preuve' => ["Cette preuve est jointe à l'état des reliquats déjà signé : elle ne peut plus être modifiée. Rejetez d'abord l'état si elle doit changer."],
            ]);
        }
    }

    private function exigerReferenceLibre(string $reference, int $omId, ?int $saufPreuve = null): void
    {
        if ($this->referenceUtiliseeAilleurs($reference, $omId, $saufPreuve)) {
            throw ValidationException::withMessages([
                'reference' => ["La référence {$reference} est déjà utilisée pour un autre ordre de mission : une même preuve ne justifie qu'un seul OM."],
            ]);
        }
    }

    private function referenceUtiliseeAilleurs(string $reference, int $omId, ?int $saufPreuve = null): bool
    {
        return OmPreuve::where('reference', $reference)
            ->where('ordre_mission_id', '!=', $omId)
            ->where('statut', '!=', OmPreuve::REFUSEE)
            ->when($saufPreuve, fn ($q) => $q->where('id', '!=', $saufPreuve))
            ->exists();
    }

    /**
     * Vérifie le type d'après le CONTENU du fichier (pas l'extension annoncée).
     *
     * @return array{0:string, 1:string} [mime, extension]
     */
    private function controlerFichier(UploadedFile $fichier): array
    {
        $chemin = $fichier->getRealPath();
        $nom = $fichier->getClientOriginalName();

        if ($chemin === false || ! is_readable($chemin)) {
            throw ValidationException::withMessages(['fichiers' => ["Le fichier « {$nom} » n'a pas pu être lu."]]);
        }

        $entete = (string) file_get_contents($chemin, false, null, 0, 5);
        if ($entete === '%PDF-') {
            return ['application/pdf', 'pdf'];
        }

        $image = @getimagesize($chemin);
        if ($image !== false && in_array($image[2] ?? null, [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            return $image[2] === IMAGETYPE_PNG ? ['image/png', 'png'] : ['image/jpeg', 'jpg'];
        }

        throw ValidationException::withMessages([
            'fichiers' => ["Le fichier « {$nom} » n'est ni un PDF ni une photo (JPG, PNG)."],
        ]);
    }

    /** « pdm-2026-342552145483 » → « PDM-2026-342552145483 » ; vide → null. */
    private function normaliserReference(?string $reference): ?string
    {
        $reference = strtoupper(trim((string) $reference));

        return $reference === '' ? null : Str::limit($reference, 60, '');
    }

    private function texte(?string $valeur): ?string
    {
        $valeur = trim((string) $valeur);

        return $valeur === '' ? null : Str::limit($valeur, 250, '');
    }

    /** Nom d'origine affichable : sans chemin ni caractères de contrôle. */
    private function nomPropre(string $nom): string
    {
        $nom = basename(str_replace('\\', '/', $nom));
        $nom = preg_replace('/[\x00-\x1F\x7F]/u', '', $nom) ?? '';

        return $nom === '' ? 'preuve' : $nom;
    }

    /** Le brouillon de l'état des reliquats suit les décisions sur les preuves. */
    private function resynchroniser(OmPreuve $preuve): void
    {
        $missionId = (int) OrdreMission::whereKey($preuve->ordre_mission_id)->value('mission_id');
        DB::afterCommit(fn () => $this->etats->synchroniser($missionId));
    }
}
