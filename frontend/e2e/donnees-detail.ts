/*
 * Réponses de l'API RÉELLE (données de démonstration : scénario docs/SCENARIO-DEMO.md, avenant §7)
 * pour les écrans détail du garde-fou responsive. Relevées le 21/12/2026 sur `php artisan serve`
 * après `scripts/recette/rejeu-scenario.cjs` : un OM amendé en trop-perçu (versements, amendements)
 * avec son journal d'audit, et l'état d'une mission signé par les trois signataires (codes de vérification).
 */

export const ORDRE_AMENDE = {
  "data": {
    "id": 17,
    "reference_om": "0055000170",
    "mission_id": 7,
    "mission": {
      "id": 7,
      "objet": "Avenant — mission d'illustration",
      "destination": "BOHICON",
      "zone_code": "INTERIEUR",
      "date_depart": "2026-06-01",
      "date_retour": "2026-06-06",
      "imputation_budgetaire": null,
      "prise_en_charge_tiers": false,
      "observations": null,
      "etat_paiement": {
        "id": 3,
        "tranche": "AVANCE",
        "statut": "VALIDE",
        "numero": "EP-2026-0601-A",
        "valide": true
      },
      "created_at": "2026-12-21T11:05:03.000000Z",
      "updated_at": "2026-12-21T11:05:03.000000Z"
    },
    "agent_id": 9,
    "agent": {
      "id": 9,
      "nom": "TESTA",
      "prenoms": "Sabirou",
      "nom_complet": "TESTA Sabirou",
      "matricule": "DEMO-0167",
      "ifu": null,
      "grade": null,
      "indice": 850,
      "salaire_brut": null,
      "categorie": "INDICE_SUP_800",
      "telephone": "0197000877",
      "operateur": "MTN",
      "actif": true,
      "created_at": "2026-12-21T11:02:56.000000Z",
      "updated_at": "2026-12-21T11:02:56.000000Z"
    },
    "role": "PARTICIPANT",
    "categorie": "INDICE_SUP_800",
    "zone_code": "INTERIEUR",
    "type_prise_en_charge": "JOURNEE_COMPLETE",
    "nb_jours": 3,
    "lignes_per_diem": [
      {
        "type": "JOURNEE_COMPLETE",
        "taux": 45000,
        "nb_jours": 3,
        "montant": 135000
      }
    ],
    "montant_transport": 0,
    "montant_total": 135000,
    "avance": 189000,
    "avance_engagee": 189000,
    "reliquat": -54000,
    "statut": "SOLDE",
    "conducteur_a_bord": null,
    "reference_autorisation": null,
    "moyen_transport": null,
    "commentaire_rejet": null,
    "versements": [
      {
        "id": 33,
        "ordre_mission_id": 17,
        "lot_id": 17,
        "type": "AVANCE",
        "montant": 189000,
        "operateur": "MTN",
        "telephone": "0197000877",
        "statut": "CONFIRME",
        "date_paiement": "2026-12-21T11:06:05.000000Z"
      },
      {
        "id": 34,
        "ordre_mission_id": 17,
        "lot_id": null,
        "type": "RELIQUAT",
        "montant": -54000,
        "operateur": "MTN",
        "telephone": "0197000877",
        "statut": "RECOUVRE",
        "date_paiement": "2026-12-21T11:06:06.000000Z"
      }
    ],
    "amendements": [
      {
        "id": 2,
        "nb_jours_avant": 8,
        "nb_jours_apres": 3,
        "montant_total_avant": 360000,
        "montant_total_apres": 135000,
        "delta_montant": -225000,
        "motif": "Mission écourtée à trois jours (avenant n° 2)",
        "amende_par_nom": "Marie DOSSOU",
        "amende_le": "2026-12-21T11:06:05.000000Z"
      },
      {
        "id": 1,
        "nb_jours_avant": 6,
        "nb_jours_apres": 8,
        "montant_total_avant": 270000,
        "montant_total_apres": 360000,
        "delta_montant": 90000,
        "motif": "Mission prolongée de deux jours (avenant n° 1)",
        "amende_par_nom": "Marie DOSSOU",
        "amende_le": "2026-12-21T11:06:05.000000Z"
      }
    ],
    "verification": null,
    "visa_daf": null,
    "validation_dg": null,
    "created_at": "2026-12-21T11:05:03.000000Z",
    "updated_at": "2026-12-21T11:06:06.000000Z"
  }
}

export const PREUVES_ORDRE_AMENDE = {
  "data": {
    "reliquat_a_justifier": false,
    "justifie": false,
    "preuves": []
  }
}

export const ETATS_MISSION_SIGNEE = {
  "data": {
    "avance": {
      "id": 3,
      "mission_id": 7,
      "tranche": "AVANCE",
      "mission": null,
      "numero": "EP-2026-0601-A",
      "statut": "VALIDE",
      "nb_beneficiaires": 1,
      "montant_total": 189000,
      "montant_avance": 189000,
      "montant_reliquat": 0,
      "montant_total_lettres": "Cent quatre-vingt-neuf mille (189 000) FRANCS CFA",
      "part_avance": null,
      "controle": {
        "nom": "Paul KOTIN",
        "fonction": "Contrôleur de gestion",
        "date": "2026-12-21T11:05:03.000000Z",
        "code": "AC5C-7749-06DE"
      },
      "visa_daf": {
        "nom": "Firmin D. KPONTON",
        "fonction": "Directeur de l'Administration et des Finances",
        "date": "2026-12-21T11:05:04.000000Z",
        "code": "771C-6044-7890"
      },
      "validation_dg": {
        "nom": "Armel ZANNOU",
        "fonction": "Directeur Général",
        "date": "2026-12-21T11:05:04.000000Z",
        "code": "4561-C7CE-9011"
      },
      "commentaire_rejet": null,
      "prochaine_etape": null,
      "paiement_ouvert": true
    },
    "reliquat": {
      "id": 4,
      "mission_id": 7,
      "tranche": "RELIQUAT",
      "mission": null,
      "numero": null,
      "statut": "BROUILLON",
      "nb_beneficiaires": 1,
      "montant_total": 0,
      "montant_avance": 0,
      "montant_reliquat": 0,
      "montant_total_lettres": "Zéro (0) FRANCS CFA",
      "part_avance": null,
      "controle": null,
      "visa_daf": null,
      "validation_dg": null,
      "commentaire_rejet": null,
      "prochaine_etape": "CONTROLE",
      "paiement_ouvert": false,
      "pieces": [],
      "exclus": []
    }
  }
}

export const HISTORIQUE_ORDRE_AMENDE = {
  "data": [
    {
      "id": 100,
      "user_id": 3,
      "action": "AMEND_OM",
      "entite": "ordre_mission",
      "entite_id": 17,
      "donnees": {
        "reference_om": "0055000170",
        "nb_jours": 8,
        "montant_total": 360000,
        "delta": 90000,
        "reliquat": 171000,
        "motif": "Mission prolongée de deux jours (avenant n° 1)"
      },
      "ip_address": "127.0.0.1",
      "created_at": "2026-12-21T11:06:05.000000Z",
      "user": {
        "id": 3,
        "name": "Marie DOSSOU",
        "email": "gestion@demo.test",
        "email_verified_at": null,
        "role": "GESTIONNAIRE_OM",
        "telephone": null,
        "actif": true,
        "derniere_connexion": "2026-12-21T11:06:11.000000Z",
        "cree_par": null,
        "created_at": "2026-12-21T11:01:43.000000Z",
        "updated_at": "2026-12-21T11:06:11.000000Z",
        "must_change_password": false,
        "fonction": null,
        "signature_path": null,
        "agent_id": null
      }
    },
    {
      "id": 101,
      "user_id": 3,
      "action": "AMEND_OM",
      "entite": "ordre_mission",
      "entite_id": 17,
      "donnees": {
        "reference_om": "0055000170",
        "nb_jours": 3,
        "montant_total": 135000,
        "delta": -225000,
        "reliquat": -54000,
        "motif": "Mission écourtée à trois jours (avenant n° 2)"
      },
      "ip_address": "127.0.0.1",
      "created_at": "2026-12-21T11:06:05.000000Z",
      "user": {
        "id": 3,
        "name": "Marie DOSSOU",
        "email": "gestion@demo.test",
        "email_verified_at": null,
        "role": "GESTIONNAIRE_OM",
        "telephone": null,
        "actif": true,
        "derniere_connexion": "2026-12-21T11:06:11.000000Z",
        "cree_par": null,
        "created_at": "2026-12-21T11:01:43.000000Z",
        "updated_at": "2026-12-21T11:06:11.000000Z",
        "must_change_password": false,
        "fonction": null,
        "signature_path": null,
        "agent_id": null
      }
    },
    {
      "id": 92,
      "user_id": 3,
      "action": "IMPORT_OM",
      "entite": "ordre_mission",
      "entite_id": 17,
      "donnees": {
        "reference_om": "0055000170",
        "agent": "TESTA Sabirou",
        "role": "PARTICIPANT",
        "montant_total": 270000
      },
      "ip_address": "127.0.0.1",
      "created_at": "2026-12-21T11:05:03.000000Z",
      "user": {
        "id": 3,
        "name": "Marie DOSSOU",
        "email": "gestion@demo.test",
        "email_verified_at": null,
        "role": "GESTIONNAIRE_OM",
        "telephone": null,
        "actif": true,
        "derniere_connexion": "2026-12-21T11:06:11.000000Z",
        "cree_par": null,
        "created_at": "2026-12-21T11:01:43.000000Z",
        "updated_at": "2026-12-21T11:06:11.000000Z",
        "must_change_password": false,
        "fonction": null,
        "signature_path": null,
        "agent_id": null
      }
    }
  ]
}
