<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EtatPaiement;
use App\Models\OmPreuve;
use App\Models\OrdreMission;
use App\Models\Versement;
use App\Services\AuditService;
use App\Services\PreuveService;
use App\Support\Devise;
use App\Support\JetonPortail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Portail PUBLIC de dépôt des preuves de mission par les agents (sans compte).
 *
 * L'agent s'identifie par le CODE de son organisation, la RÉFÉRENCE de son OM (imprimée sur le PDF remis)
 * et son MATRICULE. Il reçoit un jeton chiffré (APP_KEY), valable 2 heures et
 * limité à CET OM, qu'il présente dans l'en-tête `X-Jeton-Preuve`. Il ne voit
 * que son OM : ni les autres bénéficiaires, ni son numéro complet.
 *
 * Débit limité par IP (`throttle:portail`) contre le balayage des références.
 * Cf. docs/preuves-mission.md.
 */
class PortailPreuveController extends Controller
{
    public function __construct(private readonly PreuveService $service) {}

    /** Identification : référence de l'OM + matricule → jeton d'accès. */
    public function acces(Request $request): JsonResponse
    {
        $data = $request->validate([
            // Résolu par OrganisationPortail : fixe l'organisation dans laquelle on cherche.
            'organisation' => ['required', 'string', 'max:40'],
            'reference_om' => ['required', 'string', 'max:60'],
            'matricule' => ['required', 'string', 'max:40'],
        ], [
            'organisation.required' => 'Saisissez le code de votre organisation.',
            'reference_om.required' => 'Saisissez la référence de votre ordre de mission.',
            'matricule.required' => 'Saisissez votre matricule.',
        ]);

        $om = OrdreMission::with('agent')
            ->where('reference_om', trim($data['reference_om']))
            ->first();

        $matricule = Str::upper(trim($data['matricule']));
        $correspond = $om?->agent !== null
            && $om->agent->matricule !== null
            && hash_equals(Str::upper(trim((string) $om->agent->matricule)), $matricule);

        // Message unique : ne révèle pas si la référence existe.
        if (! $correspond || in_array($om->statut, ['REJETE', 'ANNULE'], true)) {
            throw ValidationException::withMessages([
                'matricule' => ["Organisation, référence de l'ordre de mission ou matricule incorrect."],
            ]);
        }

        AuditService::log(null, 'PORTAIL_ACCES', 'ordre_mission', $om->id, [
            'reference_om' => $om->reference_om,
        ]);

        return $this->success([
            'jeton' => JetonPortail::emettre($om),
            'expire_dans' => JetonPortail::DUREE * 60,
            'ordre' => $this->resume($om),
        ]);
    }

    /** Résumé de l'OM et suivi des preuves déposées. */
    public function ordre(Request $request): JsonResponse
    {
        return $this->success($this->resume($this->ordreDuJeton($request)));
    }

    /** Dépôt d'un ou plusieurs fichiers par l'agent. */
    public function deposer(Request $request): JsonResponse
    {
        $om = $this->ordreDuJeton($request);

        $data = $request->validate([
            'fichiers' => ['required', 'array', 'min:1', 'max:'.OmPreuve::FICHIERS_MAX],
            'fichiers.*' => ['required', 'file', 'mimes:'.implode(',', OmPreuve::MIMES), 'max:'.OmPreuve::TAILLE_MAX_KO],
            'reference' => ['nullable', 'string', 'max:60'],
            'date_realisation' => ['nullable', 'date'],
            'lieu' => ['nullable', 'string', 'max:250'],
            'certification' => ['accepted'],
        ], [
            'fichiers.required' => 'Joignez au moins un fichier.',
            'fichiers.max' => 'Au plus '.OmPreuve::FICHIERS_MAX.' fichiers par dépôt.',
            'fichiers.*.mimes' => 'Seuls les fichiers PDF, JPG et PNG sont acceptés.',
            'fichiers.*.max' => 'Un fichier ne doit pas dépasser 5 Mo.',
            'certification.accepted' => "Cochez la case certifiant l'authenticité de vos preuves.",
        ]);

        $preuves = $this->service->deposer($om, $request->file('fichiers', []), $data, OmPreuve::SOURCE_AGENT);

        return $this->created([
            'depot' => $preuves->first()?->depot,
            'deposee_le' => $preuves->first()?->created_at?->toISOString(),
            'nb_fichiers' => $preuves->count(),
            'ordre' => $this->resume($om->fresh('agent')),
        ], 'Preuves bien reçues : la comptabilité va les vérifier.');
    }

    private function ordreDuJeton(Request $request): OrdreMission
    {
        $jeton = JetonPortail::lire($request);
        $om = $jeton === null ? null : OrdreMission::with('agent')->find($jeton['om']);
        abort_if($om === null || in_array($om->statut, ['REJETE', 'ANNULE'], true), 401, 'Session expirée : identifiez-vous de nouveau.');

        return $om;
    }

    /**
     * Ce que l'agent voit de son OM. Le numéro Mobile Money est masqué (4
     * derniers chiffres) ; aucune donnée d'un autre bénéficiaire.
     *
     * @return array<string,mixed>
     */
    private function resume(OrdreMission $om): array
    {
        $om->loadMissing(['agent', 'mission', 'preuves', 'versements']);
        $avance = $om->versements->firstWhere('type', 'AVANCE');
        $reliquat = $om->versements->firstWhere('type', 'RELIQUAT');
        $justifie = $om->preuves->contains('statut', OmPreuve::ACCEPTEE);
        $enVerification = $om->preuves->contains('statut', OmPreuve::SOUMISE);
        $telephone = (string) ($reliquat?->telephone ?? $om->agent?->telephone ?? '');

        $suivi = match (true) {
            (int) $om->reliquat <= 0 => 'SANS_RELIQUAT',
            $reliquat?->statut === 'CONFIRME' => 'PAYE',
            $justifie => 'JUSTIFIE',
            $enVerification => 'EN_VERIFICATION',
            default => 'A_JUSTIFIER',
        };

        return [
            'symbole' => Devise::symbole(),
            'reference_om' => $om->reference_om,
            'beneficiaire' => $om->agent ? trim($om->agent->nom.' '.$om->agent->prenoms) : null,
            'mission' => [
                'objet' => $om->mission?->objet,
                'destination' => $om->mission?->destination,
                'date_depart' => $om->mission?->date_depart?->format('Y-m-d'),
                'date_retour' => $om->mission?->date_retour?->format('Y-m-d'),
            ],
            'nb_jours' => (int) $om->nb_jours,
            'avance' => ['montant' => (int) ($avance?->montant ?? $om->avance), 'paye' => $avance?->statut === 'CONFIRME'],
            'reliquat' => [
                'montant' => max(0, (int) $om->reliquat),
                'statut' => $suivi,
                'etape' => $suivi === 'JUSTIFIE' ? $this->etapeReliquat($om, $reliquat) : null,
            ],
            'operateur' => $reliquat?->operateur ?? $om->agent?->operateur,
            'telephone_fin' => $telephone !== '' ? substr(preg_replace('/\D/', '', $telephone) ?? '', -4) : null,
            'peut_deposer' => in_array($suivi, ['A_JUSTIFIER', 'EN_VERIFICATION', 'JUSTIFIE'], true),
            'preuves' => $om->preuves->sortByDesc('id')->map(fn (OmPreuve $p) => [
                'depot' => $p->depot,
                'nom' => $p->nom_original,
                'statut' => $p->statut,
                'motif_refus' => $p->motif_refus,
                'deposee_le' => $p->created_at?->toISOString(),
            ])->values(),
        ];
    }

    /**
     * Où en est le paiement d'un reliquat JUSTIFIÉ, en termes que l'agent comprend :
     *
     *   EN_PREPARATION   état des reliquats pas encore établi, en brouillon ou rejeté
     *   CONTROLE         état contrôlé, en attente du visa du DAF
     *   VISE_DAF         état visé, en attente de la validation du DG
     *   VALIDE           état validé : le fichier de paiement reste à produire
     *   AVANCE_A_VERSER  état validé, mais l'avance de l'OM n'est pas encore versée : le
     *                    reliquat ne part qu'après elle (Versement::scopeEligiblesLot)
     *   FICHIER_TRANSMIS fichier MTN / Moov produit, en attente de dépôt et de confirmation
     *   HORS_ETAT        preuve acceptée après la signature de l'état : l'OM n'y figure pas
     *                    (la comptabilité doit reprendre l'état, cf. docs/preuves-mission.md §5)
     *
     * Mission sans aucun état (circuit par OM, reprise de données) : VALIDE dès l'OM validé.
     */
    private function etapeReliquat(OrdreMission $om, ?Versement $reliquat): string
    {
        $etats = EtatPaiement::where('mission_id', $om->mission_id)->get();
        $etat = $etats->firstWhere('tranche', EtatPaiement::TRANCHE_RELIQUAT);

        if ($etat === null) {
            $circuitParOm = $etats->isEmpty() && $om->statut === 'VALIDE';

            return $circuitParOm ? $this->etapePaiement($om, $reliquat) : 'EN_PREPARATION';
        }

        if (in_array($etat->statut, ['BROUILLON', 'REJETE'], true)) {
            return 'EN_PREPARATION';
        }

        if (! in_array($om->reference_om, $etat->referencesOm(), true)) {
            return 'HORS_ETAT';
        }

        return match ($etat->statut) {
            'CONTROLE' => 'CONTROLE',
            'VISA_DAF' => 'VISE_DAF',
            default => $this->etapePaiement($om, $reliquat),
        };
    }

    /** Reliquat ouvert au paiement : avance d'abord, puis fichier produit. */
    private function etapePaiement(OrdreMission $om, ?Versement $reliquat): string
    {
        return match (true) {
            $reliquat?->statut === 'GENERE' => 'FICHIER_TRANSMIS',
            ! $om->avanceReglee() => 'AVANCE_A_VERSER',
            default => 'VALIDE',
        };
    }
}
