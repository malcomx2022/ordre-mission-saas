<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Mission;
use App\Models\OrdreMission;
use App\Models\Pointage;
use App\Models\QrCode;
use App\Models\Site;
use App\Models\VisaAccueil;
use App\Services\CarnetService;
use App\Services\PresenceService;
use App\Services\TerrainPdf;
use App\Support\CodeQr;
use App\Support\HorsConnexion;
use App\Support\Langue;
use App\Support\Organisations\Contexte;
use App\Support\Permissions;
use App\Support\PieceJointe;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Passages sur le terrain : signalés depuis le carnet, constatés par un responsable. */
class PresenceController extends Controller
{
    public function __construct(private readonly PresenceService $service, private readonly CarnetService $carnet) {}

    // ── Depuis le carnet (sa propre mission) ──

    public function signaler(Request $request, int $mission): JsonResponse
    {
        [$m, $ordre] = $this->mienne($request, $mission);
        $data = $request->validate([
            'sens' => 'required|in:ARRIVEE,DEPART', 'etape_id' => 'nullable|integer', 'date' => 'nullable|required_if:hors_connexion,true|date_format:Y-m-d',
            'latitude' => 'nullable|required_with:longitude|numeric|between:-90,90', 'longitude' => 'nullable|required_with:latitude|numeric|between:-180,180',
            'precision' => 'nullable|numeric|between:0,1000000', 'code' => 'nullable|string|max:40', 'note' => 'nullable|string|max:1000',
        ] + HorsConnexion::regles());
        $data['hors_connexion'] = $request->boolean('hors_connexion');
        $passage = $this->service->signaler($m, $ordre, $data, $request->user());

        return $this->success(self::presenter($passage), $passage->resultat === 'CORROBORE' ? 'Passage constaté.' : 'Passage enregistré : '.lcfirst($passage->explication), 201);
    }

    public function joindre(Request $request, int $mission, int $pointage): JsonResponse
    {
        $passage = $this->mien($request, $mission, $pointage);
        $request->validate(['fichier' => 'required|file|max:5120'], ['fichier.max' => 'Le fichier dépasse 5 Mo.']);

        return $this->success(self::presenter($this->service->joindre($passage, $request->file('fichier'), $request->user())), 'Justificatif joint : un responsable l’examinera.');
    }

    public function contester(Request $request, int $mission, int $pointage): JsonResponse
    {
        $passage = $this->mien($request, $mission, $pointage);
        $data = $request->validate(['motif' => 'required|string|min:5|max:1000']);

        return $this->success(self::presenter($this->service->contester($passage, $data['motif'], $request->user())), 'Contestation transmise.');
    }

    /** Lien pour le contact approuvé de l'étape. */
    public function demanderVisa(Request $request, int $mission): JsonResponse
    {
        $data = $request->validate(['etape_id' => 'nullable|integer']);
        [$m] = $this->mienne($request, $mission);
        [$visa, $jeton] = $this->service->emettreVisa($m, $data, $request->user(), false);

        return $this->success($this->presenterVisa($visa) + ['lien' => self::lien($jeton)], 'Lien d’accueil prêt à remettre.', 201);
    }

    public function attestationVierge(Request $request, TerrainPdf $pdf, int $mission)
    {
        [$m, $ordre] = $this->mienne($request, $mission);
        $langue = $request->validate(['langue' => 'sometimes|'.Langue::regle()])['langue'] ?? 'fr';

        return self::pdf($pdf->vierge($m, $ordre, $langue), 'attestation-a-signer.pdf');
    }

    /** Pièce d'un passage : la personne concernée, ou qui constate les présences. */
    public function piece(Request $request, Pointage $pointage)
    {
        $user = $request->user();
        abort_unless($user->hasPermission(Permissions::PRESENCES_VALIDER) || ($user->agent_id !== null && $pointage->ordreMission->agent_id === $user->agent_id), 404);

        return PieceJointe::telecharger($pointage);
    }

    // ── Responsable ──

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['resultat' => 'sometimes|in:CORROBORE,A_VERIFIER,JUSTIFICATIF_REQUIS,ECARTE,A_TRAITER', 'mission' => 'sometimes|integer']);
        $resultat = $data['resultat'] ?? 'A_TRAITER';
        $passages = Pointage::with(['ordreMission.agent', 'mission'])
            ->when(isset($data['mission']), fn ($q) => $q->where('mission_id', $data['mission']))
            ->when(! isset($data['mission']) && $resultat === 'A_TRAITER', fn ($q) => $q->whereIn('resultat', ['A_VERIFIER', 'JUSTIFICATIF_REQUIS'])
                ->whereHas('mission', fn ($m) => $m->whereNull('close_le')->whereNull('annulee_le'))
                // Déjà constaté autrement, au même endroit et dans le même sens : plus rien à examiner.
                ->whereNotExists(fn ($c) => $c->from('pointages as constat')->selectRaw('1')->whereColumn('constat.ordre_mission_id', 'pointages.ordre_mission_id')
                    ->whereColumn('constat.sens', 'pointages.sens')->where('constat.resultat', 'CORROBORE')
                    ->where(fn ($e) => $e->whereNull('constat.etape_id')->orWhereNull('pointages.etape_id')->orWhereColumn('constat.etape_id', 'pointages.etape_id'))))
            ->when($resultat !== 'A_TRAITER', fn ($q) => $q->where('resultat', $resultat))
            ->orderByDesc('id')->limit(200)->get();

        return $this->success($passages->map(fn (Pointage $p) => self::presenter($p) + [
            'mission_id' => $p->mission_id, 'objet' => $p->mission->objet, 'agent' => $p->ordreMission->agent->nom_complet, 'reference_om' => $p->ordreMission->reference_om,
            // Coordonnées réservées à qui constate ; elles s'effacent au terme de leur conservation.
            'position' => $p->latitude === null ? null : ['latitude' => $p->latitude, 'longitude' => $p->longitude, 'precision' => $p->precision_m],
            'position_effacee' => $p->position_effacee_le !== null,
        ]));
    }

    /**
     * Missions parties, non closes, et ce qui leur manque : sans GPS ni réseau, une mission n'a
     * aucun passage à examiner, et n'apparaîtrait donc dans aucune file.
     */
    public function missions(Request $request): JsonResponse
    {
        $data = $request->validate(['search' => 'nullable|string|max:100', 'manque' => 'sometimes|boolean']);
        $motif = filled($data['search'] ?? null) ? '%'.addcslashes($data['search'], '%_\\').'%' : null;
        $sansArrivee = fn ($q) => $q->whereNotIn('statut', ['REJETE', 'ANNULE'])->whereDoesntHave('passages', fn ($p) => $p->where('sens', 'ARRIVEE')->where('resultat', 'CORROBORE'));

        return $this->success(Mission::whereNull('close_le')->whereNull('annulee_le')->where('date_depart', '<=', today())->whereHas('ordresActifs')
            ->when($request->boolean('manque'), fn ($q) => $q->whereHas('ordresMission', $sansArrivee))
            ->when($motif, fn ($q) => $q->where(fn ($w) => $w->where('objet', 'ilike', $motif)->orWhere('destination', 'ilike', $motif)))
            ->withCount(['ordresActifs as ordres', 'ordresMission as sans_arrivee' => $sansArrivee])
            ->orderByDesc('date_depart')->orderByDesc('id')->limit(100)->get()->map(fn (Mission $m) => [
                'id' => $m->id, 'objet' => $m->objet, 'destination' => $m->destination, 'date_depart' => $m->date_depart->toDateString(), 'date_retour' => $m->date_retour->toDateString(),
                'ordres' => $m->ordres, 'sans_arrivee' => $m->sans_arrivee,
            ]));
    }

    /** Une mission vue par qui constate : ses ordres, ses étapes, ses codes et ses liens. */
    public function mission(Request $request, Mission $mission): JsonResponse
    {
        return $this->success([
            'id' => $mission->id, 'objet' => $mission->objet, 'destination' => $mission->destination, 'close' => $mission->close_le !== null,
            'date_depart' => $mission->date_depart->toDateString(), 'date_retour' => $mission->date_retour->toDateString(),
            'concerne' => $mission->comprend($request->user()),
            'ordres' => $mission->ordresActifs()->with(['agent', 'passages', 'preuves'])->get()->map(fn (OrdreMission $o) => [
                'id' => $o->id, 'reference' => $o->reference_om, 'agent' => $o->agent->nom_complet, 'passages' => $o->passages->map(self::presenter(...)),
                'attestation_versee' => $o->preuves->contains(fn ($p) => $p->source === 'TERRAIN' && $p->statut !== 'REFUSEE'),
            ]),
            'etapes' => $mission->etapes()->get()->map(fn ($e) => ['id' => $e->id, 'lieu' => $e->lieu, 'contact_nom' => $e->contact_nom, 'date_arrivee' => $e->date_arrivee->toDateString()]),
            'qr' => QrCode::where('mission_id', $mission->id)->orderByDesc('id')->get()->map($this->presenterQr(...)),
            'visas' => VisaAccueil::where('mission_id', $mission->id)->orderByDesc('id')->get()->map($this->presenterVisa(...)),
        ]);
    }

    public function decider(Request $request, Pointage $pointage): JsonResponse
    {
        $data = $request->validate(['confirme' => 'required|boolean', 'motif' => 'required|string|min:5|max:1000']);

        return $this->success(self::presenter($this->service->decider($pointage, $request->boolean('confirme'), $data['motif'], $request->user())), 'Décision enregistrée.');
    }

    public function valider(Request $request, OrdreMission $ordre): JsonResponse
    {
        $data = $request->validate(['sens' => 'required|in:ARRIVEE,DEPART', 'date' => 'required|date_format:Y-m-d', 'motif' => 'required|string|min:10|max:1000', 'etape_id' => 'nullable|integer']);
        $passage = $this->service->valider($ordre->mission, $ordre, $data['sens'], $data['date'], $data['motif'], $data['etape_id'] ?? null, $request->user());

        return $this->success(self::presenter($passage), 'Validation exceptionnelle enregistrée.', 201);
    }

    public function verserAttestation(Request $request, OrdreMission $ordre): JsonResponse
    {
        $preuve = $this->service->verserAttestation($ordre, $request->user());

        return $this->success(['preuve_id' => $preuve->id, 'statut' => $preuve->statut], 'Attestation versée aux preuves : la comptabilité l’examinera.', 201);
    }

    public function creerVisa(Request $request, Mission $mission): JsonResponse
    {
        $data = $request->validate(['etape_id' => 'nullable|integer', 'contact_nom' => 'nullable|string|max:150', 'contact_fonction' => 'nullable|string|max:150']);
        [$visa, $jeton] = $this->service->emettreVisa($mission, $data, $request->user(), true);

        return $this->success($this->presenterVisa($visa) + ['lien' => self::lien($jeton)], 'Lien d’accueil prêt : il ne s’affichera plus ensuite.', 201);
    }

    public function revoquerVisa(Request $request, VisaAccueil $visa): JsonResponse
    {
        $this->service->revoquerVisa($visa, $request->user());

        return $this->success(null, 'Lien retiré.');
    }

    public function qr(): JsonResponse
    {
        return $this->success([
            'codes' => QrCode::whereNull('revoque_le')->where('expire_le', '>', now())->orderByDesc('id')->limit(100)->get()->map($this->presenterQr(...)),
            'sites' => Site::where('actif', true)->orderBy('libelle')->get(['id', 'libelle']),
        ]);
    }

    public function creerQr(Request $request): JsonResponse
    {
        $data = $request->validate(['mission_id' => 'nullable|required_without:site_id|prohibits:site_id|integer', 'site_id' => 'nullable|integer', 'heures' => 'required|integer|between:1,72']);
        $qr = $this->service->creerQr(
            isset($data['mission_id']) ? Mission::findOrFail($data['mission_id']) : null,
            isset($data['site_id']) ? Site::findOrFail($data['site_id']) : null, $data['heures'], $request->user(),
        );

        return $this->success($this->presenterQr($qr), 'Code prêt à afficher.', 201);
    }

    public function revoquerQr(Request $request, QrCode $qr): JsonResponse
    {
        $this->service->revoquerQr($qr, $request->user());

        return $this->success(null, 'Code retiré.');
    }

    // ── Présentation ──

    /** Sans coordonnées : cette forme va aussi dans le carnet, conservé par le téléphone. */
    public static function presenter(Pointage $p): array
    {
        return [
            'id' => $p->id, 'etape_id' => $p->etape_id, 'sens' => $p->sens, 'methode' => $p->methode, 'lieu' => $p->lieu, 'date' => $p->date_passage->toDateString(),
            'enregistre_le' => $p->enregistre_le->toISOString(), 'enregistre_par' => $p->enregistre_par_nom, 'resultat' => $p->resultat, 'explication' => $p->explication,
            'note' => $p->note, 'piece' => $p->nom_original, 'motif' => $p->motif, 'decide_par' => $p->decide_par_nom, 'decide_le' => $p->decide_le?->toISOString(), 'contestation' => $p->contestation,
            'hors_connexion' => (bool) $p->hors_connexion, 'declare_le' => $p->declare_le?->toISOString(),
        ];
    }

    private function presenterVisa(VisaAccueil $v): array
    {
        return [
            'id' => $v->id, 'lieu' => $v->lieu, 'contact' => $v->contact_nom, 'emis_par' => $v->emis_par_nom, 'expire_le' => $v->expire_le->toISOString(),
            'etat' => match (true) {
                $v->revoque_le !== null => 'RETIRE', $v->signe_le !== null => 'SIGNE', $v->expire_le->isPast() => 'EXPIRE', default => 'EN_ATTENTE'
            },
            'signataire' => $v->signataire_nom, 'signataire_fonction' => $v->signataire_fonction, 'arrivee' => $v->arrivee?->toDateString(), 'depart' => $v->depart?->toDateString(),
            'observation' => $v->observation, 'intact' => $v->signe_le ? $this->service->visaIntact($v) : null,
        ];
    }

    private function presenterQr(QrCode $q): array
    {
        return [
            'id' => $q->id, 'code' => $q->code, 'lieu' => $q->lieu, 'expire_le' => $q->expire_le->toISOString(), 'actif' => $q->revoque_le === null && $q->expire_le->isFuture(),
            // L'appareil photo ouvre le carnet, code prérempli.
            'qr' => CodeQr::dataUri(rtrim((string) config('app.frontend_url'), '/').'/carnet?code='.$q->code),
        ];
    }

    private static function lien(string $jeton): string
    {
        // Après « # » : le jeton n'atteint ni les journaux d'accès ni l'en-tête Referer.
        $code = DB::table('organisations')->where('id', Contexte::id())->value('code');

        return rtrim((string) config('app.frontend_url'), '/')."/accueil/{$code}#{$jeton}";
    }

    public static function pdf(string $contenu, string $nom)
    {
        return response($contenu, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"{$nom}\"", 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    /** @return array{0:Mission,1:OrdreMission} */
    private function mienne(Request $request, int $mission): array
    {
        $m = $this->carnet->mission($mission, $request->user());

        return [$m, $m->ordresMission()->where('agent_id', $request->user()->agent_id)->firstOrFail()];
    }

    private function mien(Request $request, int $mission, int $pointage): Pointage
    {
        [$m, $ordre] = $this->mienne($request, $mission);

        return Pointage::where('mission_id', $m->id)->where('ordre_mission_id', $ordre->id)->findOrFail($pointage);
    }
}
