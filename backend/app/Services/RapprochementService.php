<?php

namespace App\Services;

use App\Models\LotPaiement;
use App\Models\RelevePaiement;
use App\Models\User;
use App\Models\Versement;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Rapprochement semi-automatique d'un lot déposé avec le relevé de l'opérateur.
 *
 * Le relevé (CSV, texte ou .xlsx) est comparé aux versements du lot : l'application PROPOSE
 * « payé » ou « en échec », une personne CONFIRME chaque versement. Aucune ligne ne vaut
 * paiement d'elle-même. Un échec sort du lot et repart dans un lot complémentaire.
 *
 * Les colonnes se reconnaissent à leur intitulé ; à défaut, la personne les désigne, car la
 * présentation du relevé dépend de l'opérateur et du compte.
 */
class RapprochementService
{
    private const LIGNES_MAX = 5000;

    /** Ordre d'examen : le plus précis d'abord. */
    private const COLONNES = [
        'telephone' => '/msisdn|telephone|phone|mobile|numero|beneficiaire|receiver|payee/',
        'montant' => '/montant|amount/',
        'statut' => '/statut|status|etat|resultat|result/',
        'reference' => '/reference|transaction|txn|\bid\b/',
    ];

    public function __construct(private readonly LotPaiementService $lots) {}

    /**
     * @param  array<string,int|null>  $colonnes  colonnes désignées à la main (rang à partir de 0)
     * @return array{colonnes:array<string,?int>, entetes:list<string>, releve:?RelevePaiement}
     */
    public function importer(LotPaiement $lot, UploadedFile $fichier, array $colonnes, User $user): array
    {
        $this->exigerGenere($lot);
        $table = $this->lire($fichier);
        $entetes = array_map(fn ($v) => trim((string) $v), array_shift($table) ?? []);
        if ($table === []) {
            throw ValidationException::withMessages(['fichier' => ['Ce relevé ne contient aucune ligne sous ses intitulés.']]);
        }
        if (count($table) > self::LIGNES_MAX) {
            throw ValidationException::withMessages(['fichier' => ['Ce relevé dépasse '.self::LIGNES_MAX.' lignes : exportez la seule période du lot.']]);
        }

        $colonnes = $this->reperer($entetes, $colonnes);
        if ($colonnes['telephone'] === null || $colonnes['montant'] === null) {
            return ['colonnes' => $colonnes, 'entetes' => $entetes, 'releve' => null];
        }

        $valeur = fn (array $l, string $c) => $colonnes[$c] === null ? '' : trim((string) ($l[$colonnes[$c]] ?? ''));
        $lignes = [];
        foreach ($table as $i => $l) {
            $telephone = preg_replace('/\D/', '', $valeur($l, 'telephone'));
            if (strlen($telephone) < 8) {
                continue;   // ligne de total, ligne vide
            }
            $lignes[] = [
                'rang' => $i + 2, 'telephone' => $telephone, 'montant' => $this->montant($valeur($l, 'montant')),
                'statut' => Str::limit($valeur($l, 'statut'), 80, ''), 'reference' => Str::limit($valeur($l, 'reference'), 80, '') ?: null,
            ];
        }
        if ($lignes === []) {
            throw ValidationException::withMessages(['fichier' => ['Aucun numéro de téléphone lisible dans la colonne « '.$entetes[$colonnes['telephone']].' ».']]);
        }

        $releve = DB::transaction(function () use ($lot, $fichier, $lignes, $user) {
            // Un seul relevé en cours par lot : le nouveau remplace celui qui n'a pas été appliqué.
            RelevePaiement::where('lot_id', $lot->id)->whereNull('applique_le')->delete();
            $releve = RelevePaiement::create([
                'lot_id' => $lot->id, 'nom_original' => Str::limit(basename($fichier->getClientOriginalName()), 250, ''),
                'empreinte' => hash_file('sha256', $fichier->getRealPath()), 'lignes' => $lignes, 'importe_par_nom' => $user->name,
            ]);
            AuditService::log($user, 'IMPORT_RELEVE', 'lot_paiement', $lot->id, ['fichier' => $releve->nom_original, 'empreinte' => $releve->empreinte, 'nb_lignes' => count($lignes)]);

            return $releve;
        });

        return ['colonnes' => $colonnes, 'entetes' => $entetes, 'releve' => $releve];
    }

    public function dernier(LotPaiement $lot): ?RelevePaiement
    {
        return RelevePaiement::where('lot_id', $lot->id)->latest('id')->first();
    }

    /**
     * Proposition pour chaque versement du lot, et lignes du relevé sans versement.
     *
     * @return array{versements:Collection<int,array<string,mixed>>, inconnues:list<array<string,mixed>>}
     */
    public function proposer(LotPaiement $lot, RelevePaiement $releve): array
    {
        $versements = Versement::with('ordreMission.agent')->where('lot_id', $lot->id)->where('statut', 'GENERE')->orderBy('id')->get();
        $parNumero = collect($releve->lignes)->groupBy(fn ($l) => $this->cle($l['telephone']));
        $dejaVues = Versement::where('operateur', $lot->operateur)->whereIn('reference_operateur', collect($releve->lignes)->pluck('reference')->filter())->pluck('reference_operateur')->all();
        // Deux versements au même numéro dans le lot : le numéro seul ne les distingue pas.
        $partages = $versements->countBy(fn (Versement $v) => $this->cle($v->telephone));

        return [
            'versements' => $versements->map(function (Versement $v) use ($parNumero, $dejaVues, $partages) {
                $lignes = $parNumero->get($this->cle($v->telephone), collect());
                if ($partages[$this->cle($v->telephone)] > 1) {
                    $lignes = $lignes->where('montant', (int) $v->montant)->values();
                }
                [$proposition, $explication] = $this->juger((int) $v->montant, $lignes, $dejaVues, $partages[$this->cle($v->telephone)] > 1);

                return [
                    'versement_id' => $v->id, 'reference_om' => $v->ordreMission->reference_om, 'beneficiaire' => $v->ordreMission->agent->nom_complet,
                    'telephone' => $v->telephone, 'montant' => (int) $v->montant, 'proposition' => $proposition, 'explication' => $explication,
                    'reference' => $lignes->count() === 1 ? $lignes[0]['reference'] : null, 'lignes' => $lignes->all(),
                ];
            }),
            'inconnues' => collect($releve->lignes)->reject(fn ($l) => $partages->has($this->cle($l['telephone'])))->values()->all(),
        ];
    }

    /**
     * Applique les décisions prises versement par versement.
     *
     * @param  list<array{versement_id:int, paye:bool}>  $decisions
     */
    public function appliquer(LotPaiement $lot, RelevePaiement $releve, array $decisions, ?string $motif, User $user): LotPaiement
    {
        return DB::transaction(function () use ($lot, $releve, $decisions, $motif, $user) {
            $lot = LotPaiement::lockForUpdate()->findOrFail($lot->id);
            $this->exigerGenere($lot);
            $releve = RelevePaiement::lockForUpdate()->findOrFail($releve->id);
            abort_if($releve->lot_id !== $lot->id || $releve->applique_le !== null, 422, 'Ce relevé ne s’applique pas à ce lot.');

            $propositions = $this->proposer($lot, $releve)['versements']->keyBy('versement_id');
            $choix = collect($decisions)->keyBy('versement_id');
            if ($choix->keys()->sort()->values()->all() !== $propositions->keys()->sort()->values()->all()) {
                throw ValidationException::withMessages(['decisions' => ['Décidez de chaque versement du lot, et d’eux seuls.']]);
            }
            $ecarts = $choix->filter(fn ($c, $id) => $propositions[$id]['proposition'] !== ($c['paye'] ? 'PAYE' : 'ECHEC'));
            if ($ecarts->isNotEmpty() && blank($motif)) {
                throw ValidationException::withMessages(['motif' => ['Expliquez les décisions qui s’écartent du relevé.']]);
            }

            $payes = $choix->where('paye', true)->keys();
            $references = $payes->mapWithKeys(fn ($id) => [$id => $propositions[$id]['reference']])->filter()->all();
            // Le lot d'abord : payeur non bénéficiaire, statuts et soldes y sont contrôlés.
            $lot = $payes->isEmpty()
                ? $this->lots->marquerErreur($lot, $user)
                : $this->lots->confirmer($lot, $user, $choix->where('paye', false)->keys()->all(), $references);

            $releve->update(['applique_le' => now(), 'applique_par_nom' => $user->name, 'decisions' => $propositions->map(fn ($p, $id) => [
                'versement_id' => $id, 'reference_om' => $p['reference_om'], 'montant' => $p['montant'], 'proposition' => $p['proposition'], 'paye' => (bool) $choix[$id]['paye'],
            ])->values()->all()]);
            AuditService::log($user, 'RECONCILE_LOT', 'lot_paiement', $lot->id, array_filter([
                'releve' => $releve->empreinte, 'payes' => $payes->count(), 'echecs' => $choix->count() - $payes->count(), 'ecarts' => $ecarts->count(), 'motif' => $motif,
            ], fn ($v) => $v !== null));

            return $lot;
        });
    }

    /** @return array{0:string,1:string} [PAYE|ECHEC|A_DECIDER, explication] */
    private function juger(int $montant, Collection $lignes, array $dejaVues, bool $partage): array
    {
        if ($lignes->isEmpty()) {
            return ['A_DECIDER', 'Absent du relevé.'];
        }
        if ($lignes->count() > 1) {
            return ['A_DECIDER', $partage ? 'Plusieurs versements de ce montant vont à ce numéro.' : 'Plusieurs lignes du relevé portent ce numéro.'];
        }
        $l = $lignes[0];
        $issue = $this->issue($l['statut']);

        return match (true) {
            $issue === 'ECHEC' => ['ECHEC', "L’opérateur annonce « {$l['statut']} »."],
            $l['montant'] !== $montant => ['A_DECIDER', 'Le montant du relevé diffère : '.number_format((int) $l['montant'], 0, ',', ' ').'.'],
            $l['reference'] !== null && in_array($l['reference'], $dejaVues, true) => ['A_DECIDER', "La transaction {$l['reference']} a déjà réglé un autre versement."],
            $issue === 'PAYE' => ['PAYE', "L’opérateur annonce « {$l['statut']} »."],
            default => ['A_DECIDER', $l['statut'] === '' ? 'Le relevé ne dit pas si le paiement a abouti.' : "Statut non reconnu : « {$l['statut']} »."],
        };
    }

    private function issue(string $statut): ?string
    {
        $s = Str::lower(Str::ascii($statut));

        // L'échec d'abord : « unsuccessful » contient « success ».
        return match (true) {
            preg_match('/fail|echec|echou|error|erreur|reject|rejet|cancel|annul|expire|unsuccess|non |not |refus|insuff|revers/', $s) === 1 => 'ECHEC',
            preg_match('/^(success|succes|succeed|successful|complet|termine|ok$|paid|paye|effectue|reussi|traite)/', $s) === 1 => 'PAYE',
            default => null,
        };
    }

    /** @return array<string,?int> */
    private function reperer(array $entetes, array $choisies): array
    {
        $noms = array_map(fn ($e) => Str::lower(Str::ascii($e)), $entetes);
        $colonnes = [];
        foreach (self::COLONNES as $cle => $motif) {
            $choix = $choisies[$cle] ?? null;
            $colonnes[$cle] = $choix !== null && array_key_exists($choix, $entetes) ? (int) $choix : null;
            foreach ($noms as $i => $nom) {
                if ($colonnes[$cle] === null && ! in_array($i, $colonnes, true) && preg_match($motif, $nom) === 1) {
                    $colonnes[$cle] = $i;
                }
            }
        }

        return $colonnes;
    }

    /** Huit derniers chiffres : indicatif et préfixe varient d'une écriture à l'autre. */
    private function cle(string $telephone): string
    {
        return substr((string) preg_replace('/\D/', '', $telephone), -8);
    }

    /** « 40 500 », « 40500.00 » ou « 40,500 » ; null si illisible. */
    private function montant(string $texte): ?int
    {
        $t = preg_replace('/[^\d.,-]/u', '', $texte);
        $t = preg_replace('/[.,]\d{1,2}$/', '', $t);
        $t = str_replace(['.', ','], '', $t);

        return ctype_digit($t) ? (int) $t : null;
    }

    /** @return list<list<mixed>> */
    private function lire(UploadedFile $fichier): array
    {
        $chemin = $fichier->getRealPath();
        $debut = (string) file_get_contents($chemin, false, null, 0, 4096);
        if (str_starts_with($debut, "PK\x03\x04")) {
            try {
                $lecteur = IOFactory::createReader('Xlsx');
                $lecteur->setReadDataOnly(true);

                return $this->sansVides($lecteur->load($chemin)->getActiveSheet()->toArray(null, false, false));
            } catch (\Throwable) {
                throw ValidationException::withMessages(['fichier' => ['Ce classeur n’a pas pu être lu.']]);
            }
        }
        if (str_contains($debut, "\0")) {
            throw ValidationException::withMessages(['fichier' => ['Format non reconnu : exportez le relevé en CSV ou en .xlsx.']]);
        }

        $texte = (string) file_get_contents($chemin);
        $texte = mb_check_encoding($texte, 'UTF-8') ? preg_replace('/^\xEF\xBB\xBF/', '', $texte) : mb_convert_encoding($texte, 'UTF-8', 'Windows-1252');
        $premiere = strtok($texte, "\r\n") ?: '';
        $separateur = collect([';', "\t", '|', ','])->sortByDesc(fn ($s) => substr_count($premiere, $s))->first();
        $flux = fopen('php://memory', 'r+');
        fwrite($flux, $texte);
        rewind($flux);
        $table = [];
        while (($ligne = fgetcsv($flux, null, $separateur, '"', '')) !== false) {
            $table[] = $ligne;
        }
        fclose($flux);

        return $this->sansVides($table);
    }

    private function sansVides(array $table): array
    {
        return array_values(array_filter($table, fn ($l) => collect($l)->contains(fn ($v) => filled($v))));
    }

    private function exigerGenere(LotPaiement $lot): void
    {
        if ($lot->statut !== 'GENERE') {
            throw ValidationException::withMessages(['lot' => ['Seul un lot généré, dont le fichier vient d’être déposé, se rapproche d’un relevé.']]);
        }
    }
}
