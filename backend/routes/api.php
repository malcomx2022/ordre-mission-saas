<?php

use App\Http\Controllers\Api\AbonnementController;
use App\Http\Controllers\Api\AccueilController;
use App\Http\Controllers\Api\AgentController;
use App\Http\Controllers\Api\AnalyseController;
use App\Http\Controllers\Api\AuditController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BackupController;
use App\Http\Controllers\Api\BailleurController;
use App\Http\Controllers\Api\BaremeController;
use App\Http\Controllers\Api\CarnetController;
use App\Http\Controllers\Api\ChangeController;
use App\Http\Controllers\Api\CircuitController;
use App\Http\Controllers\Api\ComptabiliteController;
use App\Http\Controllers\Api\ConnexionPaiementController;
use App\Http\Controllers\Api\DemandeController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\DossierController;
use App\Http\Controllers\Api\EtatPaiementController;
use App\Http\Controllers\Api\InscriptionController;
use App\Http\Controllers\Api\LiquidationController;
use App\Http\Controllers\Api\MissionController;
use App\Http\Controllers\Api\ModeleOmController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OrganisationController;
use App\Http\Controllers\Api\PaiementController;
use App\Http\Controllers\Api\PaysController;
use App\Http\Controllers\Api\PortailPreuveController;
use App\Http\Controllers\Api\PresenceController;
use App\Http\Controllers\Api\PreuveController;
use App\Http\Controllers\Api\RapportController;
use App\Http\Controllers\Api\RapprochementController;
use App\Http\Controllers\Api\ReferentielController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\SignatureController;
use App\Http\Controllers\Api\TransmissionController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\ValidationController;
use App\Http\Middleware\ExigerMfa;
use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\MaintenanceApplication;
use App\Http\Middleware\OrganisationCourante;
use App\Http\Middleware\OrganisationPortail;
use App\Http\Middleware\ReserveOrganisation;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes - Gestion des Missions
|--------------------------------------------------------------------------
| Autorisation par PERMISSION (middleware `permission:`), adossée aux Gates définies
| dans AuthServiceProvider. Le SUPER_ADMIN passe toute garde (Gate::before).
*/

// ── Authentification (publiques + rate limiting strict) ──
Route::prefix('auth')->middleware('throttle:login')->group(function () {
    Route::post('login', [AuthController::class, 'login']);
    Route::post('mot-de-passe/email', [AuthController::class, 'sendResetLink']);
    Route::post('mot-de-passe/reset', [AuthController::class, 'resetPassword']);
});
// Second facteur : limité par COMPTE (les essais ne se diluent pas sur plusieurs adresses IP).
Route::post('auth/mfa/verifier', [AuthController::class, 'verifierMfa'])->middleware('throttle:mfa');

// ── Portail PUBLIC des preuves de mission (agents, sans compte) ──
// Identification par code d'organisation + référence d'OM + matricule → jeton chiffré limité à cet OM
// (en-tête X-Jeton-Preuve). Cf. docs/preuves-mission.md.
Route::prefix('portail')->middleware(['throttle:portail', OrganisationPortail::class])->group(function () {
    Route::post('acces', [PortailPreuveController::class, 'acces']);
    Route::get('ordre', [PortailPreuveController::class, 'ordre']);
    Route::post('preuves', [PortailPreuveController::class, 'deposer']);
});

// ── Inscription d'une organisation et invitation d'un membre (liens reçus par e-mail) ──
Route::get('inscription/modeles', [InscriptionController::class, 'modeles'])->middleware('throttle:portail');
Route::middleware('throttle:login')->group(function () {
    Route::post('inscription', [InscriptionController::class, 'demander']);
    Route::post('inscription/lire', [InscriptionController::class, 'lire']);
    Route::post('inscription/confirmer', [InscriptionController::class, 'confirmer']);
    Route::post('invitation/lire', [InscriptionController::class, 'lireInvitation']);
    Route::post('invitation/accepter', [InscriptionController::class, 'accepterInvitation']);
});

// ── Vérification PUBLIQUE d'un ordre de mission par son QR code (validité seulement) ──
Route::get('verifier/{organisation}/{code}', [DocumentController::class, 'verifier'])->middleware(['throttle:portail', OrganisationPortail::class]);

// ── Visa d'accueil PUBLIC : la personne qui reçoit la mission atteste un passage (lien reçu, sans compte) ──
Route::prefix('accueil')->middleware(['throttle:portail', OrganisationPortail::class])->group(function () {
    Route::post('lire', [AccueilController::class, 'lire']);
    Route::post('signer', [AccueilController::class, 'signer']);
    Route::post('attestation', [AccueilController::class, 'attestation']);
});

// ── Notifications des prestataires de paiement : authentifiées par leur signature ──
Route::post('webhooks/paiements/{organisation}/{prestataire}', [TransmissionController::class, 'notifier'])->middleware('throttle:webhook');

// ── Routes protégées par Sanctum + rate limiting global ──
// ForcePasswordChange bloque l'API tant qu'un changement de mot de passe est requis
// (création/réinitialisation administrative), sauf l'échappatoire de changement.
// OrganisationCourante fixe l'organisation du compte ; ExigerMfa bloque un profil sensible
// tant que la double authentification n'est pas activée.
Route::middleware(['auth:sanctum', OrganisationCourante::class, 'throttle:api', MaintenanceApplication::class, ForcePasswordChange::class, ExigerMfa::class])->group(function () {

    // Auth (tous les utilisateurs connectés)
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::get('auth/me', [AuthController::class, 'me']);
    // Permissions de l'utilisateur courant (pilote l'UI du frontend).
    Route::get('auth/me/permissions', [AuthController::class, 'permissions']);
    // Changement de mot de passe par l'utilisateur lui-même (lève must_change_password).
    Route::post('auth/mot-de-passe/changer', [AuthController::class, 'changePassword']);
    // Double authentification par application : enrôlement puis activation.
    Route::post('auth/mfa/preparer', [AuthController::class, 'preparerMfa'])->middleware('throttle:login');
    Route::post('auth/mfa/activer', [AuthController::class, 'activerMfa'])->middleware('throttle:login');

    // ── PLATEFORME : réservée à l'exploitant (aucune donnée métier) ──
    Route::prefix('plateforme')->middleware('permission:plateforme.gerer')->group(function () {
        Route::get('organisations', [OrganisationController::class, 'index']);
        Route::post('organisations', [OrganisationController::class, 'store']);
        Route::post('organisations/{organisation}/suspendre', [OrganisationController::class, 'suspendre'])->whereNumber('organisation');
        Route::post('organisations/{organisation}/reactiver', [OrganisationController::class, 'reactiver'])->whereNumber('organisation');
        Route::get('journal', [OrganisationController::class, 'journal']);

        // Pays ouverts aux inscriptions, et les analyses qui l'ont permis.
        Route::get('pays', [PaysController::class, 'index']);
        Route::post('pays/{pays}/ouvrir', [PaysController::class, 'ouvrir'])->where('pays', '[A-Z]{2}');
        Route::post('pays/{pays}/fermer', [PaysController::class, 'fermer'])->where('pays', '[A-Z]{2}');

        // Offres et abonnements : l'usage n'y est donné qu'en nombres.
        Route::get('abonnements', [AbonnementController::class, 'index']);
        Route::post('offres', [AbonnementController::class, 'creerOffre']);
        Route::put('offres/{offre}', [AbonnementController::class, 'modifierOffre']);
        Route::post('organisations/{organisation}/abonnement', [AbonnementController::class, 'souscrire'])->whereNumber('organisation');
        Route::post('organisations/{organisation}/abonnement/resilier', [AbonnementController::class, 'resilier'])->whereNumber('organisation');
        Route::post('echeances/{echeance}/regler', [AbonnementController::class, 'regler']);

        // Sauvegardes : elles contiennent TOUTES les organisations.
        Route::get('backups', [BackupController::class, 'index']);
        Route::post('backups', [BackupController::class, 'store']);
        Route::get('backups/{name}/download', [BackupController::class, 'download']);
        Route::post('backups/{name}/restaurer', [BackupController::class, 'restaurer']);
        Route::delete('backups/{name}', [BackupController::class, 'destroy']);
    });

    // ── ORGANISATION : tout le reste ──
    Route::middleware(ReserveOrganisation::class)->group(function () {

        // Notifications in-app (feed de la cloche) — personnelles, tout authentifié.
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/lues', [NotificationController::class, 'marquerToutLu']);
        Route::post('notifications/{notification}/lu', [NotificationController::class, 'marquerLu']);

        // ── Référentiels de l'organisation : lus par tous les formulaires, gérés à part ──
        Route::get('referentiels', [ReferentielController::class, 'index']);
        Route::middleware('permission:referentiels.gerer')->group(function () {
            Route::get('referentiels/{liste}', [ReferentielController::class, 'show']);
            Route::post('referentiels/{liste}', [ReferentielController::class, 'store']);
            Route::put('referentiels/{liste}/{entree}', [ReferentielController::class, 'update'])->whereNumber('entree');
            Route::delete('referentiels/{liste}/{entree}', [ReferentielController::class, 'destroy'])->whereNumber('entree');
        });

        // ── Demandes de mission : chacun voit les siennes et celles qu'il doit décider (filtré par le contrôleur) ──
        Route::get('demandes', [DemandeController::class, 'index']);
        Route::middleware('permission:demandes.creer')->group(function () {
            Route::get('demandes/agents', [DemandeController::class, 'agents']);
            Route::post('demandes/chevauchements', [DemandeController::class, 'chevauchements']);
            Route::post('demandes', [DemandeController::class, 'store']);
            Route::put('demandes/{demande}', [DemandeController::class, 'update']);
            Route::post('demandes/{demande}/soumettre', [DemandeController::class, 'soumettre']);
            Route::post('demandes/{demande}/annuler', [DemandeController::class, 'annuler']);
            Route::post('missions/{mission}/avenant', [DemandeController::class, 'avenant']);
        });
        Route::get('demandes/{demande}', [DemandeController::class, 'show']);
        Route::middleware('permission:demandes.approuver')->group(function () {
            Route::post('demandes/{demande}/decider', [DemandeController::class, 'decider']);
            Route::post('missions/{mission}/annuler', [DemandeController::class, 'annulerMission']);
            Route::get('delegations', [CircuitController::class, 'delegations']);
            Route::post('delegations', [CircuitController::class, 'deleguer']);
            Route::post('delegations/{delegation}/revoquer', [CircuitController::class, 'revoquerDelegation']);
        });
        // Document émis : bénéficiaire, demandeur ou droit de consultation (contrôlé par le contrôleur).
        Route::get('documents/{document}/pdf', [DocumentController::class, 'pdf']);

        // ── Circuit d'approbation et modèles d'ordre ──
        Route::middleware('permission:circuits.gerer')->group(function () {
            Route::get('circuit', [CircuitController::class, 'show']);
            Route::put('circuit', [CircuitController::class, 'update']);
            Route::delete('circuit', [CircuitController::class, 'abandonner']);
            Route::post('circuit/publier', [CircuitController::class, 'publier']);
            Route::post('circuit/simuler', [CircuitController::class, 'simuler']);
        });
        Route::middleware('permission:modeles.gerer')->group(function () {
            Route::get('modeles-om', [ModeleOmController::class, 'index']);
            Route::post('modeles-om', [ModeleOmController::class, 'store']);
            Route::post('modeles-om/apercu', [ModeleOmController::class, 'apercu'])->middleware('throttle:export');
            Route::put('modeles-om/{modele}', [ModeleOmController::class, 'update']);
            Route::post('modeles-om/{modele}/publier', [ModeleOmController::class, 'publier']);
            Route::put('modeles-om/{modele}/reglage', [ModeleOmController::class, 'regler']);
        });

        // ── Carnet de mission (ses propres missions, sans aucun montant) ──
        Route::middleware('permission:carnet.consulter')->group(function () {
            Route::get('carnet', [CarnetController::class, 'index']);
            Route::get('carnet/{mission}', [CarnetController::class, 'show'])->whereNumber('mission');
            Route::put('carnet/{mission}/rapport', [CarnetController::class, 'enregistrerRapport'])->whereNumber('mission');
            Route::post('carnet/{mission}/rapport/soumettre', [CarnetController::class, 'soumettreRapport'])->whereNumber('mission');
            Route::post('carnet/{mission}/livrables', [CarnetController::class, 'remettreLivrable'])->whereNumber('mission');
            // Passages (arrivée, départ) et visa d'accueil.
            Route::post('carnet/{mission}/passages', [PresenceController::class, 'signaler'])->whereNumber('mission');
            Route::post('carnet/{mission}/passages/{pointage}/piece', [PresenceController::class, 'joindre'])->whereNumber('mission');
            Route::post('carnet/{mission}/passages/{pointage}/contester', [PresenceController::class, 'contester'])->whereNumber('mission');
            Route::post('carnet/{mission}/visas', [PresenceController::class, 'demanderVisa'])->whereNumber('mission');
            Route::get('carnet/{mission}/attestation-vierge', [PresenceController::class, 'attestationVierge'])->whereNumber('mission');
            // Frais réels : ces réponses portent des montants, le téléphone ne les conserve pas.
            Route::get('carnet/{mission}/depenses', [LiquidationController::class, 'mesDepenses'])->whereNumber('mission');
            Route::post('carnet/{mission}/depenses', [LiquidationController::class, 'declarer'])->whereNumber('mission');
            Route::delete('carnet/{mission}/depenses/{depense}', [LiquidationController::class, 'retirer'])->whereNumber('mission');
        });
        // Pièces : personne concernée ou service habilité (contrôlé par le contrôleur).
        Route::get('passages/{pointage}/piece', [PresenceController::class, 'piece']);
        Route::get('depenses/{depense}/piece', [LiquidationController::class, 'piece']);

        // ── Présences : constater un passage n'ouvre aucun paiement ──
        Route::middleware('permission:presences.valider')->group(function () {
            Route::get('presences', [PresenceController::class, 'index']);
            Route::get('presences/missions', [PresenceController::class, 'missions']);
            Route::get('presences/missions/{mission}', [PresenceController::class, 'mission']);
            Route::post('presences/missions/{mission}/visas', [PresenceController::class, 'creerVisa']);
            Route::delete('presences/visas/{visa}', [PresenceController::class, 'revoquerVisa']);
            Route::post('presences/ordres/{ordre}/valider', [PresenceController::class, 'valider']);
            Route::post('presences/ordres/{ordre}/attestation', [PresenceController::class, 'verserAttestation']);
            Route::get('presences/qr', [PresenceController::class, 'qr']);
            Route::post('presences/qr', [PresenceController::class, 'creerQr']);
            Route::delete('presences/qr/{qr}', [PresenceController::class, 'revoquerQr']);
            Route::post('presences/{pointage}/decider', [PresenceController::class, 'decider']);
        });

        // ── Dépenses, liquidation et dossier : préparer, valider et payer restent séparés ──
        Route::middleware('permission:liquidations.consulter')->group(function () {
            Route::get('depenses', [LiquidationController::class, 'depenses']);
            Route::get('liquidations', [LiquidationController::class, 'index']);
            Route::get('liquidations/ordres/{ordre}', [LiquidationController::class, 'show']);
            Route::get('dossiers', [DossierController::class, 'index']);
            Route::get('dossiers/{mission}', [DossierController::class, 'show']);
            Route::get('dossiers/{mission}/pdf', [DossierController::class, 'pdf'])->middleware('throttle:export');
        });
        Route::middleware('permission:depenses.verifier')->group(function () {
            Route::post('ordres/{ordre}/depenses', [LiquidationController::class, 'saisir']);
            Route::post('analyses/signalements/examiner', [AnalyseController::class, 'examiner']);
            Route::get('taux-change', [ChangeController::class, 'index']);
            Route::post('taux-change', [ChangeController::class, 'store']);
            Route::delete('taux-change/{taux}', [ChangeController::class, 'destroy']);
            Route::post('depenses/{depense}/verifier', [LiquidationController::class, 'verifier']);
            Route::post('liquidations/ordres/{ordre}', [LiquidationController::class, 'preparer']);
        });
        Route::middleware('permission:liquidations.valider')->group(function () {
            Route::post('depenses/{depense}/autoriser', [LiquidationController::class, 'autoriser']);
            Route::post('liquidations/{liquidation}/decider', [LiquidationController::class, 'decider']);
            Route::post('liquidations/{liquidation}/annuler', [LiquidationController::class, 'annuler']);
            Route::post('dossiers/{mission}/clore', [DossierController::class, 'clore']);
        });
        // Livrable : participant ou validateur (contrôlé par le contrôleur).
        Route::get('livrables/{livrable}/fichier', [CarnetController::class, 'livrable']);
        Route::middleware('permission:comptes_rendus.valider')->group(function () {
            Route::get('comptes-rendus', [CarnetController::class, 'rapports']);
            Route::get('comptes-rendus/{rapport}', [CarnetController::class, 'rapport']);
            Route::post('comptes-rendus/{rapport}/decider', [CarnetController::class, 'decider']);
        });

        // Agents (référentiel personnel)
        Route::middleware('permission:personnel.consulter')->group(function () {
            Route::get('agents', [AgentController::class, 'index']);
            Route::get('agents/stats', [AgentController::class, 'stats']);
            Route::get('agents/recherche', [AgentController::class, 'recherche']);
            Route::get('agents/{agent}', [AgentController::class, 'show']);
        });
        Route::middleware('permission:personnel.gerer')->group(function () {
            Route::post('agents', [AgentController::class, 'store']);
            Route::put('agents/{agent}', [AgentController::class, 'update']);
            Route::delete('agents/{agent}', [AgentController::class, 'destroy']);
            Route::post('agents/import', [AgentController::class, 'import']);
        });

        // Ordres de mission - consultation
        Route::middleware('permission:om.consulter')->group(function () {
            Route::get('ordres', [MissionController::class, 'index']);
            Route::get('ordres/{ordre}', [MissionController::class, 'show']);
            Route::get('ordres/{ordre}/pdf', [MissionController::class, 'pdf']);
            Route::get('ordres/{ordre}/pdf/download', [MissionController::class, 'pdfDownload']);
            // Épreuve filigranée, consultable avant toute validation.
            Route::get('ordres/{ordre}/pdf/brouillon', [MissionController::class, 'pdfBrouillon']);
            Route::get('ordres/{ordre}/historique', [MissionController::class, 'historique']);
            // Preuves de mission d'un OM : liste, détail, fichier (visualiser / imprimer).
            Route::get('ordres/{ordre}/preuves', [PreuveController::class, 'pourOrdre']);
            Route::get('preuves/{preuve}/fichier', [PreuveController::class, 'fichier']);
        });

        // Preuves de mission : file de vérification et décisions de la comptabilité.
        // Une preuve ACCEPTEE conditionne le paiement du reliquat.
        Route::middleware('permission:paiements.preuves')->group(function () {
            Route::get('preuves', [PreuveController::class, 'index']);
            Route::get('preuves/{preuve}', [PreuveController::class, 'show']);
            Route::post('ordres/{ordre}/preuves', [PreuveController::class, 'store']);
            Route::post('preuves/{preuve}/accepter', [PreuveController::class, 'accepter']);
            Route::post('preuves/{preuve}/refuser', [PreuveController::class, 'refuser']);
            Route::delete('preuves/{preuve}', [PreuveController::class, 'destroy']);
        });

        // Missions (retranscription système externe : 1 mission + N OM)
        Route::post('missions', [MissionController::class, 'storeMission'])->middleware('permission:om.retranscrire');
        // Amendement d'un OM (rallonge/réduction des jours facturés). L'avance engagée
        // ne bouge plus ; le reliquat absorbe l'écart. Cf. docs/amendement-om.md.
        Route::post('ordres/{ordre}/amender', [MissionController::class, 'amender'])->middleware('permission:om.retranscrire');

        // ── ÉTAT DE PAIEMENT d'une mission : l'objet que le circuit valide ──
        // Un état = 1 mission, N bénéficiaires, colonnes AVANCE et RELIQUAT.
        // Sa validation finale par le DG ouvre la génération des fichiers de paiement.
        Route::middleware('permission:om.consulter')->group(function () {
            // Liste des missions : point d'entrée du circuit (N OM + 1 état).
            Route::get('missions', [MissionController::class, 'missions']);
            // File de travail du circuit, filtrable par statut.
            Route::get('etats', [EtatPaiementController::class, 'index']);
            Route::get('missions/{mission}/etat', [EtatPaiementController::class, 'show']);
            Route::get('missions/{mission}/etat/brouillon', [EtatPaiementController::class, 'brouillon']);
            Route::get('missions/{mission}/etat/telecharger', [EtatPaiementController::class, 'telecharger']);
            // État général consolidé : servi seulement quand les deux tranches sont validées.
            Route::get('missions/{mission}/etat/final', [EtatPaiementController::class, 'telechargerFinal']);
        });
        // Récapitulatif : produit ou rafraîchit le brouillon de l'état.
        Route::post('missions/{mission}/etat/recapituler', [EtatPaiementController::class, 'recapituler'])
            ->middleware('permission:om.retranscrire');
        // Numérotation manuelle, selon le registre papier de l'agence.
        Route::put('etats/{etat}/numero', [EtatPaiementController::class, 'definirNumero'])
            ->middleware('permission:om.numeroter');
        // Étape 1 — contrôle de conformité.
        Route::post('etats/{etat}/controler', [EtatPaiementController::class, 'controler'])
            ->middleware('permission:om.valider');
        // Étape 2 — visa du DAF.
        Route::post('etats/{etat}/viser', [EtatPaiementController::class, 'viser'])
            ->middleware('permission:om.viser');
        // Étape 3 — validation finale du DG : verrouille l'état, ouvre le paiement.
        Route::post('etats/{etat}/approuver', [EtatPaiementController::class, 'approuver'])
            ->middleware('permission:om.approuver');
        // Rejet motivé, ouvert aux trois acteurs.
        Route::post('etats/{etat}/rejeter', [EtatPaiementController::class, 'rejeter'])
            ->middleware('permission:om.rejeter');

        // Validation OM par OM (missions SANS état : reprise de données, correction
        // unitaire). Une seule étape IMPORTE -> VALIDE ; refusée dès qu'un état existe,
        // pour garder une seule source de vérité sur le statut. Le circuit à trois
        // signatures se joue sur l'état (cf. /etats/*). Cf. docs/circuits-validation.md.
        Route::post('ordres/{ordre}/valider', [ValidationController::class, 'valider'])
            ->middleware('permission:om.valider');
        // Rejet motivé, depuis IMPORTE.
        Route::post('ordres/{ordre}/rejeter', [ValidationController::class, 'rejeter'])
            ->middleware('permission:om.rejeter');

        // Paiements (mode GÉNÉRATION)
        Route::middleware('permission:paiements.consulter')->group(function () {
            Route::get('paiements/lots', [PaiementController::class, 'index']);
            Route::get('paiements/lots/previsualiser', [PaiementController::class, 'previsualiser']);
            Route::get('paiements/statuts', [PaiementController::class, 'statuts']);
            Route::get('paiements/historique', [PaiementController::class, 'historique']);
            Route::get('paiements/lots/{lot}/download', [PaiementController::class, 'download']);
            Route::get('paiements/lots/job/{trackingId}', [PaiementController::class, 'statutJob']);
            // Régularisations (trop-perçus à récupérer) — consultation.
            Route::get('paiements/regularisations', [PaiementController::class, 'regularisations']);
            // Document de retenue sur salaire (PDF) à remettre à la RH.
            Route::get('paiements/regularisations/{versement}/document', [PaiementController::class, 'documentRetenue']);
        });
        // Relevé de l'opérateur : l'application propose, chaque versement se confirme.
        Route::middleware('permission:paiements.confirmer')->group(function () {
            Route::get('paiements/lots/{lot}/releve', [RapprochementController::class, 'show']);
            Route::post('paiements/lots/{lot}/releve', [RapprochementController::class, 'importer']);
            Route::post('paiements/lots/{lot}/rapprocher', [RapprochementController::class, 'appliquer'])->middleware('throttle:paiement');
        });
        Route::middleware('throttle:paiement')->group(function () {
            Route::post('paiements/lots/generer', [PaiementController::class, 'generer'])->middleware('permission:paiements.generer');
            Route::post('paiements/lots/{lot}/erreur', [PaiementController::class, 'marquerErreur'])->middleware('permission:paiements.generer');
            Route::post('paiements/lots/{lot}/confirmer', [PaiementController::class, 'confirmer'])->middleware('permission:paiements.confirmer');
            // Régularisation recouvrée (retenue appliquée par la RH) — constat manuel.
            Route::post('paiements/regularisations/{versement}/recouvrer', [PaiementController::class, 'recouvrer'])->middleware('permission:paiements.confirmer');
        });

        // Paiement par un prestataire : transmission du lot, puis suivi de chaque instruction.
        Route::middleware('permission:paiements.consulter')->group(function () {
            Route::get('paiements/connexions', [TransmissionController::class, 'connexions']);
            Route::get('paiements/instructions', [TransmissionController::class, 'aSuivre']);
            Route::get('paiements/lots/{lot}/instructions', [TransmissionController::class, 'instructions']);
        });
        Route::middleware(['permission:paiements.transmettre', 'throttle:paiement'])->group(function () {
            Route::post('paiements/lots/{lot}/transmettre', [TransmissionController::class, 'transmettre']);
            Route::post('paiements/instructions/{instruction}/actualiser', [TransmissionController::class, 'actualiser'])->withoutMiddleware('throttle:paiement');
            Route::post('paiements/instructions/{instruction}/abandonner', [TransmissionController::class, 'abandonner']);
        });

        // Écritures remises au comptable
        Route::prefix('comptabilite')->middleware('permission:comptabilite.exporter')->group(function () {
            Route::get('', [ComptabiliteController::class, 'index']);
            Route::put('plan', [ComptabiliteController::class, 'plan']);
            Route::post('exports', [ComptabiliteController::class, 'exporter'])->middleware('throttle:export');
            Route::post('exports/{export}/annuler', [ComptabiliteController::class, 'annuler']);
            Route::get('exports/{export}/fichier', [ComptabiliteController::class, 'fichier'])->middleware('throttle:export');
        });

        // Barème (per diem)
        Route::middleware('permission:baremes.consulter')->group(function () {
            Route::get('baremes', [BaremeController::class, 'index']);
            Route::get('baremes/{bareme}', [BaremeController::class, 'show']);
            Route::get('taux', [BaremeController::class, 'index']); // alias rétro-compatible
        });
        Route::middleware('permission:baremes.modifier')->group(function () {
            Route::post('baremes', [BaremeController::class, 'store']);
            Route::put('baremes/{bareme}', [BaremeController::class, 'update']);
            Route::delete('baremes/{bareme}', [BaremeController::class, 'destroy']);
        });

        // États & Rapports
        Route::middleware('permission:rapports.consulter')->group(function () {
            Route::get('rapports/mensuel', [RapportController::class, 'mensuel']);
            Route::get('rapports/agents', [RapportController::class, 'agents']);
            Route::get('rapports/operateurs', [RapportController::class, 'operateurs']);
            Route::get('rapports/zones', [RapportController::class, 'zones']);
            Route::get('rapports/imputations', [RapportController::class, 'imputations']);
            Route::get('analyses', [AnalyseController::class, 'index']);
            Route::get('analyses/signalements', [AnalyseController::class, 'signalements']);
            Route::get('rapports/bailleurs', [BailleurController::class, 'index']);
            Route::get('rapports/bailleurs/{bailleur}', [BailleurController::class, 'show']);
            Route::get('rapports/bailleurs/{bailleur}/export', [BailleurController::class, 'exporter'])->middleware('throttle:export');
            Route::get('rapports/trop-percus', [RapportController::class, 'tropPercus']);
            Route::get('rapports/export', [RapportController::class, 'export'])->middleware('throttle:export');
            Route::get('rapports/export/download', [RapportController::class, 'exportDownload']);
            Route::post('rapports/export-async', [RapportController::class, 'exportAsync'])->middleware('throttle:export');
            Route::get('rapports/export/job/{trackingId}', [RapportController::class, 'statutExport']);
        });

        // Journal d'audit
        Route::middleware('permission:audit.consulter')->group(function () {
            Route::get('audit', [AuditController::class, 'index']);
            Route::get('audit/{audit}', [AuditController::class, 'show']);
        });

        // Administration
        Route::prefix('admin')->group(function () {
            // Gestion des utilisateurs (les actions sur les SUPER_ADMIN exigent superadmins.gerer, géré dans le contrôleur).
            Route::middleware('permission:utilisateurs.gerer')->group(function () {
                Route::get('users', [UserController::class, 'index']);
                Route::post('users', [UserController::class, 'store']);
                Route::put('users/{user}', [UserController::class, 'update']);
                Route::delete('users/{user}', [UserController::class, 'destroy']);
                Route::post('users/{user}/statut', [UserController::class, 'setActif']);
                Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword']);
                Route::post('users/{user}/mfa/reinitialiser', [UserController::class, 'reinitialiserMfa']);

                // Abonnement de l'organisation (lecture : l'exploitant le tient).
                Route::get('abonnement', [AbonnementController::class, 'show']);

                // Invitations par e-mail : la personne choisit elle-même son mot de passe.
                Route::get('invitations', [InscriptionController::class, 'invitations']);
                Route::post('invitations', [InscriptionController::class, 'inviter']);
                Route::post('invitations/{invitation}/revoquer', [InscriptionController::class, 'revoquer']);

                // Matrice rôle → permissions : lecture ouverte à l'administrateur.
                Route::get('roles', [RoleController::class, 'index']);
                // Overrides par utilisateur (RBAC niveau 2) : lecture ouverte à l'administrateur.
                Route::get('users/{user}/permissions', [UserController::class, 'permissions']);
            });

            // Édition de la matrice RBAC (flexible) : SUPER_ADMIN uniquement.
            Route::middleware('permission:roles.gerer')->group(function () {
                Route::put('roles/{role}/permissions', [RoleController::class, 'update']);
                Route::delete('roles/{role}/permissions', [RoleController::class, 'reset']);
                // Rôles personnalisés (RBAC niveau 3) : création / renommage / suppression.
                Route::post('roles', [RoleController::class, 'store']);
                Route::put('roles/{role}', [RoleController::class, 'rename']);
                Route::delete('roles/{role}', [RoleController::class, 'destroy']);
                // Overrides par utilisateur : écriture réservée au SUPER_ADMIN.
                Route::put('users/{user}/permissions', [UserController::class, 'updatePermissions']);
            });

            // Paramètres de l'organisation : SUPER_ADMIN uniquement (parametres.gerer).
            Route::middleware('permission:parametres.gerer')->group(function () {
                // Signatures électroniques des signataires du circuit (nom, prénoms,
                // fonction et image scannée). L'image n'est jamais renvoyée par l'API.
                Route::get('signatures', [SignatureController::class, 'index']);
                Route::post('signatures/{poste}', [SignatureController::class, 'store']);
                Route::delete('signatures/{poste}', [SignatureController::class, 'destroy']);

                // Paramètres système (liste blanche de clés, secret SMTP chiffré/masqué).
                Route::get('settings', [SettingsController::class, 'show']);
                Route::put('settings', [SettingsController::class, 'update']);
                // E-mail de test avec la configuration enregistrée (Paramètres › Messagerie).
                Route::post('settings/test-email', [SettingsController::class, 'testEmail']);

                // Identité de l'organisation (interface et documents PDF).
                Route::put('organisation', [SettingsController::class, 'identite']);

                // Compte de l'organisation chez un prestataire de paiement (clés chiffrées, jamais renvoyées).
                Route::get('paiement/connexions', [ConnexionPaiementController::class, 'index']);
                Route::put('paiement/connexions/{prestataire}', [ConnexionPaiementController::class, 'update']);
                Route::post('paiement/connexions/{prestataire}/verifier', [ConnexionPaiementController::class, 'verifier'])->middleware('throttle:paiement');
            });

            // Pourcentage d'avance paramétrable (lecture publique, écriture SUPER_ADMIN).
            Route::get('parametres/part-avance', [SettingsController::class, 'partAvance']);
            // Exercice courant (année fiscale déterminée + mois de début) — lecture publique.
            Route::get('parametres/annee-fiscale', [SettingsController::class, 'anneeFiscale']);
            // Nom de l'application et opérateurs ouverts à la génération — lecture publique.
            Route::get('parametres/application', [SettingsController::class, 'application']);
        });
    });
});
