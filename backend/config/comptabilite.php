<?php

/*
 * Valeurs PROPOSÉES à l'ouverture de l'écran Comptabilité (plan SYSCOHADA). Elles ne servent à
 * aucun export tant que l'organisation ne les a pas vérifiées et enregistrées.
 */
return [
    // Un compte de trésorerie par opérateur du pays : compte_mtn, compte_orange…
    'compte_operateur' => '552',

    'propose' => [
        'journal_paiement' => 'MM',
        'journal_operations' => 'OD',
        'compte_personnel' => '421',
        'compte_indemnites' => '6384',
        'compte_frais' => '6384',
        'compte_retenue' => '422',
    ],
];
