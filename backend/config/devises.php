<?php

/*
 * Devises admises pour une dépense de mission.
 *
 * `decimales` : précision de la saisie. `symbole` : écriture courante, sinon le code. `lettres` : arrêté des états.
 * `parites` : cours fixé par traité, appliqué sans saisie. Partout ailleurs, la comptabilité tient les cours.
 */
return [
    'XOF' => ['nom' => 'Franc CFA (UEMOA)', 'decimales' => 0, 'symbole' => 'FCFA', 'lettres' => 'FRANCS CFA'],
    'XAF' => ['nom' => 'Franc CFA (CEMAC)', 'decimales' => 0, 'symbole' => 'FCFA', 'lettres' => 'FRANCS CFA'],
    'GNF' => ['nom' => 'Franc guinéen', 'decimales' => 0, 'symbole' => 'GNF', 'lettres' => 'FRANCS GUINÉENS'],
    'EUR' => ['nom' => 'Euro', 'decimales' => 2, 'parites' => ['XOF' => '655.957', 'XAF' => '655.957']],
    'USD' => ['nom' => 'Dollar américain', 'decimales' => 2],
    'GBP' => ['nom' => 'Livre sterling', 'decimales' => 2],
    'CHF' => ['nom' => 'Franc suisse', 'decimales' => 2],
    'CAD' => ['nom' => 'Dollar canadien', 'decimales' => 2],
    'CNY' => ['nom' => 'Yuan', 'decimales' => 2],
    'NGN' => ['nom' => 'Naira', 'decimales' => 2],
    'GHS' => ['nom' => 'Cedi', 'decimales' => 2],
    'CVE' => ['nom' => 'Escudo cap-verdien', 'decimales' => 2],
    'GMD' => ['nom' => 'Dalasi', 'decimales' => 2],
    'SLE' => ['nom' => 'Leone', 'decimales' => 2],
    'LRD' => ['nom' => 'Dollar libérien', 'decimales' => 2],
    'MRU' => ['nom' => 'Ouguiya', 'decimales' => 2],
    'MAD' => ['nom' => 'Dirham marocain', 'decimales' => 2],
    'KES' => ['nom' => 'Shilling kényan', 'decimales' => 2],
    'ETB' => ['nom' => 'Birr', 'decimales' => 2],
    'ZAR' => ['nom' => 'Rand', 'decimales' => 2],
    'AED' => ['nom' => 'Dirham des Émirats', 'decimales' => 2],
];
