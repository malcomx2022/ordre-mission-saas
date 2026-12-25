<?php

namespace Database\Seeders;

use App\Models\EtatPaiement;
use App\Models\Mission;
use App\Models\OmPreuve;
use App\Models\OrdreMission;
use App\Models\User;
use App\Services\EtatPaiementService;
use App\Services\LotPaiementService;
use App\Services\MissionService;
use App\Services\PreuveService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Jeux de données « par niveau » : une mission arrêtée à chaque étape du workflow,
 * pour que chaque compte de démonstration trouve du travail dès sa connexion.
 *
 * Tout passe par les services métier (lignes figées, scellés, audit, notifications,
 * fichiers MTN/Moov réels) ; seuls les agents ajoutés et le rattachement de deux
 * comptes à leur fiche agent sont écrits directement.
 *
 * Prérequis : php artisan migrate:fresh --seed (APP_ENV=local, comptes de démo).
 * Usage     : php artisan db:seed --class=NiveauxDemoSeeder
 */
class NiveauxDemoSeeder extends Seeder
{
    /** Préfixe des références de l'OM de ce jeu (garde anti-doublon). */
    private const PREFIXE = '0900';

    /** matricule => [nom, prénoms, grade, indice, salaire brut, catégorie, téléphone, opérateur] */
    private const AGENTS = [
        'EMP-1009' => ['BELLO', 'Amina', 'Comptable', 520, 240000, 'INDICE_400_799', '0196000009', 'MTN'],
        'EMP-1010' => ['KOUDOGBO', 'Rodrigue', 'Directeur technique', 880, 430000, 'INDICE_SUP_800', '0195000010', 'MTN'],
        'EMP-1011' => ['ZINSOU', 'Bernadette', 'Chef de service', 610, 290000, 'INDICE_400_799', '0164000011', 'MOOV'],
        'EMP-1012' => ['SEDJRO', 'Alain', 'Conducteur', 310, 145000, 'INDICE_INF_400', '0191000012', 'MTN'],
        'EMP-1013' => ['HOUNKPE', 'Clarisse', 'Agent', 360, 165000, 'INDICE_INF_400', '0145000013', 'MOOV'],
        'EMP-1014' => ['KPONTON', 'Firmin D.', 'Directeur', 860, 420000, 'INDICE_SUP_800', '0161000014', 'MOOV'],
    ];

    /** @var array<string,User> */
    private array $u = [];

    /** @var list<array{0:string,1:string,2:string,3:string}> */
    private array $recap = [];

    private int $numero = 0;

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('NiveauxDemoSeeder crée des données fictives : refusé en production.');

            return;
        }

        if (OrdreMission::where('reference_om', 'like', self::PREFIXE.'%')->exists()) {
            $this->command?->info('Jeux de données par niveau déjà présents : rien à faire.');

            return;
        }

        foreach (['gestion', 'controle', 'daf', 'dg', 'finance'] as $compte) {
            $this->u[$compte] = User::where('email', "{$compte}@demo.test")->first()
                ?? throw new \RuntimeException("Compte {$compte}@demo.test absent : lancez d'abord `php artisan migrate:fresh --seed`.");
        }

        $this->creerAgents();
        $missions = app(MissionService::class);
        $lots = app(LotPaiementService::class);

        // ── Circuit de l'état des AVANCES ──
        $m = $this->mission(1, 'Sensibilisation des conducteurs de taxi-moto', 'NATITINGOU', 'INTERIEUR', 12, 3,
            [['EMP-1003'], ['EMP-1005', 'PARTICIPANT', 'DEUX_REPAS'], ['EMP-1006', 'CAV']]);
        $this->etat($m, 'AVANCE', 'BROUILLON');
        $this->noter($m, 'État des avances en brouillon', 'controle@ : contrôler');

        $m = $this->mission(2, 'Contrôle inopiné des auto-écoles', 'OUIDAH', 'INTERIEUR', 15, 2,
            [['EMP-1007'], ['EMP-1004'], ['EMP-1002', 'CAV']]);
        $this->etat($m, 'AVANCE', 'CONTROLE');
        $this->noter($m, 'État des avances contrôlé', 'daf@ : viser');

        $m = $this->mission(3, 'Réunion de coordination budgétaire', 'COTONOU', 'INTERIEUR', 14, 2,
            [['EMP-1014'], ['EMP-1010'], ['EMP-1012', 'CAV']]);
        $this->etat($m, 'AVANCE', 'CONTROLE');
        $this->noter($m, 'Contrôlé, le DAF est bénéficiaire', 'daf@ : visa REFUSÉ (signataire non bénéficiaire)');

        $m = $this->mission(4, 'Mission conjointe de contrôle routier', 'LOMÉ (TOGO)', 'EXT_ZONE_II', 18, 3,
            [['EMP-1010'], ['EMP-1011']]);
        $this->etat($m, 'AVANCE', 'VISA_DAF');
        $this->noter($m, 'Visé DAF, numéro saisi', 'dg@ : valider');

        $m = $this->mission(5, 'Formation des examinateurs du permis de conduire', 'PARAKOU', 'INTERIEUR', 22, 4,
            [['EMP-1003'], ['EMP-1013'], ['EMP-1012', 'CAV']]);
        app(EtatPaiementService::class)->rejeter($this->etat($m, 'AVANCE', 'CONTROLE'),
            'Le nombre de jours ne correspond pas à l’OM papier : vérifier la date de retour.', $this->u['daf']);
        $this->noter($m, 'État des avances REJETÉ par le DAF', 'gestion@ : refaire le récapitulatif');

        // ── Paiement des avances ──
        $m = $this->mission(6, 'Audit des centres de visite technique', 'PORTO-NOVO', 'INTERIEUR', 25, 2,
            [['EMP-1009'], ['EMP-1004'], ['EMP-1006', 'CAV']]);
        $this->etat($m, 'AVANCE', 'VALIDE');
        $this->noter($m, 'Avances validées par le DG', 'finance@ : générer Moov ; MTN REFUSÉ (payeur bénéficiaire)');

        $m = $this->mission(7, 'Recensement des gares routières', 'ABOMEY-CALAVI', 'INTERIEUR', 28, 2,
            [['EMP-1010'], ['EMP-1005'], ['EMP-1011'], ['EMP-1002', 'CAV']]);
        $this->etat($m, 'AVANCE', 'VALIDE');
        $lots->generer($m->id, 'AVANCE', 'MTN', $this->u['finance']);
        $lots->marquerErreur($lots->generer($m->id, 'AVANCE', 'MOOV', $this->u['finance'])['lot'], $this->u['finance']);
        $this->noter($m, 'Lot MTN généré, lot Moov en ERREUR', 'finance@ : confirmer MTN, régénérer Moov');

        // ── Preuves de mission et état des RELIQUATS ──
        $m = $this->mission(8, 'Supervision des examens du permis', 'LOKOSSA', 'INTERIEUR', 35, 3,
            [['EMP-1007'], ['EMP-1013'], ['EMP-1012', 'CAV']]);
        $this->avancesPayees($m);
        [$om1, $om2] = $m->ordresMission()->orderBy('id')->get();
        $this->preuve($om1, OmPreuve::SOUMISE);
        $this->preuve($om2, OmPreuve::REFUSEE);
        $this->noter($m, 'Avances payées ; preuves : 1 à vérifier, 1 refusée, 1 absente', 'finance@ : vérifier ; agent : portail /preuve');

        $m = $this->mission(9, 'Campagne de contrôle de la charge à l’essieu', 'DASSA-ZOUMÈ', 'INTERIEUR', 40, 3,
            [['EMP-1003'], ['EMP-1004'], ['EMP-1006', 'CAV']]);
        $this->avancesPayees($m, preuves: true);
        $this->etat($m, 'RELIQUAT', 'BROUILLON');
        $this->noter($m, 'Preuves acceptées, état des reliquats en brouillon', 'controle@ : contrôler');

        $m = $this->mission(10, 'Salon international de la sécurité routière', 'PARIS (FRANCE)', 'EXT_ZONE_I', 45, 4,
            [['EMP-1010', 'PARTICIPANT', 'JOURNEE_COMPLETE'], ['EMP-1011', 'PARTICIPANT', 'LOGE_SEUL']]);
        $this->avancesPayees($m, preuves: true);
        $this->etat($m, 'RELIQUAT', 'VALIDE');
        $this->noter($m, 'État des reliquats validé', 'finance@ : générer les fichiers reliquat');

        $m = $this->mission(11, 'Inspection des postes frontaliers', 'MALANVILLE', 'INTERIEUR', 55, 3,
            [['EMP-1007'], ['EMP-1005'], ['EMP-1013'], ['EMP-1012', 'CAV']]);
        $this->avancesPayees($m, preuves: true);
        $this->etat($m, 'RELIQUAT', 'VALIDE');
        $this->payer($m, 'RELIQUAT');
        $this->noter($m, 'Mission close : tout payé, OM soldés', 'tous : état général, rapports');

        // ── Avenant après paiement de l'avance ──
        $m = $this->mission(12, 'Appui aux directions départementales', 'KANDI', 'INTERIEUR', 60, 5,
            [['EMP-1003'], ['EMP-1004']]);
        $this->avancesPayees($m);
        [$reduit, $rallonge] = $m->ordresMission()->orderBy('id')->get();
        $missions->amender($reduit, ['nb_jours' => 2, 'motif' => 'Retour anticipé : mission écourtée à 2 jours sur instruction du DG.'], $this->u['gestion']);
        $missions->amender($rallonge, ['nb_jours' => 7, 'motif' => 'Mission prolongée de 2 jours (avenant n° 1).'], $this->u['gestion']);
        $this->noter($m, 'OM amendés : 1 trop-perçu, 1 rallonge', 'finance@ : Régularisations (document de retenue)');

        // ── Circuit par OM (mission sans état) : exonération ──
        $m = $this->mission(13, 'Séminaire financé par un partenaire technique', 'COTONOU', 'INTERIEUR', 8, 2,
            [['EMP-1007'], ['EMP-1004']], tiers: true);
        foreach ($m->ordresMission as $om) {
            $missions->valider($om, $this->u['controle']);
        }
        $this->noter($m, 'Exonérée (prise en charge tiers), validée par OM', 'aucune : OM soldés à 0');

        $this->rattacherComptes();

        $this->command?->newLine();
        $this->command?->table(['Niv.', 'Mission', 'Où en est-elle', 'Prochaine action'], $this->recap);
        $this->command?->comment('Rattachements : finance@ = BELLO Amina (EMP-1009), daf@ = KPONTON Firmin D. (EMP-1014).');
    }

    private function creerAgents(): void
    {
        foreach (self::AGENTS as $matricule => [$nom, $prenoms, $grade, $indice, $salaire, $categorie, $tel, $op]) {
            DB::table('agents')->updateOrInsert(['matricule' => $matricule], [
                'nom' => $nom, 'prenoms' => $prenoms, 'grade' => $grade, 'indice' => $indice,
                'salaire_brut' => $salaire, 'categorie' => $categorie, 'telephone' => $tel, 'operateur' => $op,
                'ifu' => '32019000001'.substr($matricule, -2), 'actif' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** @param list<array{0:string,1?:string,2?:string}> $ordres [matricule, rôle, type] */
    private function mission(int $n, string $objet, string $destination, string $zone, int $ilYA, int $duree, array $ordres, bool $tiers = false): Mission
    {
        $depart = now()->subDays($ilYA)->startOfDay();

        return app(MissionService::class)->creerAvecOrdres([
            'objet' => $objet,
            'destination' => $destination,
            'zone_code' => $zone,
            'date_depart' => $depart->toDateString(),
            'date_retour' => $depart->copy()->addDays($duree - 1)->toDateString(),
            'imputation_budgetaire' => sprintf('PRJ-%d-NIV%02d', now()->year, $n),
            'prise_en_charge_tiers' => $tiers,
            'observations' => "Jeu de données de démonstration, niveau {$n}.",
            'ordres' => array_map(fn (array $o, int $i) => [
                'reference_om' => sprintf('%s%02d%04d', self::PREFIXE, $n, $i + 1),
                'agent_id' => DB::table('agents')->where('matricule', $o[0])->value('id'),
                'role' => $o[1] ?? 'PARTICIPANT',
                'type_prise_en_charge' => $o[2] ?? ($zone === 'INTERIEUR' ? 'JOURNEE_COMPLETE' : 'LOGE_NOURRI'),
                'moyen_transport' => 'Véhicule administratif',
            ], $ordres, array_keys($ordres)),
        ], $this->u['gestion']);
    }

    /** Fait avancer l'état d'une tranche jusqu'au statut voulu, chaque signature par son titulaire. */
    private function etat(Mission $m, string $tranche, string $jusqua): EtatPaiement
    {
        $service = app(EtatPaiementService::class);
        $etat = $service->recapituler($m, $this->u['gestion'], $tranche);

        while ($etat->statut !== $jusqua) {
            $etat = match ($etat->statut) {
                'BROUILLON' => $service->controler($etat, $this->u['controle']),
                'CONTROLE' => $service->definirNumero(
                    $service->viser($etat, $this->u['daf']),
                    sprintf('%04d/ORG/DAF/%s', ++$this->numero, $tranche === 'AVANCE' ? 'AV' : 'RL'),
                    $this->u['daf'],
                )->fresh(),
                'VISA_DAF' => $service->approuver($etat, $this->u['dg']),
            };
        }

        return $etat;
    }

    /** État des avances validé puis avances versées (lots confirmés), preuves acceptées au besoin. */
    private function avancesPayees(Mission $m, bool $preuves = false): void
    {
        $this->etat($m, 'AVANCE', 'VALIDE');
        $this->payer($m, 'AVANCE');

        if ($preuves) {
            foreach ($m->ordresMission()->get() as $om) {
                $this->preuve($om, OmPreuve::ACCEPTEE);
            }
        }
    }

    /** Génère puis confirme le fichier de chaque opérateur qui a des bénéficiaires. */
    private function payer(Mission $m, string $tranche): void
    {
        $lots = app(LotPaiementService::class);

        foreach (['MTN', 'MOOV'] as $operateur) {
            try {
                $lot = $lots->generer($m->id, $tranche, $operateur, $this->u['finance'])['lot'];
            } catch (ValidationException) {
                continue; // aucun bénéficiaire pour cet opérateur
            }
            $lots->confirmer($lot, $this->u['finance']);
        }
    }

    /** Attestation PDF réelle déposée par l'agent, puis vérifiée par la comptabilité. */
    private function preuve(OrdreMission $om, string $issue): void
    {
        $mission = $om->mission;
        $du = Carbon::parse($mission->date_depart);
        $au = Carbon::parse($mission->date_retour);
        $pdf = Pdf::loadHTML(
            "<h2>Attestation de mission</h2><p>OM {$om->reference_om} — {$om->agent->nom} {$om->agent->prenoms}</p>"
            ."<p>{$mission->objet}<br>{$mission->destination}, du {$du->format('d/m/Y')} au {$au->format('d/m/Y')}</p>"
            .'<p><em>Document de démonstration.</em></p>'
        )->output();

        $service = app(PreuveService::class);
        $preuve = $service->deposer($om, [UploadedFile::fake()->createWithContent("attestation-{$om->reference_om}.pdf", $pdf)], [
            'reference' => 'PDM-'.$om->reference_om,
            'date_realisation' => $au->toDateString(),
            'lieu' => $mission->destination,
        ], OmPreuve::SOURCE_AGENT)->first();

        match ($issue) {
            OmPreuve::ACCEPTEE => $service->accepter($preuve, $this->u['finance']),
            OmPreuve::REFUSEE => $service->refuser($preuve, 'Attestation non signée : déposer un scan signé et cacheté par la structure d’accueil.', $this->u['finance']),
            default => null,
        };
    }

    /** Fait jouer les règles « signataire / payeur non bénéficiaire » (niveaux 3 et 6). */
    private function rattacherComptes(): void
    {
        foreach (['finance' => 'EMP-1009', 'daf' => 'EMP-1014'] as $compte => $matricule) {
            $this->u[$compte]->forceFill(['agent_id' => DB::table('agents')->where('matricule', $matricule)->value('id')])->save();
        }
    }

    private function noter(Mission $m, string $etape, string $action): void
    {
        $this->recap[] = [substr($m->imputation_budgetaire, -2), "{$m->objet} ({$m->destination})", $etape, $action];
    }
}
