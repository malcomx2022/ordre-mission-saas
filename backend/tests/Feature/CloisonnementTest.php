<?php

use App\Console\Commands\VerifierPlateforme;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Bailleur;
use App\Models\Bareme;
use App\Models\CentreCout;
use App\Models\Circuit;
use App\Models\ConnexionPaiement;
use App\Models\Delegation;
use App\Models\Demande;
use App\Models\Depense;
use App\Models\EtatPaiement;
use App\Models\EvenementPaiement;
use App\Models\ExportComptable;
use App\Models\InstructionPaiement;
use App\Models\Invitation;
use App\Models\Liquidation;
use App\Models\LotPaiement;
use App\Models\Mission;
use App\Models\ModeleOm;
use App\Models\Notification;
use App\Models\Offre;
use App\Models\OmAmendement;
use App\Models\OmPreuve;
use App\Models\OrdreMission;
use App\Models\Organisation;
use App\Models\PieceComptable;
use App\Models\Pointage;
use App\Models\Projet;
use App\Models\QrCode;
use App\Models\Rapport;
use App\Models\RelevePaiement;
use App\Models\Site;
use App\Models\TauxChange;
use App\Models\User;
use App\Models\Vehicule;
use App\Models\Versement;
use App\Models\VisaAccueil;
use App\Services\AbonnementService;
use App\Services\DocumentService;
use App\Services\ModeleOmService;
use App\Support\Compteur;
use App\Support\Organisations\Contexte;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/*
 * Critère de sortie du socle multi-organisation : le super administrateur d'une
 * organisation tente d'atteindre les données d'une autre par CHAQUE route de l'API.
 *
 * Toute route doit être classée ci-dessous : une route ajoutée sans l'être fait
 * échouer la suite (« classe chaque route »).
 */

/** Routes portant l'identifiant d'un objet : paramètre => clé de l'objet de l'organisation B. */
const OBJETS = [
    'agent' => 'agent', 'audit' => 'audit', 'bareme' => 'bareme', 'etat' => 'etat', 'lot' => 'lot',
    'mission' => 'mission', 'notification' => 'notification', 'ordre' => 'ordre', 'preuve' => 'preuve',
    'user' => 'user', 'versement' => 'versement',
    'demande' => 'demande', 'document' => 'document', 'livrable' => 'livrable', 'rapport' => 'rapport',
    'modele' => 'modele', 'delegation' => 'delegation', 'invitation' => 'invitation',
    'pointage' => 'pointage', 'depense' => 'depense', 'liquidation' => 'liquidation', 'qr' => 'qr', 'visa' => 'visa',
    'instruction' => 'instruction', 'export' => 'export', 'bailleur' => 'bailleur', 'taux' => 'taux',
];

/** Lectures sans identifiant : la réponse ne contient rien de B. Valeur : requête. */
const LECTURES = [
    'admin/roles' => '', 'admin/settings' => '', 'admin/signatures' => '', 'admin/users' => '?per_page=100',
    'admin/parametres/annee-fiscale' => '', 'admin/parametres/application' => '', 'admin/parametres/part-avance' => '',
    'agents' => '?per_page=100', 'agents/recherche' => '?q=SECRETB', 'agents/stats' => '', 'audit' => '?per_page=100',
    'auth/me' => '', 'auth/me/permissions' => '', 'baremes' => '?per_page=100', 'etats' => '?per_page=100',
    'missions' => '?per_page=100', 'notifications' => '', 'ordres' => '?per_page=100',
    'paiements/historique' => '?per_page=100', 'paiements/lots' => '?per_page=100', 'paiements/regularisations' => '?per_page=100',
    'paiements/statuts' => '', 'preuves' => '?per_page=100', 'taux' => '',
    'rapports/agents' => '', 'rapports/imputations' => '', 'rapports/mensuel' => '?mois=2026-06', 'rapports/operateurs' => '',
    'rapports/trop-percus' => '', 'rapports/zones' => '',
    'referentiels' => '', 'demandes' => '?vue=toutes', 'demandes/agents' => '', 'circuit' => '', 'delegations' => '',
    'modeles-om' => '', 'carnet' => '', 'comptes-rendus' => '', 'admin/invitations' => '',
    'presences' => '?resultat=A_VERIFIER', 'presences/qr' => '', 'presences/missions' => '', 'depenses' => '', 'liquidations' => '?vue=A_VALIDER', 'dossiers' => '',
    'admin/paiement/connexions' => '', 'paiements/connexions' => '', 'paiements/instructions' => '', 'comptabilite' => '', 'admin/abonnement' => '',
    'taux-change' => '', 'rapports/bailleurs' => '', 'analyses' => '?du=2020-01-01&au=2030-01-01', 'analyses/signalements' => '?du=2020-01-01&au=2030-01-01',
];

/** Lectures où B voit bien ses propres données : prouve que l'absence chez A n'est pas un vide général. */
const TEMOINS = [
    'admin/users', 'agents', 'agents/recherche', 'audit', 'missions', 'ordres', 'paiements/historique',
    'referentiels', 'demandes', 'demandes/agents', 'circuit', 'modeles-om', 'carnet', 'comptes-rendus', 'admin/invitations',
    'presences', 'presences/qr', 'presences/missions', 'depenses', 'liquidations', 'dossiers',
    'preuves', 'rapports/agents', 'rapports/imputations', 'admin/settings', 'admin/parametres/application',
    'paiements/instructions', 'comptabilite', 'admin/abonnement', 'taux-change', 'rapports/bailleurs', 'analyses', 'analyses/signalements',
];

/** Routes traitées par un test nommé de ce fichier ou d'un autre. */
const TRAITEES_AILLEURS = [
    // Écritures sans identifiant de route (« refuse les identifiants de B dans le corps »).
    'POST admin/users', 'POST paiements/lots/generer', 'GET paiements/lots/previsualiser',
    // Même valeur dans deux organisations (« deux organisations emploient les mêmes codes »).
    'POST agents', 'POST agents/import', 'POST missions', 'POST baremes',
    // Code de rôle, poste, réglages (« ne modifie que sa propre configuration »).
    'POST admin/roles', 'PUT admin/roles/{role}', 'DELETE admin/roles/{role}', 'PUT admin/roles/{role}/permissions',
    'DELETE admin/roles/{role}/permissions', 'PUT admin/settings', 'POST admin/settings/test-email', 'PUT admin/organisation',
    'POST admin/signatures/{poste}', 'DELETE admin/signatures/{poste}', 'POST notifications/lues',
    // Suivi de tâche et fichiers (« fichiers et suivis de tâche »).
    'GET paiements/lots/job/{trackingId}', 'GET rapports/export/job/{trackingId}', 'GET rapports/export',
    'GET rapports/export/download', 'POST rapports/export-async',
    // Référentiels, demande, circuit et modèles (« refuse les identifiants de B dans une demande »).
    'GET referentiels/{liste}', 'POST referentiels/{liste}', 'PUT referentiels/{liste}/{entree}', 'DELETE referentiels/{liste}/{entree}',
    'POST demandes', 'POST demandes/chevauchements', 'PUT circuit', 'DELETE circuit', 'POST circuit/publier', 'POST circuit/simuler',
    'POST delegations', 'POST modeles-om', 'POST modeles-om/apercu', 'POST admin/invitations',
    // Liens publics (InscriptionTest) et vérification d'un QR code (« limite la vérification »).
    'GET inscription/modeles', 'POST inscription', 'POST inscription/lire', 'POST inscription/confirmer', 'POST invitation/lire', 'POST invitation/accepter',
    'GET verifier/{organisation}/{code}',
    // Visa d'accueil et code affiché sur place (« limite le visa d'accueil »).
    'POST accueil/lire', 'POST accueil/signer', 'POST accueil/attestation', 'POST presences/qr',
    // Prestataires de paiement (TransmissionTest : signature, compte propre à l'organisation) et plan de comptes.
    'POST webhooks/paiements/{organisation}/{prestataire}', 'PUT admin/paiement/connexions/{prestataire}', 'POST admin/paiement/connexions/{prestataire}/verifier',
    'POST taux-change', 'POST analyses/signalements/examiner', 'PUT comptabilite/plan', 'POST comptabilite/exports',
    // Portail public (« portail »).
    'POST portail/acces', 'GET portail/ordre', 'POST portail/preuves',
    // Session du seul compte connecté (AuthTest, DoubleAuthentificationTest).
    'POST auth/login', 'POST auth/logout', 'POST auth/mfa/activer', 'POST auth/mfa/preparer', 'POST auth/mfa/verifier',
    'POST auth/mot-de-passe/changer', 'POST auth/mot-de-passe/email', 'POST auth/mot-de-passe/reset',
];

const TABLES = [
    'agents', 'zones_geographiques', 'baremes', 'missions', 'ordre_missions', 'lots_paiement', 'versements',
    'etats_paiement', 'om_amendements', 'om_preuves', 'roles', 'role_permissions', 'user_permissions',
    'notifications', 'users', 'audit_logs',
    'categories', 'types_prise_en_charge', 'centres_couts', 'projets', 'sites', 'vehicules', 'invitations', 'circuits', 'circuit_etapes',
    'delegations', 'modeles_om', 'modele_om_versions', 'demandes', 'demande_participants', 'etapes', 'approbations', 'documents_emis',
    'rapports', 'livrables', 'compteurs',
    'qr_codes', 'visas_accueil', 'pointages', 'depenses', 'liquidations', 'releves_paiement',
    'connexions_paiement', 'instructions_paiement', 'evenements_paiement', 'exports_comptables', 'pieces_comptables', 'abonnements', 'echeances_abonnement',
    'taux_change', 'bailleurs', 'signalements_examines',
];

/** @return array<int,array{0:string,1:string}> [méthode, uri sans api/] */
function routesApi(): array
{
    $routes = [];
    foreach (Route::getRoutes() as $r) {
        if (str_starts_with($r->uri(), 'api/')) {
            foreach (array_diff($r->methods(), ['HEAD']) as $m) {
                $routes[] = [$m, substr($r->uri(), 4)];
            }
        }
    }

    return $routes;
}

function parametreObjet(string $uri): ?string
{
    return preg_match('/\{(\w+)\}/', $uri, $m) && isset(OBJETS[$m[1]]) ? $m[1] : null;
}

/** Photographie de toutes les lignes de l'organisation B. */
function empreinteDeB(Organisation $b): array
{
    return Contexte::pour($b->id, fn () => collect(TABLES)->mapWithKeys(
        fn (string $t) => [$t => DB::table($t)->orderBy('id')->get()->map(fn ($l) => (array) $l)->all()],
    )->all() + ['organisation' => (array) DB::table('organisations')->find($b->id)]);
}

beforeEach(function () {
    $this->a = User::factory()->superAdmin()->create();
    $this->orgB = Contexte::plateforme(fn () => Organisation::create(['code' => 'org-b', 'nom' => 'SECRETB Organisation'])->refresh());

    $this->b = Contexte::pour($this->orgB->id, function () {
        TestCase::equiper();
        $agent = Agent::factory()->mtn()->create(['nom' => 'SECRETB', 'matricule' => 'SECRETB-1']);
        $user = User::factory()->superAdmin()->create(['name' => 'SECRETB Compte', 'email' => 'secretb@demo.test', 'agent_id' => $agent->id]);
        $bailleur = Bailleur::create(['code' => 'SECRETB', 'libelle' => 'SECRETB']);
        $projet = Projet::create(['code' => 'SECRETB', 'libelle' => 'SECRETB projet', 'bailleur_id' => $bailleur->id]);
        foreach ([CentreCout::class, Site::class, Vehicule::class] as $liste) {
            $liste::create(['code' => 'SECRETB', 'libelle' => 'SECRETB']);
        }
        ModeleOm::sole()->update(['nom' => 'SECRETB modèle']);
        Circuit::sole()->etapes()->update(['libelle' => 'SECRETB étape']);
        Compteur::suivant('SECRETB');

        $mission = Mission::factory()->create(['origine' => 'INTERNE', 'objet' => 'SECRETB mission', 'imputation_budgetaire' => 'SECRETB-IMP']);
        $ordre = OrdreMission::factory()->create([
            'mission_id' => $mission->id, 'agent_id' => $agent->id, 'reference_om' => 'SECRETB-OM', 'statut' => 'VALIDE',
        ]);
        $lot = LotPaiement::create([
            'mission_id' => $mission->id, 'tranche' => 'AVANCE', 'operateur' => 'MTN', 'sequence' => 1, 'statut' => 'GENERE',
            'nom_fichier' => 'paiements/SECRETB.txt', 'nb_lignes' => 1, 'montant_total' => 94500, 'genere_le' => now(), 'genere_par' => $user->id,
        ]);
        $demande = Demande::create([
            'numero' => 'SECRETB-DEM', 'statut' => 'SOUMISE', 'tour' => 1, 'demandeur_id' => $user->id, 'demandeur_nom' => 'SECRETB', 'mission_id' => $mission->id, 'objet' => 'SECRETB',
            'destination' => 'SECRETB', 'zone_code' => 'INTERIEUR', 'date_depart' => '2026-06-01', 'date_retour' => '2026-06-03',
        ]);
        $demande->participants()->create(['agent_id' => $agent->id, 'type_prise_en_charge' => 'JOURNEE_COMPLETE']);
        $demande->etapes()->create(['rang' => 1, 'lieu' => 'SECRETB', 'date_arrivee' => '2026-06-01', 'date_depart' => '2026-06-03']);
        $demande->approbations()->create(['tour' => 1, 'rang' => 1, 'libelle' => 'SECRETB', 'approbateur' => 'ROLE', 'role' => 'DG']);
        $document = app(DocumentService::class)->emettre($ordre, $demande, app(ModeleOmService::class)->applicable(null));
        Storage::disk('local')->put('livrables/SECRETB.pdf', 'SECRETB');
        Storage::disk('local')->put('paiements/SECRETB.txt', 'SECRETB');
        Storage::disk('local')->put('rapports/SECRETB.xlsx', 'SECRETB');
        reglages(['smtpHost' => 'SECRETB.exemple.org', 'appName' => 'SECRETB application']);

        $connexion = ConnexionPaiement::create(['prestataire' => 'SIMULATION', 'operateurs' => ['MOOV'], 'actif' => true, 'cle_api' => 'SECRETB']);
        $verse = Versement::factory()->confirme()->create(['ordre_mission_id' => $ordre->id, 'lot_id' => $lot->id, 'date_paiement' => '2026-06-10']);
        $instruction = InstructionPaiement::create([
            'lot_id' => $lot->id, 'versement_id' => $verse->id, 'connexion_id' => $connexion->id, 'prestataire' => 'SIMULATION', 'environnement' => 'TEST', 'reference' => 'SECRETB-PAY',
            'cle_idempotence' => (string) Str::uuid(), 'beneficiaire' => 'SECRETB', 'operateur' => 'MTN', 'telephone' => '0190000000', 'montant' => 94500, 'devise' => 'XOF',
            'statut' => 'REUSSIE', 'alerte' => 'SECRETB', 'transmis_par_nom' => 'SECRETB',
        ]);
        EvenementPaiement::create(['connexion_id' => $connexion->id, 'instruction_id' => $instruction->id, 'source' => 'ENVOI', 'nom' => 'SECRETB']);
        $export = ExportComptable::create(['numero' => 1, 'jusqu_au' => '2026-06-30', 'nb_pieces' => 1, 'total' => 94500, 'plan' => [], 'exporte_par_nom' => 'SECRETB', 'exporte_le' => now()]);
        PieceComptable::create(['export_id' => $export->id, 'rang' => 1, 'source' => 'SECRETB', 'date_piece' => '2026-06-10', 'libelle' => 'SECRETB', 'montant' => 94500, 'lignes' => []]);
        Contexte::avecPlateformeSeule(function () {
            $offre = Offre::create(['code' => 'SECRETB', 'nom' => 'SECRETB', 'prix_mensuel' => 1, 'prix_annuel' => 1, 'modules' => array_keys(Offre::MODULES)]);
            app(AbonnementService::class)->souscrire($this->orgB, $offre, 'MENSUEL', 0, exploitant());
        });

        return [
            'bailleur' => $bailleur, 'taux' => TauxChange::create(['devise' => 'USD', 'taux' => 600, 'date_effet' => '2026-06-01', 'source' => 'SECRETB', 'saisi_par_nom' => 'SECRETB']),
            'instruction' => $instruction, 'export' => $export,
            'demande' => $demande, 'document' => $document, 'modele' => ModeleOm::sole(), 'projet' => $projet,
            'livrable' => $mission->livrables()->create(['intitule' => 'SECRETB', 'chemin' => 'livrables/SECRETB.pdf', 'nom_original' => 'SECRETB.pdf', 'mime' => 'application/pdf']),
            'rapport' => Rapport::create(['mission_id' => $mission->id, 'auteur_nom' => 'SECRETB', 'statut' => 'SOUMIS', 'soumis_le' => now()]),
            'delegation' => Delegation::create(['delegant_id' => $user->id, 'delegataire_id' => User::factory()->dg()->create()->id, 'du' => today(), 'au' => today(), 'motif' => 'SECRETB']),
            'invitation' => Invitation::create(['email' => 'secretb-invite@demo.test', 'role' => 'LECTEUR', 'secret' => 'SECRETB', 'invitee_par_nom' => 'SECRETB', 'expire_le' => now()->addDay()]),
            'user' => $user, 'agent' => $agent, 'mission' => $mission, 'ordre' => $ordre, 'lot' => $lot,
            'versement' => $verse,
            'etat' => EtatPaiement::create(['mission_id' => $mission->id, 'tranche' => 'AVANCE', 'numero' => 'SECRETB-ET', 'statut' => 'BROUILLON', 'nb_beneficiaires' => 1, 'montant_total' => 135000, 'montant_avance' => 94500, 'montant_reliquat' => 40500, 'lignes' => []]),
            'qr' => QrCode::create(['code' => 'SECRETBQR', 'site_id' => Site::sole()->id, 'lieu' => 'SECRETB', 'expire_le' => now()->addDay(), 'cree_par_nom' => 'SECRETB']),
            'visa' => VisaAccueil::create(['mission_id' => $mission->id, 'lieu' => 'SECRETB', 'contact_nom' => 'SECRETB', 'emis_par_responsable' => true, 'jeton_hash' => hash('sha256', 'jeton-b'), 'expire_le' => now()->addDay(), 'emis_par_nom' => 'SECRETB']),
            'pointage' => Pointage::create(['mission_id' => $mission->id, 'ordre_mission_id' => $ordre->id, 'sens' => 'ARRIVEE', 'methode' => 'DECLARATION', 'lieu' => 'SECRETB', 'date_passage' => '2026-06-01', 'enregistre_le' => now(), 'enregistre_par_nom' => 'SECRETB', 'resultat' => 'A_VERIFIER', 'explication' => 'SECRETB', 'chemin' => 'livrables/SECRETB.pdf', 'nom_original' => 'SECRETB.pdf', 'mime' => 'application/pdf']),
            'depense' => Depense::create(['mission_id' => $mission->id, 'ordre_mission_id' => $ordre->id, 'nature' => 'AUTRE', 'libelle' => 'SECRETB', 'date_depense' => '2020-06-01', 'montant' => 100, 'saisie_par_nom' => 'SECRETB', 'chemin' => 'livrables/SECRETB.pdf', 'nom_original' => 'SECRETB.pdf', 'mime' => 'application/pdf']),
            'liquidation' => Liquidation::create(['mission_id' => $mission->id, 'ordre_mission_id' => $ordre->id, 'jours_prevus' => 3, 'jours_retenus' => 3, 'indemnites' => 1, 'frais' => 0, 'total' => 1, 'avance' => 1, 'solde' => 0, 'preparee_par_nom' => 'SECRETB', 'preparee_le' => now()]),
            'releve' => RelevePaiement::create(['lot_id' => $lot->id, 'nom_original' => 'SECRETB.csv', 'empreinte' => str_repeat('b', 64), 'lignes' => [], 'importe_par_nom' => 'SECRETB']),
            'preuve' => OmPreuve::factory()->create(['ordre_mission_id' => $ordre->id, 'nom_original' => 'SECRETB.pdf']),
            'notification' => Notification::factory()->create(['user_id' => $user->id, 'titre' => 'SECRETB']),
            'bareme' => Bareme::factory()->create(['categorie' => 'INDICE_SUP_800', 'zone_code' => 'INTERIEUR', 'type_prise_en_charge' => 'JOURNEE_COMPLETE', 'taux_journalier' => 45001]),
            'audit' => AuditLog::create(['user_id' => $user->id, 'action' => 'SECRETB', 'entite' => 'session', 'donnees' => []]),
            'amendement' => OmAmendement::create(['ordre_mission_id' => $ordre->id, 'nb_jours_avant' => 3, 'nb_jours_apres' => 2, 'lignes_avant' => [], 'montant_total_avant' => 1, 'montant_total_apres' => 1, 'delta_montant' => 0, 'motif' => 'SECRETB', 'amende_le' => now()]),
        ];
    });
});

afterEach(function () {
    Contexte::pour($this->orgB->id, fn () => Storage::disk('local')->deleteDirectory(''));
});

// ── Chaque route ─────────────────────────────────────────────────────────────

it('classe chaque route de l’API', function () {
    $oubliees = [];
    foreach (routesApi() as [$methode, $uri]) {
        $classee = str_starts_with($uri, 'plateforme/')
            || parametreObjet($uri) !== null
            || ($methode === 'GET' && isset(LECTURES[$uri]))
            || in_array("$methode $uri", TRAITEES_AILLEURS, true);
        if (! $classee) {
            $oubliees[] = "$methode $uri";
        }
    }

    expect($oubliees)->toBe([]);
});

it('répond 404 pour tout objet d’une autre organisation, sans rien modifier', function () {
    $avant = empreinteDeB($this->orgB);
    $ecarts = [];
    $testees = 0;

    foreach (routesApi() as [$methode, $uri]) {
        $parametre = parametreObjet($uri);
        if ($parametre === null) {
            continue;
        }
        $testees++;
        $url = '/api/'.str_replace('{'.$parametre.'}', (string) $this->b[OBJETS[$parametre]]->id, $uri);
        // Second identifiant éventuel : un nombre, pour que la route corresponde bien.
        $url = preg_replace('/\{\w+\}/', '1', $url);
        // Limiteurs de débit : hors sujet ici.
        Cache::flush();
        $reponse = $this->actingAs($this->a)->json($methode, $url, ['actif' => false, 'motif' => 'tentative de croisement', 'numero' => 'X', 'tranche' => 'AVANCE']);
        if ($reponse->status() !== 404 || str_contains((string) $reponse->baseResponse->getContent(), 'SECRETB')) {
            $ecarts[] = "$methode $url : ".$reponse->status();
        }
    }

    expect($ecarts)->toBe([])
        ->and($testees)->toBeGreaterThan(40)
        ->and(empreinteDeB($this->orgB))->toEqual($avant);
});

it('ne montre rien d’une autre organisation dans les listes, rapports et compteurs', function () {
    $lire = fn (User $u, string $uri): TestResponse => $this->actingAs($u)->getJson('/api/'.$uri.LECTURES[$uri]);
    $fuites = [];
    $temoinsVides = [];

    foreach (array_keys(LECTURES) as $uri) {
        Cache::flush();
        $reponse = $lire($this->a, $uri);
        if ($reponse->status() !== 200 || str_contains($reponse->getContent(), 'SECRETB')) {
            $fuites[] = "$uri : ".$reponse->status();
        }
        if (in_array($uri, TEMOINS, true) && ! str_contains($lire($this->b['user'], $uri)->getContent(), 'SECRETB')) {
            $temoinsVides[] = $uri;
        }
    }

    expect($fuites)->toBe([])->and($temoinsVides)->toBe([]);

    // Montants agrégés : aucun texte à chercher, ils doivent être nuls.
    foreach (['rapports/operateurs', 'rapports/zones', 'rapports/agents'] as $uri) {
        expect($lire($this->a, $uri)->json('data'))->toBe([]);
    }
    expect($lire($this->a, 'rapports/mensuel')->getContent())->not->toContain('94500')
        ->and($lire($this->a, 'paiements/statuts')->getContent())->not->toContain('94500')
        ->and($lire($this->b['user'], 'paiements/statuts')->getContent())->toContain('94500');
});

it('refuse les identifiants d’une autre organisation dans le corps', function () {
    $avant = empreinteDeB($this->orgB);
    $lot = ['mission_id' => $this->b['mission']->id, 'tranche' => 'AVANCE', 'operateur' => 'MTN'];

    $this->actingAs($this->a)->postJson('/api/paiements/lots/generer', $lot)->assertStatus(422)->assertJsonValidationErrors('mission_id');
    $this->getJson('/api/paiements/lots/previsualiser?'.http_build_query($lot))->assertStatus(422)->assertJsonValidationErrors('mission_id');
    $this->postJson('/api/admin/users', [
        'name' => 'X', 'email' => 'x@demo.test', 'password' => 'MotDePasse9@x', 'role' => 'LECTEUR', 'agent_id' => $this->b['agent']->id,
    ])->assertStatus(422)->assertJsonValidationErrors('agent_id');
    $moi = User::factory()->lecteur()->create();
    $this->putJson("/api/admin/users/{$moi->id}", ['agent_id' => $this->b['agent']->id])->assertStatus(422)->assertJsonValidationErrors('agent_id');

    // organisation_id envoyé par le navigateur : ignoré.
    $this->postJson('/api/agents', [
        'nom' => 'A', 'prenoms' => 'A', 'matricule' => 'INJ-1', 'telephone' => '0190000001', 'operateur' => 'MTN', 'indice' => 850,
        'organisation_id' => $this->orgB->id,
    ])->assertCreated();
    expect(Agent::where('matricule', 'INJ-1')->sole()->organisation_id)->toBe($this->organisation->id)
        ->and(empreinteDeB($this->orgB))->toEqual($avant);
});

it('refuse les identifiants d’une autre organisation dans une demande, un circuit ou une délégation', function () {
    $avant = empreinteDeB($this->orgB);
    $agent = Agent::factory()->create();
    $demande = fn (array $x) => $x + [
        'objet' => 'X', 'destination' => 'X', 'zone_code' => 'INTERIEUR', 'date_depart' => '2026-06-01', 'date_retour' => '2026-06-02', 'etapes' => [],
        'participants' => [['agent_id' => $agent->id, 'type_prise_en_charge' => 'JOURNEE_COMPLETE']],
    ];
    $this->actingAs($this->a);

    $this->postJson('/api/demandes', $demande(['projet_id' => $this->b['projet']->id]))->assertStatus(422)->assertJsonValidationErrors('projet_id');
    $this->postJson('/api/demandes', $demande(['modele_om_id' => $this->b['modele']->id]))->assertStatus(422)->assertJsonValidationErrors('modele_om_id');
    $this->postJson('/api/demandes', $demande(['participants' => [['agent_id' => $this->b['agent']->id, 'type_prise_en_charge' => 'JOURNEE_COMPLETE']]]))->assertStatus(422)->assertJsonValidationErrors('participants.0.agent_id');
    $this->putJson('/api/circuit', ['etapes' => [['libelle' => 'X', 'approbateur' => 'UTILISATEUR', 'utilisateur_id' => $this->b['user']->id]]])->assertStatus(422);
    $this->putJson('/api/circuit', ['etapes' => [['libelle' => 'X', 'approbateur' => 'ROLE', 'role' => 'DG', 'projets' => [$this->b['projet']->id]]]])->assertStatus(422);
    $this->postJson('/api/delegations', ['delegataire_id' => $this->b['user']->id, 'du' => today()->toDateString(), 'au' => today()->toDateString(), 'motif' => 'Congé'])->assertStatus(422);
    $this->postJson('/api/admin/invitations', ['email' => 'z@demo.test', 'role' => 'LECTEUR', 'agent_id' => $this->b['agent']->id])->assertStatus(422);
    $this->getJson('/api/referentiels/projets')->assertOk()->assertDontSee('SECRETB');
    $this->putJson('/api/referentiels/projets/'.$this->b['projet']->id, ['libelle' => 'PIRATE'])->assertNotFound();
    $this->deleteJson('/api/referentiels/projets/'.$this->b['projet']->id)->assertNotFound();
    // Le même code reste libre ici, et les dates de B n'alertent personne.
    $this->postJson('/api/referentiels/projets', ['code' => 'SECRETB', 'libelle' => 'Le mien'])->assertCreated();
    $this->postJson('/api/demandes/chevauchements', ['agents' => [$this->b['agent']->id], 'date_depart' => '2026-01-01', 'date_retour' => '2026-12-31'])->assertOk()->assertJsonPath('data', []);

    expect(empreinteDeB($this->orgB))->toEqual($avant);
});

it('limite le visa d’accueil et le code affiché sur place à leur organisation', function () {
    $lire = fn (string $org) => $this->postJson('/api/accueil/lire', ['organisation' => $org, 'jeton' => 'jeton-b']);
    $lire('org-test')->assertNotFound();
    $lire('inconnue')->assertNotFound();
    $lire('org-b')->assertOk()->assertJsonPath('data.lieu', 'SECRETB');
    foreach (['signer', 'attestation'] as $r) {
        $this->postJson("/api/accueil/{$r}", ['organisation' => 'org-test', 'jeton' => 'jeton-b'])->assertNotFound();
    }
    $this->actingAs($this->a)->postJson('/api/presences/qr', ['mission_id' => $this->b['mission']->id, 'heures' => 1])->assertNotFound();
    $this->postJson('/api/presences/qr', ['site_id' => $this->b['qr']->site_id, 'heures' => 1])->assertNotFound();
    expect(QrCode::where('code', 'SECRETBQR')->exists())->toBeFalse();
});

it('limite la vérification d’un QR code à l’organisation de son adresse', function () {
    $code = $this->b['document']->code;

    $this->getJson("/api/verifier/org-test/{$code}")->assertNotFound();
    $this->getJson("/api/verifier/inconnue/{$code}")->assertNotFound();
    $this->getJson("/api/verifier/org-b/{$code}")->assertOk()->assertJsonPath('data.reference', 'SECRETB-OM');
});

it('laisse deux organisations employer les mêmes codes', function () {
    // Matricule, téléphone, zone et tarif déjà pris chez B : sans effet chez A.
    $this->actingAs($this->a)->postJson('/api/agents', [
        'nom' => 'A', 'prenoms' => 'A', 'matricule' => 'SECRETB-1', 'telephone' => $this->b['agent']->telephone, 'operateur' => 'MTN', 'indice' => 850,
    ])->assertCreated();
    $this->postJson('/api/baremes', [
        'categorie' => 'INDICE_SUP_800', 'zone_code' => 'INTERIEUR', 'type_prise_en_charge' => 'JOURNEE_COMPLETE', 'taux_journalier' => 30000,
    ])->assertCreated();
    OrdreMission::factory()->create(['reference_om' => 'SECRETB-OM']);

    expect(Bareme::sole()->taux_journalier)->toBe(30000)
        ->and(Contexte::pour($this->orgB->id, fn () => Bareme::sole()->taux_journalier))->toBe(45001);

    // L'adresse e-mail, elle, identifie un compte sur toute la plateforme.
    $this->postJson('/api/admin/users', ['name' => 'X', 'email' => 'SecretB@demo.test', 'password' => 'MotDePasse9@x', 'role' => 'LECTEUR'])
        ->assertStatus(422)->assertJsonValidationErrors('email');
});

it('ne modifie que sa propre configuration', function () {
    $avant = empreinteDeB($this->orgB);
    $droitsB = $this->b['user']->permissions();

    $this->actingAs($this->a)->putJson('/api/admin/settings', ['partAvance' => 55, 'appName' => 'Application A'])->assertOk();
    $this->putJson('/api/admin/organisation', ['nom' => 'Organisation A', 'couleur' => '#112233'])->assertOk();
    $this->putJson('/api/admin/roles/LECTEUR/permissions', ['permissions' => ['dashboard.consulter']])->assertOk();
    $this->postJson('/api/admin/roles', ['code' => 'AUDITEUR_A', 'libelle' => 'Auditeur A', 'permissions' => ['om.consulter']])->assertSuccessful();
    $this->postJson('/api/notifications/lues')->assertOk();

    expect(empreinteDeB($this->orgB))->toEqual($avant)
        ->and($this->b['user']->permissions())->toBe($droitsB);
    $this->actingAs($this->b['user'])->getJson('/api/admin/parametres/part-avance')->assertDontSee('55');
    $this->getJson('/api/admin/parametres/application')->assertJsonPath('data.nom', 'SECRETB application');
    $this->getJson('/api/admin/roles')->assertDontSee('Auditeur A');
});

it('sépare les fichiers et les suivis de tâche', function () {
    $this->actingAs($this->a)->getJson('/api/rapports/export/download?fichier=rapports/SECRETB.xlsx')->assertStatus(404);
    foreach (['../'.$this->orgB->id.'/rapports/SECRETB.xlsx', 'rapports/../../'.$this->orgB->id.'/rapports/SECRETB.xlsx'] as $chemin) {
        expect($this->getJson('/api/rapports/export/download?fichier='.urlencode($chemin))->status())->toBeIn([403, 404, 422]);
    }

    Contexte::pour($this->orgB->id, fn () => Cache::put(Contexte::cle('lot_job:suivi-b'), ['statut' => 'TERMINE'], 60));
    Contexte::pour($this->orgB->id, fn () => Cache::put(Contexte::cle('etat_job:suivi-b'), ['statut' => 'TERMINE'], 60));
    $this->getJson('/api/paiements/lots/job/suivi-b')->assertJsonPath('data.statut', 'INTROUVABLE');
    $this->getJson('/api/rapports/export/job/suivi-b')->assertJsonPath('data.statut', 'INTROUVABLE');
    $this->actingAs($this->b['user'])->getJson('/api/paiements/lots/job/suivi-b')->assertJsonPath('data.statut', 'TERMINE');

    // Export produit par la tâche de fond : dans le dossier et avec les données de A seulement.
    foreach ([[$this->a, $this->organisation->id, false], [$this->b['user'], $this->orgB->id, true]] as [$user, $org, $attendu]) {
        $suivi = $this->actingAs($user)->postJson('/api/rapports/export-async', ['dimension' => 'agent', 'format' => 'xlsx'])->assertStatus(202)->json('tracking_id');
        $this->getJson("/api/rapports/export/job/{$suivi}")->assertJsonPath('data.statut', 'TERMINE');
        $texte = Contexte::pour($org, function () {
            $disque = Storage::disk('local');
            $fichier = collect($disque->allFiles())->reject(fn ($f) => str_contains($f, 'SECRETB'))->first(fn ($f) => str_ends_with($f, '.xlsx'));

            return json_encode(IOFactory::load($disque->path($fichier))->getActiveSheet()->toArray());
        });
        expect(str_contains($texte, 'SECRETB'))->toBe($attendu);
    }
});

it('limite le portail à l’organisation dont l’agent donne le code', function () {
    $identite = ['reference_om' => 'SECRETB-OM', 'matricule' => 'SECRETB-1'];

    foreach (['org-test', 'inconnue', ''] as $code) {
        $this->postJson('/api/portail/acces', $identite + ['organisation' => $code])->assertStatus(422)->assertJsonMissingPath('data.jeton');
    }

    $jeton = $this->postJson('/api/portail/acces', $identite + ['organisation' => ' ORG-B '])->assertOk()->json('data.jeton');
    $this->withHeader('X-Jeton-Preuve', $jeton)->getJson('/api/portail/ordre')->assertOk();
    // Le jeton l'emporte sur un code envoyé en plus.
    $this->withHeader('X-Jeton-Preuve', $jeton)->getJson('/api/portail/ordre?organisation=org-test')->assertOk()->assertSee('SECRETB');

    Contexte::plateforme(fn () => $this->orgB->forceFill(['actif' => false])->save());
    $this->withHeader('X-Jeton-Preuve', $jeton)->getJson('/api/portail/ordre')->assertStatus(401);
});

// ── La base elle-même ────────────────────────────────────────────────────────

it('la base refuse la lecture et l’écriture croisées, même en SQL direct', function () {
    foreach (TABLES as $table) {
        expect(DB::table($table)->where('organisation_id', $this->orgB->id)->count())->toBe(0, $table)
            ->and(DB::table($table)->where('organisation_id', $this->orgB->id)->delete())->toBe(0, $table);
    }
    expect(DB::table('agents')->where('id', $this->b['agent']->id)->update(['nom' => 'PIRATE']))->toBe(0);

    $refuse = fn (Closure $sql) => expect(fn () => DB::transaction($sql))->toThrow(QueryException::class);
    $refuse(fn () => DB::table('agents')->insert(['organisation_id' => $this->orgB->id, 'nom' => 'X', 'prenoms' => 'X', 'matricule' => 'X', 'telephone' => '0190000009', 'operateur' => 'MTN', 'categorie' => 'INDICE_SUP_800']));
    // Rattacher sa ligne à l'objet d'une autre organisation (clé étrangère composée).
    $refuse(fn () => OrdreMission::factory()->create(['mission_id' => $this->b['mission']->id]));
    $refuse(fn () => User::factory()->create(['agent_id' => $this->b['agent']->id]));
    // Déplacer une ligne vers une autre organisation.
    $mien = Agent::factory()->create();
    $refuse(fn () => DB::table('agents')->where('id', $mien->id)->update(['organisation_id' => $this->orgB->id]));
});

it('ne lit ni n’écrit rien sans organisation', function () {
    Contexte::pour(null, function () {
        foreach (TABLES as $table) {
            expect(DB::table($table)->count())->toBe(0, $table);
        }
        expect(Agent::count())->toBe(0)
            ->and(fn () => Agent::factory()->create())->toThrow(LogicException::class);
    });
});

it('le mode plateforme n’ouvre aucune table métier', function () {
    Contexte::avecPlateformeSeule(function () {
        foreach (array_diff(TABLES, ['users', 'audit_logs', 'abonnements', 'echeances_abonnement']) as $table) {
            expect(DB::table($table)->count())->toBe(0, $table);
        }
        expect(DB::table('users')->count())->toBeGreaterThan(1)
            ->and(DB::table('audit_logs')->whereNotNull('organisation_id')->count())->toBe(0);
    });
});

it('protège toute table portant une organisation, avec un compte sans privilège', function () {
    expect(VerifierPlateforme::anomalies())->toBe([]);

    DB::statement('alter table agents no force row level security');
    expect(VerifierPlateforme::anomalies())->toHaveCount(1);
});

it('rétablit l’organisation après un retour arrière et après une erreur SQL', function () {
    try {
        DB::transaction(fn () => Contexte::pour($this->orgB->id, fn () => DB::select('select 1/0')));
    } catch (QueryException) {
    }

    expect(Contexte::id())->toBe($this->organisation->id)
        ->and(DB::selectOne("select current_setting('app.organisation_id') as o")->o)->toBe((string) $this->organisation->id)
        ->and(DB::table('agents')->where('nom', 'SECRETB')->count())->toBe(0);
});

it('garde le journal d’audit en ajout seul', function () {
    $ligne = AuditLog::create(['user_id' => $this->a->id, 'action' => 'TEST', 'entite' => 'session', 'donnees' => []]);

    expect(fn () => DB::transaction(fn () => DB::table('audit_logs')->where('id', $ligne->id)->update(['action' => 'EFFACE'])))->toThrow(QueryException::class, 'ajout seul')
        ->and(fn () => DB::transaction(fn () => DB::table('audit_logs')->where('id', $ligne->id)->delete()))->toThrow(QueryException::class, 'ajout seul')
        ->and(fn () => DB::transaction(fn () => DB::statement('truncate audit_logs')))->toThrow(QueryException::class, 'ajout seul');

    // Supprimer un compte détache son auteur sans perdre la trace.
    $this->a->delete();
    expect($ligne->fresh()->user_id)->toBeNull()->and($ligne->fresh()->action)->toBe('TEST');
});
