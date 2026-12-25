<?php

namespace App\Support;

/**
 * Source de vérité du RBAC : profils, clés de permission et matrice d'attribution.
 *
 * Le SUPER_ADMIN n'apparaît pas dans la matrice : il a accès implicite à TOUT
 * via Gate::before (cf. AuthServiceProvider).
 */
class Permissions
{
    // ── Profils ──
    public const SUPER_ADMIN = 'SUPER_ADMIN';

    public const ADMIN = 'ADMIN';

    public const GESTIONNAIRE_OM = 'GESTIONNAIRE_OM';

    public const AGENT_FINANCIER = 'AGENT_FINANCIER';

    public const DAF = 'DAF';

    public const DG = 'DG';

    public const CONTROLEUR = 'CONTROLEUR';

    public const LECTEUR = 'LECTEUR';

    /** Demande ses missions, tient son carnet et rend son rapport ; ne voit que ses dossiers. */
    public const MISSIONNAIRE = 'MISSIONNAIRE';

    /** Encadre : approuve les demandes et valide les rapports de mission. */
    public const RESPONSABLE = 'RESPONSABLE';

    /**
     * Exploitant de la plateforme : crée et suspend les organisations, tient les
     * sauvegardes. Hors PROFILS : aucune organisation ne peut l'attribuer, et il ne
     * porte aucune permission métier.
     */
    public const EXPLOITANT = 'EXPLOITANT';

    public const PROFILS = [
        self::SUPER_ADMIN,
        self::ADMIN,
        self::GESTIONNAIRE_OM,
        self::AGENT_FINANCIER,
        self::DAF,
        self::DG,
        self::CONTROLEUR,
        self::LECTEUR,
        self::RESPONSABLE,
        self::MISSIONNAIRE,
    ];

    public const LIBELLES = [
        self::SUPER_ADMIN => 'Super administrateur',
        self::ADMIN => 'Administrateur',
        self::GESTIONNAIRE_OM => 'Gestionnaire OM',
        self::AGENT_FINANCIER => 'Agent financier',
        self::DAF => "Directeur de l'Administration et des Finances",
        self::DG => 'Directeur Général',
        self::CONTROLEUR => 'Contrôleur',
        self::LECTEUR => 'Lecteur',
        self::RESPONSABLE => 'Responsable',
        self::MISSIONNAIRE => 'Missionnaire',
        self::EXPLOITANT => 'Exploitant de la plateforme',
    ];

    // ── Clés de permission ──
    public const DASHBOARD_CONSULTER = 'dashboard.consulter';

    public const PERSONNEL_CONSULTER = 'personnel.consulter';

    public const PERSONNEL_GERER = 'personnel.gerer';

    public const OM_CONSULTER = 'om.consulter';

    public const OM_RETRANSCRIRE = 'om.retranscrire';

    public const OM_VALIDER = 'om.valider';

    /**
     * Numérotation manuelle de l'état, selon le registre papier de l'agence.
     * Détenue par les trois acteurs du circuit — exactement le même périmètre
     * qu'auparavant, où la route empruntait om.rejeter faute de clé dédiée.
     */
    public const OM_NUMEROTER = 'om.numeroter';

    /** 1re signature du circuit double : IMPORTE -> VISA_DAF. */
    public const OM_VISER = 'om.viser';

    /** 2e et dernière signature : VISA_DAF -> VALIDE (rend l'OM payable). */
    public const OM_APPROUVER = 'om.approuver';

    /** Rejet d'un OM : partagé par les trois acteurs du circuit. */
    public const OM_REJETER = 'om.rejeter';

    public const PAIEMENTS_CONSULTER = 'paiements.consulter';

    public const PAIEMENTS_GENERER = 'paiements.generer';

    public const PAIEMENTS_CONFIRMER = 'paiements.confirmer';

    /** Transmettre un lot au prestataire de paiement : l'argent part. */
    public const PAIEMENTS_TRANSMETTRE = 'paiements.transmettre';

    /** Ce qui fait sortir l'argent : jamais cumulé avec la validation finale de l'état (om.approuver). */
    public const DECAISSEMENT = [self::PAIEMENTS_GENERER, self::PAIEMENTS_CONFIRMER, self::PAIEMENTS_TRANSMETTRE];

    /** Tenir le plan de comptes et produire l'export comptable. */
    public const COMPTABILITE_EXPORTER = 'comptabilite.exporter';

    /**
     * Vérification des preuves de mission (accepter, refuser, déposer au guichet).
     * Une preuve acceptée conditionne le paiement du reliquat.
     */
    public const PAIEMENTS_PREUVES = 'paiements.preuves';

    public const BAREMES_CONSULTER = 'baremes.consulter';

    public const BAREMES_MODIFIER = 'baremes.modifier';

    public const RAPPORTS_CONSULTER = 'rapports.consulter';

    public const AUDIT_CONSULTER = 'audit.consulter';

    public const UTILISATEURS_GERER = 'utilisateurs.gerer';

    public const SUPERADMINS_GERER = 'superadmins.gerer';

    public const PARAMETRES_GERER = 'parametres.gerer';

    /** Édition de la matrice rôle → permissions (RBAC flexible) : SUPER_ADMIN uniquement. */
    public const ROLES_GERER = 'roles.gerer';

    // ── Mission de bout en bout ──

    /** Demander une mission ou un avenant. Chacun voit ses propres demandes sans autre droit. */
    public const DEMANDES_CREER = 'demandes.creer';

    /** Voir toutes les demandes de l'organisation. */
    public const DEMANDES_CONSULTER = 'demandes.consulter';

    /** Pouvoir être désigné par le circuit : autorise le DÉPLACEMENT, jamais le paiement. */
    public const DEMANDES_APPROUVER = 'demandes.approuver';

    /** Son carnet de mission : itinéraire, ordre, rapport et livrables. Aucun montant. */
    public const CARNET_CONSULTER = 'carnet.consulter';

    /** Valider le TRAVAIL rendu : rapports de mission et livrables. */
    public const COMPTES_RENDUS_VALIDER = 'comptes_rendus.valider';

    // ── Terrain et finance ──

    /** Constater la PRÉSENCE : passages, QR codes, visas d'accueil. N'ouvre aucun paiement. */
    public const PRESENCES_VALIDER = 'presences.valider';

    /** Voir les dépenses, les liquidations et le dossier de chaque mission. */
    public const LIQUIDATIONS_CONSULTER = 'liquidations.consulter';

    /** Vérifier les dépenses et préparer la liquidation. */
    public const DEPENSES_VERIFIER = 'depenses.verifier';

    /** Autoriser un dépassement, valider la liquidation, clore le dossier : jamais ce que l'on a préparé. */
    public const LIQUIDATIONS_VALIDER = 'liquidations.valider';

    public const REFERENTIELS_GERER = 'referentiels.gerer';

    public const CIRCUITS_GERER = 'circuits.gerer';

    public const MODELES_GERER = 'modeles.gerer';

    /** Toutes les clés de permission existantes. */
    /** Réservée à l'EXPLOITANT. Hors TOUTES : même un SUPER_ADMIN d'organisation ne l'a pas. */
    public const PLATEFORME_GERER = 'plateforme.gerer';

    public const TOUTES = [
        self::DASHBOARD_CONSULTER,
        self::PERSONNEL_CONSULTER, self::PERSONNEL_GERER,
        self::OM_CONSULTER, self::OM_RETRANSCRIRE, self::OM_VALIDER,
        self::OM_NUMEROTER, self::OM_VISER, self::OM_APPROUVER, self::OM_REJETER,
        self::PAIEMENTS_CONSULTER, self::PAIEMENTS_GENERER, self::PAIEMENTS_CONFIRMER,
        self::PAIEMENTS_PREUVES, self::PAIEMENTS_TRANSMETTRE, self::COMPTABILITE_EXPORTER,
        self::BAREMES_CONSULTER, self::BAREMES_MODIFIER,
        self::RAPPORTS_CONSULTER,
        self::AUDIT_CONSULTER,
        self::UTILISATEURS_GERER,
        self::SUPERADMINS_GERER,
        self::PARAMETRES_GERER,
        self::ROLES_GERER,
        self::DEMANDES_CREER, self::DEMANDES_CONSULTER, self::DEMANDES_APPROUVER,
        self::CARNET_CONSULTER, self::COMPTES_RENDUS_VALIDER,
        self::REFERENTIELS_GERER, self::CIRCUITS_GERER, self::MODELES_GERER,
        self::PRESENCES_VALIDER, self::LIQUIDATIONS_CONSULTER, self::DEPENSES_VERIFIER, self::LIQUIDATIONS_VALIDER,
    ];

    /**
     * Matrice d'attribution par DÉFAUT, par profil (hors SUPER_ADMIN, qui a tout
     * via Gate::before). superadmins.gerer, parametres.gerer et roles.gerer ne
     * sont attribués à personne : ils restent exclusifs au SUPER_ADMIN.
     *
     * Ceci n'est que le défaut : la matrice EFFECTIVE peut être personnalisée à
     * chaud via PermissionRepository (table role_permissions). Cf. ::pour().
     */
    public const MATRICE = [
        self::ADMIN => [
            self::DASHBOARD_CONSULTER,
            self::PERSONNEL_CONSULTER, self::PERSONNEL_GERER,
            self::OM_CONSULTER,
            self::PAIEMENTS_CONSULTER,
            self::BAREMES_CONSULTER, self::BAREMES_MODIFIER,
            self::RAPPORTS_CONSULTER,
            self::AUDIT_CONSULTER,
            self::UTILISATEURS_GERER,
            self::DEMANDES_CREER, self::DEMANDES_CONSULTER, self::CARNET_CONSULTER,
            self::REFERENTIELS_GERER, self::CIRCUITS_GERER, self::MODELES_GERER,
        ],
        self::GESTIONNAIRE_OM => [
            self::DASHBOARD_CONSULTER,
            self::PERSONNEL_CONSULTER, self::PERSONNEL_GERER,
            self::OM_CONSULTER, self::OM_RETRANSCRIRE,
            self::PAIEMENTS_CONSULTER,
            self::BAREMES_CONSULTER,
            self::RAPPORTS_CONSULTER,
            self::DEMANDES_CREER, self::DEMANDES_CONSULTER, self::CARNET_CONSULTER, self::REFERENTIELS_GERER,
            self::PRESENCES_VALIDER, self::LIQUIDATIONS_CONSULTER,
        ],
        self::AGENT_FINANCIER => [
            self::DASHBOARD_CONSULTER,
            self::PERSONNEL_CONSULTER,
            self::OM_CONSULTER,
            self::PAIEMENTS_CONSULTER, self::PAIEMENTS_GENERER, self::PAIEMENTS_CONFIRMER,
            self::PAIEMENTS_PREUVES, self::PAIEMENTS_TRANSMETTRE, self::COMPTABILITE_EXPORTER,
            self::BAREMES_CONSULTER,
            self::RAPPORTS_CONSULTER,
            self::DEMANDES_CREER, self::DEMANDES_CONSULTER, self::CARNET_CONSULTER,
            self::LIQUIDATIONS_CONSULTER, self::DEPENSES_VERIFIER,
        ],
        self::DAF => [
            self::DASHBOARD_CONSULTER,
            self::PERSONNEL_CONSULTER,
            self::OM_CONSULTER, self::OM_NUMEROTER, self::OM_VISER, self::OM_REJETER,
            self::PAIEMENTS_CONSULTER, self::COMPTABILITE_EXPORTER,
            self::BAREMES_CONSULTER,
            self::RAPPORTS_CONSULTER,
            self::AUDIT_CONSULTER,
            self::DEMANDES_CREER, self::DEMANDES_CONSULTER, self::DEMANDES_APPROUVER, self::CARNET_CONSULTER, self::COMPTES_RENDUS_VALIDER,
            self::PRESENCES_VALIDER, self::LIQUIDATIONS_CONSULTER, self::LIQUIDATIONS_VALIDER,
        ],
        self::DG => [
            self::DASHBOARD_CONSULTER,
            self::PERSONNEL_CONSULTER,
            self::OM_CONSULTER, self::OM_NUMEROTER, self::OM_APPROUVER, self::OM_REJETER,
            self::PAIEMENTS_CONSULTER,
            self::BAREMES_CONSULTER,
            self::RAPPORTS_CONSULTER,
            self::AUDIT_CONSULTER,
            self::DEMANDES_CREER, self::DEMANDES_CONSULTER, self::DEMANDES_APPROUVER, self::CARNET_CONSULTER, self::COMPTES_RENDUS_VALIDER,
            self::PRESENCES_VALIDER, self::LIQUIDATIONS_CONSULTER, self::LIQUIDATIONS_VALIDER,
        ],
        self::CONTROLEUR => [
            self::DASHBOARD_CONSULTER,
            self::PERSONNEL_CONSULTER,
            self::OM_CONSULTER, self::OM_VALIDER, self::OM_NUMEROTER, self::OM_REJETER,
            self::PAIEMENTS_CONSULTER,
            self::BAREMES_CONSULTER,
            self::RAPPORTS_CONSULTER,
            self::AUDIT_CONSULTER,
            self::DEMANDES_CREER, self::DEMANDES_CONSULTER, self::DEMANDES_APPROUVER, self::CARNET_CONSULTER, self::COMPTES_RENDUS_VALIDER,
            self::PRESENCES_VALIDER, self::LIQUIDATIONS_CONSULTER,
        ],
        self::LECTEUR => [
            self::DASHBOARD_CONSULTER,
            self::OM_CONSULTER,
            self::RAPPORTS_CONSULTER,
            self::DEMANDES_CONSULTER,
        ],
        self::RESPONSABLE => [
            self::PERSONNEL_CONSULTER,
            self::DEMANDES_CREER, self::DEMANDES_CONSULTER, self::DEMANDES_APPROUVER,
            self::CARNET_CONSULTER, self::COMPTES_RENDUS_VALIDER,
            self::PRESENCES_VALIDER,
        ],
        self::MISSIONNAIRE => [
            self::DEMANDES_CREER, self::CARNET_CONSULTER,
        ],
    ];

    /**
     * Permissions effectives d'un profil (SUPER_ADMIN -> toutes).
     *
     * Déléguée à PermissionRepository : matrice ÉDITABLE (table role_permissions)
     * en priorité, repli sur config/profils.php puis sur la constante MATRICE.
     * Le repository retombe seul sur la config si sa table n'existe pas encore.
     */
    public static function pour(string $profil): array
    {
        if ($profil === self::SUPER_ADMIN) {
            return self::TOUTES;
        }

        return app(PermissionRepository::class)->pour($profil);
    }
}
