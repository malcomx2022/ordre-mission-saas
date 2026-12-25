<?php

namespace App\Services;

use App\Models\Etape;
use App\Models\Mission;
use App\Models\OmPreuve;
use App\Models\OrdreMission;
use App\Models\Pointage;
use App\Models\QrCode;
use App\Models\Site;
use App\Models\User;
use App\Models\VisaAccueil;
use App\Support\HorsConnexion;
use App\Support\Parametres;
use App\Support\PieceJointe;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Présence sur le terrain : passages signalés, QR codes temporaires, visas d'accueil, constat.
 *
 * Une position est un INDICE, jamais une preuve absolue ; son absence n'interdit rien. Chaque
 * situation a son issue : code affiché sur place, visa de la personne qui reçoit, pièce jointe,
 * et en dernier lieu la validation exceptionnelle et motivée d'un responsable.
 *
 * Constater une présence n'ouvre AUCUN paiement : l'attestation qui en découle rejoint les
 * preuves de mission, que la comptabilité accepte ou refuse comme les autres.
 */
class PresenceService
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly PreuveService $preuves,
        private readonly TerrainPdf $pdf,
    ) {}

    // ── La personne en mission ──

    /** @param  array{sens:string, etape_id?:?int, date?:?string, latitude?:?float, longitude?:?float, precision?:?float, code?:?string, note?:?string, cle_saisie?:?string, hors_connexion?:bool, saisi_le?:?string}  $data */
    public function signaler(Mission $mission, OrdreMission $ordre, array $data, User $user): Pointage
    {
        $transmission = HorsConnexion::champs($data);
        [$passage, $nouveau] = DB::transaction(function () use ($mission, $ordre, $data, $user, $transmission) {
            // La mission verrouillée sérialise deux envois de la même saisie.
            $cle = $data['cle_saisie'] ?? null;
            Mission::lockForUpdate()->findOrFail($mission->id);
            if ($cle !== null && ($deja = Pointage::where('ordre_mission_id', $ordre->id)->firstWhere('cle_saisie', $cle)) !== null) {
                return [$deja, false];
            }
            $mission = $this->ouverte($mission);
            $this->exigerOrdreEnVigueur($ordre);
            $etape = isset($data['etape_id']) ? $mission->etapes()->with('site')->findOrFail($data['etape_id']) : $this->etapeDuJour($mission, $data['date'] ?? null);
            $date = Carbon::parse($data['date'] ?? today())->startOfDay();
            $differe = ! $date->isToday();
            $this->exigerDatePlausible($mission, $date);
            $this->exigerSansDoublon($ordre, $etape, $data['sens'], $date);

            [$methode, $resultat, $explication, $champs] = match (true) {
                $transmission['hors_connexion'] => $this->declareHorsConnexion($mission, $etape?->site, $data),
                filled($data['code'] ?? null) => $this->parCode($mission, (string) $data['code'], $differe),
                isset($data['latitude'], $data['longitude']) && ! $differe && Parametres::presence()['position'] => $this->parPosition($etape?->site, $data),
                default => ['DECLARATION', 'JUSTIFICATIF_REQUIS', $differe
                    ? 'Signalé après coup, sans position ni code : une attestation, un visa ou une validation est attendu.'
                    : 'Signalé sans position ni code : une attestation, un visa ou une validation est attendu.', []],
            };

            return [$this->enregistrer($mission, $ordre, $etape, $transmission + [
                'cle_saisie' => $cle, 'sens' => $data['sens'], 'methode' => $methode, 'resultat' => $resultat, 'explication' => $explication,
                'date_passage' => $date, 'note' => $data['note'] ?? null,
            ] + $champs, $user->name, $user), true];
        });
        if ($nouveau) {
            $this->notifications->passageSignale($passage);
        }

        return $passage;
    }

    /** Attestation, titre de transport ou tampon photographié : un responsable l'examine. */
    public function joindre(Pointage $passage, UploadedFile $fichier, User $user): Pointage
    {
        $passage = PieceJointe::ranger($fichier, "passages/{$passage->mission_id}", function (array $piece) use ($passage, $user) {
            $this->ouverte($passage->mission);
            $passage = Pointage::lockForUpdate()->findOrFail($passage->id);
            if (! in_array($passage->resultat, ['JUSTIFICATIF_REQUIS', 'A_VERIFIER'], true)) {
                throw ValidationException::withMessages(['fichier' => ['Ce passage n’attend pas de justificatif.']]);
            }
            $ancien = $passage->chemin;
            $passage->update($piece + ['resultat' => 'A_VERIFIER', 'explication' => 'Justificatif joint, à examiner.']);
            AuditService::log($user, 'JOIN_PASSAGE', 'pointage', $passage->id, ['mission' => $passage->mission_id, 'empreinte' => $piece['empreinte']]);

            return [$passage, $ancien];
        });
        $this->notifications->passageSignale($passage);

        return $passage;
    }

    /** La personne concernée peut toujours contester un constat : il repasse devant un responsable. */
    public function contester(Pointage $passage, string $motif, User $user): Pointage
    {
        $passage = DB::transaction(function () use ($passage, $motif, $user) {
            $this->ouverte($passage->mission);
            $passage = Pointage::lockForUpdate()->findOrFail($passage->id);
            $passage->update(['resultat' => 'A_VERIFIER', 'explication' => 'Constat contesté par la personne concernée.', 'contestation' => $motif, 'conteste_le' => now()]);
            AuditService::log($user, 'CONTEST_PASSAGE', 'pointage', $passage->id, ['mission' => $passage->mission_id, 'motif' => $motif]);

            return $passage;
        });
        $this->notifications->passageSignale($passage);

        return $passage;
    }

    // ── Le responsable ──

    public function decider(Pointage $passage, bool $confirme, string $motif, User $user): Pointage
    {
        $passage = DB::transaction(function () use ($passage, $confirme, $motif, $user) {
            $this->exigerTiers($this->ouverte($passage->mission), $user);
            $passage = Pointage::lockForUpdate()->findOrFail($passage->id);
            $passage->update([
                'resultat' => $confirme ? 'CORROBORE' : 'ECARTE', 'motif' => $motif, 'explication' => $confirme ? 'Confirmé par un responsable.' : 'Écarté par un responsable.',
                'decide_par' => $user->id, 'decide_par_nom' => $user->name, 'decide_le' => now(),
            ]);
            AuditService::log($user, $confirme ? 'CONFIRM_PASSAGE' : 'DISMISS_PASSAGE', 'pointage', $passage->id, ['mission' => $passage->mission_id, 'motif' => $motif]);

            return $passage;
        });
        $this->notifications->passageDecide($passage);

        return $passage;
    }

    /** Validation exceptionnelle : rien d'autre n'était possible, un responsable en répond par écrit. */
    public function valider(Mission $mission, OrdreMission $ordre, string $sens, string $date, string $motif, ?int $etape, User $user): Pointage
    {
        $passage = DB::transaction(function () use ($mission, $ordre, $sens, $date, $motif, $etape, $user) {
            $mission = $this->ouverte($mission);
            $this->exigerTiers($mission, $user);
            $this->exigerOrdreEnVigueur($ordre);
            $date = Carbon::parse($date)->startOfDay();
            $this->exigerDatePlausible($mission, $date);
            $e = $etape !== null ? $mission->etapes()->findOrFail($etape) : $this->etapeDuJour($mission, $date->toDateString());

            return $this->enregistrer($mission, $ordre, $e, [
                'sens' => $sens, 'methode' => 'EXCEPTION', 'resultat' => 'CORROBORE', 'explication' => 'Validation exceptionnelle d’un responsable.', 'date_passage' => $date,
                'motif' => $motif, 'decide_par' => $user->id, 'decide_par_nom' => $user->name, 'decide_le' => now(),
            ], $user->name, $user);
        });
        $this->notifications->passageDecide($passage);

        return $passage;
    }

    /** QR code à afficher sur un site ou à remettre pour une mission. Il expire de lui-même. */
    public function creerQr(?Mission $mission, ?Site $site, int $heures, User $user): QrCode
    {
        if ($mission !== null) {
            $mission->exigerEnVigueur();
            $this->exigerTiers($mission, $user);
        }
        $qr = QrCode::create([
            // Sans caractère ambigu : il se recopie aussi à la main.
            'code' => collect(range(1, 10))->map(fn () => 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'[random_int(0, 30)])->implode(''),
            'mission_id' => $mission?->id, 'site_id' => $site?->id, 'lieu' => $site?->libelle ?? $mission->destination,
            'expire_le' => now()->addHours($heures), 'cree_par' => $user->id, 'cree_par_nom' => $user->name,
        ]);
        AuditService::log($user, 'CREATE_QR', 'qr_code', $qr->id, ['lieu' => $qr->lieu, 'expire_le' => $qr->expire_le->toISOString()]);

        return $qr;
    }

    public function revoquerQr(QrCode $qr, User $user): void
    {
        $qr->update(['revoque_le' => $qr->revoque_le ?? now()]);
        AuditService::log($user, 'REVOKE_QR', 'qr_code', $qr->id, ['lieu' => $qr->lieu]);
    }

    /**
     * Lien d'accueil. Remis par un responsable à un contact connu, sa signature vaut constat ;
     * demandé par la personne en mission, il ne peut viser que le contact approuvé avec la
     * demande, et la signature reste à vérifier.
     *
     * @param  array{etape_id?:?int, contact_nom?:?string, contact_fonction?:?string}  $data
     * @return array{0:VisaAccueil,1:string} [visa, jeton]
     */
    public function emettreVisa(Mission $mission, array $data, User $user, bool $responsable): array
    {
        return DB::transaction(function () use ($mission, $data, $user, $responsable) {
            $mission = $this->ouverte($mission);
            $etape = isset($data['etape_id']) ? $mission->etapes()->findOrFail($data['etape_id']) : $mission->etapes()->first();
            if ($responsable) {
                $this->exigerTiers($mission, $user);
            }
            $contact = $responsable && filled($data['contact_nom'] ?? null) ? $data['contact_nom'] : $etape?->contact_nom;
            if (blank($contact)) {
                throw ValidationException::withMessages(['contact_nom' => [$responsable
                    ? 'Indiquez la personne qui reçoit la mission.'
                    : 'Aucun contact n’a été approuvé pour cette étape : demandez le lien à votre responsable.']]);
            }

            $jeton = Str::random(40);
            $visa = VisaAccueil::create([
                'mission_id' => $mission->id, 'etape_id' => $etape?->id, 'lieu' => $etape?->lieu ?? $mission->destination,
                'contact_nom' => $contact, 'contact_fonction' => $responsable ? ($data['contact_fonction'] ?? null) : null, 'emis_par_responsable' => $responsable,
                'jeton_hash' => hash('sha256', $jeton), 'expire_le' => now()->addDays(Parametres::presence()['validite_visa']),
                'emis_par' => $user->id, 'emis_par_nom' => $user->name,
            ]);
            AuditService::log($user, 'CREATE_VISA', 'visa_accueil', $visa->id, ['mission' => $mission->id, 'lieu' => $visa->lieu, 'contact' => $contact]);

            return [$visa, $jeton];
        });
    }

    public function revoquerVisa(VisaAccueil $visa, User $user): void
    {
        $visa->update(['revoque_le' => $visa->revoque_le ?? now()]);
        AuditService::log($user, 'REVOKE_VISA', 'visa_accueil', $visa->id, ['mission' => $visa->mission_id]);
    }

    // ── La personne qui reçoit, sans compte ──

    public function visaParJeton(?string $jeton): VisaAccueil
    {
        $visa = is_string($jeton) && $jeton !== '' ? VisaAccueil::with(['mission.ordresActifs.agent', 'etape'])->firstWhere('jeton_hash', hash('sha256', $jeton)) : null;
        // Signé, il reste lisible jusqu'à son terme : l'attestation se télécharge encore.
        if ($visa === null || $visa->revoque_le !== null || $visa->expire_le->isPast() || $visa->mission->annulee_le !== null) {
            abort(404, __('Ce lien d’accueil n’existe pas, a expiré ou a été retiré.'));
        }

        return $visa;
    }

    /**
     * Atteste l'arrivée, puis le départ (ensemble ou en deux fois). Chaque personne reconnue
     * présente reçoit son passage.
     *
     * @param  array{ordres?:list<int>, nom?:?string, fonction?:?string, arrivee?:?string, depart?:?string, observation?:?string}  $data
     */
    public function signerVisa(VisaAccueil $visa, array $data): VisaAccueil
    {
        [$visa, $passages] = DB::transaction(function () use ($visa, $data) {
            $mission = $this->ouverte($visa->mission);
            $visa = VisaAccueil::lockForUpdate()->findOrFail($visa->id);
            $premiere = $visa->signe_le === null;
            if (! $premiere && ($visa->depart !== null || blank($data['depart'] ?? null))) {
                throw ValidationException::withMessages(['visa' => [__('Cette attestation est déjà signée.')]]);
            }
            $arrivee = $premiere ? Carbon::parse($data['arrivee'])->startOfDay() : $visa->arrivee;
            $depart = filled($data['depart'] ?? null) ? Carbon::parse($data['depart'])->startOfDay() : null;
            $this->exigerDatePlausible($mission, $arrivee, 'arrivee');
            if ($depart !== null) {
                $this->exigerDatePlausible($mission, $depart, 'depart');
                if ($depart->lt($arrivee)) {
                    throw ValidationException::withMessages(['depart' => [__('Le départ précède l’arrivée.')]]);
                }
            }

            $connus = $mission->ordresActifs()->get();
            $presents = $connus->whereIn('id', $premiere ? $data['ordres'] : $visa->ordres)->values();
            if ($presents->isEmpty()) {
                throw ValidationException::withMessages(['ordres' => [__('Indiquez au moins une personne reçue.')]]);
            }

            $visa->fill($premiere ? [
                'signataire_nom' => $data['nom'], 'signataire_fonction' => $data['fonction'], 'ordres' => $presents->pluck('id')->all(),
                'arrivee' => $arrivee, 'signe_le' => now()->startOfSecond(),
            ] : []);
            $visa->fill(['depart' => $depart, 'observation' => $data['observation'] ?? $visa->observation]);
            $visa->sceau = $this->sceller($visa);
            $visa->save();

            $sur = $visa->emis_par_responsable;
            $passages = [];
            foreach (array_filter(['ARRIVEE' => $premiere ? $arrivee : null, 'DEPART' => $depart]) as $sens => $date) {
                foreach ($presents as $ordre) {
                    $passages[] = $this->enregistrer($mission, $ordre, $visa->etape, [
                        'sens' => $sens, 'methode' => 'VISA', 'date_passage' => $date, 'visa_id' => $visa->id, 'lieu' => $visa->lieu,
                        'resultat' => $sur ? 'CORROBORE' : 'A_VERIFIER',
                        'explication' => Str::limit($sur
                            ? "Attesté par {$visa->signataire_nom}, {$visa->signataire_fonction}."
                            : "Attesté par {$visa->signataire_nom} ; lien remis par la personne en mission, à vérifier auprès du contact.", 295),
                    ], "{$visa->signataire_nom} (accueil)", null);
                }
            }
            AuditService::log(null, 'SIGN_VISA', 'visa_accueil', $visa->id, ['mission' => $mission->id, 'signataire' => $visa->signataire_nom, 'arrivee' => $arrivee->toDateString(), 'depart' => $depart?->toDateString()]);

            return [$visa, $passages];
        });
        foreach ($passages as $p) {
            $this->notifications->passageSignale($p);
        }

        return $visa;
    }

    public function visaIntact(VisaAccueil $visa): bool
    {
        return $visa->sceau !== null && hash_equals($visa->sceau, $this->sceller($visa));
    }

    // ── Attestation de passage ──

    /**
     * Verse aux preuves de mission l'attestation des passages constatés (sans coordonnées).
     * La comptabilité l'examine ensuite : établir n'est pas accepter.
     */
    public function verserAttestation(OrdreMission $ordre, User $user): OmPreuve
    {
        $mission = $ordre->mission;
        $mission->exigerEnVigueur();
        $this->exigerTiers($mission, $user);
        $passages = Pointage::with('visa')->where('ordre_mission_id', $ordre->id)->where('resultat', 'CORROBORE')->orderBy('date_passage')->orderBy('id')->get();
        if (! $passages->contains('sens', 'ARRIVEE')) {
            throw ValidationException::withMessages(['passages' => ['Aucune arrivée n’est encore constatée pour cet ordre : l’attestation ne peut pas être établie.']]);
        }
        if (OmPreuve::where('ordre_mission_id', $ordre->id)->where('source', OmPreuve::SOURCE_TERRAIN)->where('statut', '!=', OmPreuve::REFUSEE)->exists()) {
            throw ValidationException::withMessages(['passages' => ['L’attestation de cet ordre est déjà versée aux preuves de mission.']]);
        }

        $fichier = tempnam(sys_get_temp_dir(), 'att');
        try {
            file_put_contents($fichier, $this->pdf->attestation($ordre, $passages, $user));
            $nom = 'attestation-passage-'.Str::slug($ordre->reference_om).'.pdf';

            return $this->preuves->deposer($ordre, [new UploadedFile($fichier, $nom, 'application/pdf', null, true)], [
                'date_realisation' => $passages->firstWhere('sens', 'ARRIVEE')->date_passage->toDateString(), 'lieu' => $passages->first()->lieu,
            ], OmPreuve::SOURCE_TERRAIN, $user)->first();
        } finally {
            @unlink($fichier);
        }
    }

    /** Efface les positions au terme de la durée de conservation ; le constat, lui, reste. */
    public function effacerPositions(): int
    {
        return Pointage::whereNotNull('latitude')->where('enregistre_le', '<', now()->subDays(Parametres::presence()['conservation']))
            ->update(['latitude' => null, 'longitude' => null, 'position_effacee_le' => now()]);
    }

    // ── Règles ──

    /**
     * Saisie transmise après coup : un code ou une position aident le responsable, mais rien n'a été
     * vérifié en temps réel. Au mieux « à vérifier ».
     *
     * @return array{0:string,1:string,2:string,3:array<string,mixed>}
     */
    private function declareHorsConnexion(Mission $mission, ?Site $site, array $data): array
    {
        $aVerifier = fn (array $c, string $suite) => [$c[0], 'A_VERIFIER', 'Déclaré hors connexion. '.$suite, $c[3]];
        if (filled($data['code'] ?? null)) {
            $qr = $this->code($mission, (string) $data['code']);
            $saisi = Carbon::parse($data['saisi_le']);
            if ($qr !== null && $saisi->between($qr->created_at ?? $saisi, $qr->revoque_le ?? $qr->expire_le)) {
                return $aVerifier(['QR', '', '', ['qr_code_id' => $qr->id, 'lieu' => $qr->lieu]], "Code du lieu relevé : {$qr->lieu}, valable à l’heure déclarée.");
            }

            return ['DECLARATION', 'JUSTIFICATIF_REQUIS', 'Déclaré hors connexion, avec un code qui n’était pas valable : une attestation, un visa ou une validation est attendu.', []];
        }
        if (isset($data['latitude'], $data['longitude']) && Parametres::presence()['position']) {
            $p = $this->parPosition($site, $data);

            return $aVerifier($p, $p[2]);
        }

        return ['DECLARATION', 'JUSTIFICATIF_REQUIS', 'Déclaré hors connexion, sans position ni code : une attestation, un visa ou une validation est attendu.', []];
    }

    /** Code d'un lieu de cette mission, quel que soit son état. */
    private function code(Mission $mission, string $code): ?QrCode
    {
        $qr = QrCode::firstWhere('code', Str::upper(preg_replace('/[^A-Za-z0-9]/', '', $code)));

        return $qr !== null && ($qr->mission_id === $mission->id || ($qr->site_id !== null && $mission->etapes()->where('site_id', $qr->site_id)->exists())) ? $qr : null;
    }

    /** @return array{0:string,1:string,2:string,3:array<string,mixed>} */
    private function parCode(Mission $mission, string $code, bool $differe): array
    {
        $qr = $this->code($mission, $code);
        $motif = match (true) {
            $qr === null => 'Ce code n’est pas celui d’un lieu de cette mission.',
            $qr->revoque_le !== null || $qr->expire_le->isPast() => 'Ce code a expiré : demandez-en un nouveau sur place.',
            $differe => 'Un code affiché sur place s’emploie le jour même.',
            default => null,
        };
        if ($motif !== null) {
            throw ValidationException::withMessages(['code' => [$motif]]);
        }

        return ['QR', 'CORROBORE', "Code affiché sur place : {$qr->lieu}.", ['qr_code_id' => $qr->id, 'lieu' => $qr->lieu]];
    }

    /** @return array{0:string,1:string,2:string,3:array<string,mixed>} */
    private function parPosition(?Site $site, array $data): array
    {
        $reglage = Parametres::presence();
        $precision = (int) round($data['precision'] ?? 0);
        $champs = ['latitude' => $data['latitude'], 'longitude' => $data['longitude'], 'precision_m' => $precision];
        if ($site?->latitude === null || $site->longitude === null) {
            return ['POSITION', 'A_VERIFIER', 'Position reçue, mais le lieu prévu n’a pas de coordonnées connues.', $champs];
        }

        $distance = self::distance($site->latitude, $site->longitude, (float) $data['latitude'], (float) $data['longitude']);
        $rayon = $site->rayon ?? $reglage['rayon'];
        $champs['distance_m'] = $distance;

        return match (true) {
            $precision > $reglage['precision_max'] => ['POSITION', 'A_VERIFIER', "Position trop imprécise (± {$precision} m) pour conclure.", $champs],
            $distance <= $rayon => ['POSITION', 'CORROBORE', "Position à {$distance} m du lieu prévu (± {$precision} m).", $champs],
            default => ['POSITION', 'A_VERIFIER', "Position à {$distance} m du lieu prévu, au-delà du périmètre de {$rayon} m.", $champs],
        };
    }

    /** Distance à la surface de la Terre, en mètres. */
    public static function distance(float $lat1, float $lon1, float $lat2, float $lon2): int
    {
        $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lon2 - $lon1) / 2) ** 2;

        return (int) round(2 * 6371000 * asin(min(1.0, sqrt($a))));
    }

    private function enregistrer(Mission $mission, OrdreMission $ordre, ?Etape $etape, array $champs, string $auteur, ?User $user): Pointage
    {
        $passage = Pointage::create($champs + [
            'mission_id' => $mission->id, 'ordre_mission_id' => $ordre->id, 'etape_id' => $etape?->id, 'lieu' => $etape?->lieu ?? $mission->destination,
            'enregistre_le' => now(), 'enregistre_par_nom' => $auteur,
        ]);
        // Aucune coordonnée au journal : il se conserve plus longtemps qu'elles.
        AuditService::log($user, 'RECORD_PASSAGE', 'pointage', $passage->id, [
            'mission' => $mission->id, 'reference_om' => $ordre->reference_om, 'sens' => $passage->sens, 'methode' => $passage->methode, 'resultat' => $passage->resultat,
        ]);

        return $passage;
    }

    /** Étape en cours à cette date ; à défaut la première. */
    private function etapeDuJour(Mission $mission, ?string $date): ?Etape
    {
        $jour = $date ?? today()->toDateString();
        $etapes = $mission->etapes()->with('site')->get();

        return $etapes->first(fn (Etape $e) => $e->date_arrivee->toDateString() <= $jour && $jour <= $e->date_depart->toDateString()) ?? $etapes->first();
    }

    private function exigerSansDoublon(OrdreMission $ordre, ?Etape $etape, string $sens, Carbon $date): void
    {
        $existe = Pointage::where(['ordre_mission_id' => $ordre->id, 'etape_id' => $etape?->id, 'sens' => $sens])
            ->whereDate('date_passage', $date)->where('resultat', 'CORROBORE')->exists();
        if ($existe) {
            throw ValidationException::withMessages(['sens' => ['Ce passage est déjà constaté.']]);
        }
    }

    /** Les retards et départs anticipés existent : la date se juge large, mais jamais dans l'avenir. */
    private function exigerDatePlausible(Mission $mission, Carbon $date, string $champ = 'date'): void
    {
        $motif = match (true) {
            $date->isAfter(today()) => __('Un passage se signale une fois fait : la date ne peut pas être à venir.'),
            $date->lt($mission->date_depart->copy()->subDays(7)), $date->gt($mission->date_retour->copy()->addDays(30)) => __('Cette date est trop éloignée de celles de la mission.'),
            default => null,
        };
        if ($motif !== null) {
            throw ValidationException::withMessages([$champ => [$motif]]);
        }
    }

    private function exigerOrdreEnVigueur(OrdreMission $ordre): void
    {
        if (in_array($ordre->statut, ['REJETE', 'ANNULE'], true)) {
            throw ValidationException::withMessages(['ordre' => ['Cet ordre de mission n’est plus en vigueur.']]);
        }
    }

    private function exigerTiers(Mission $mission, User $user): void
    {
        if ($mission->comprend($user)) {
            throw ValidationException::withMessages(['responsable' => ['Vous prenez part à cette mission : ce constat revient à une autre personne.']]);
        }
    }

    /** À appeler dans une transaction : la clôture attend ou l'emporte. */
    private function ouverte(Mission $mission): Mission
    {
        $mission = Mission::lockForUpdate()->findOrFail($mission->id);
        $mission->exigerEnVigueur();

        return $mission;
    }

    private function sceller(VisaAccueil $v): string
    {
        return hash_hmac('sha256', implode('|', [
            $v->id, $v->mission_id, $v->lieu, $v->contact_nom, $v->signataire_nom, $v->signataire_fonction, implode(',', $v->ordres),
            $v->arrivee->toDateString(), $v->depart?->toDateString(), $v->observation, $v->signe_le->toISOString(),
        ]), (string) config('app.key'));
    }
}
