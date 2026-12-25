<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Paramètres des fichiers de paiement Mobile Money
    |--------------------------------------------------------------------------
    */

    // Au-delà de ce nombre de bénéficiaires, la génération bascule en file (job Redis).
    'async_seuil' => (int) env('PAIEMENT_ASYNC_SEUIL', 50),

    'mtn' => [
        // Compte émetteur de l'en-tête HDR du fichier .txt. Propre à chaque organisation
        // (Paramètres › Opérateurs) ; cette valeur ne sert de repli qu'en démonstration.
        // Vide en production : sans compte réglé, la génération MTN est refusée.
        'compte' => env('MTN_COMPTE'),
    ],

    'moov' => [
        // Feuille du classeur .xlsx.
        'sheet' => 'Sheet1',
    ],

    /*
    |--------------------------------------------------------------------------
    | Prestataires de paiement
    |--------------------------------------------------------------------------
    | Chaque organisation branche SON compte (Paramètres › Prestataire de paiement) ; ses clés
    | sont chiffrées en base. Ici : ce que l'exploitant règle pour toute la plateforme.
    */

    // Simulation et bacs à sable : un paiement « de test » solde un ordre sans verser d'argent.
    // Jamais en production.
    'tests_autorises' => (bool) env('PAIEMENT_TESTS', env('APP_ENV') !== 'production'),

    // Devise des abonnements facturés par l'exploitant. Celle d'une organisation vient de son pays.
    'devise' => env('PAIEMENT_DEVISE', 'XOF'),
    // Pays d'origine de la plateforme (ISO 3166, deux lettres) : ouvert d'emblée. Cf. config/pays.php.
    'pays' => env('PAIEMENT_PAYS', 'bj'),

    // Délais du dialogue avec le prestataire, en secondes.
    'delai_connexion' => 5,
    'delai_reponse' => 20,

    // Une instruction dont l'ordre est parti ne s'abandonne pas avant ce délai (minutes).
    'abandon_apres' => 15,

    'prestataires' => [
        'FEDAPAY' => [
            'libelle' => 'FedaPay',
            // Pays => opérateur => mode de dépôt. Seuls les dépôts que la documentation de FedaPay
            // dit pris en charge figurent ici (relevé le 25/12/2026) : encaisser n'est pas verser.
            'operateurs' => [
                'BJ' => ['MTN' => 'mtn_open', 'MOOV' => 'moov'],
                'CI' => ['MTN' => 'mtn_ci'],
                'TG' => ['MOOV' => 'moov_tg', 'YAS' => 'togocel'],
            ],
            // Le bac à sable ne connaît plus les modes des opérateurs : un seul mode, pour tous.
            'mode_essai' => 'momo_test',
            'adresses' => [
                'TEST' => env('FEDAPAY_URL_TEST', 'https://sandbox-api.fedapay.com'),
                'REEL' => 'https://api.fedapay.com',
            ],
        ],
        'SIMULATION' => [
            'libelle' => 'Simulation (aucun argent versé)',
            'operateurs' => '*',
        ],
    ],

];
