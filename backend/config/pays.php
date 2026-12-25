<?php

/*
 * Profils des pays : ce qui distingue un déploiement d'un autre. Un profil décrit un pays, il ne
 * l'ouvre pas : l'exploitant l'ouvre après une validation juridique (Plateforme › Pays).
 *
 * Seuls les pays dont la monnaie n'emploie pas de centimes figurent ici : l'application tient
 * tous les montants en unités entières. Un pays à centimes (Ghana, Nigeria, zone euro) demande
 * d'abord de changer cette règle.
 *
 * Numéros : `regex` contrôle le numéro national tel qu'il se compose dans le pays. `prefixes`
 * n'est rempli que là où le début du numéro désigne l'opérateur ; sinon, la personne choisit
 * l'opérateur et l'application ne le contredit pas. À revoir avec le premier pilote du pays.
 *
 * Opérateurs : `format` nomme le fichier de dépôt validé sur un fichier réel de cet opérateur
 * DANS ce pays ; sans format, l'application produit une liste de paiement neutre.
 */

$xof = ['devise' => 'XOF'];
$op = fn (string $libelle, array $prefixes = [], ?string $format = null) => ['libelle' => $libelle, 'prefixes' => $prefixes, 'format' => $format];

return [

    'BJ' => [
        'nom' => 'Bénin', 'indicatif' => '229', 'fuseau' => 'Africa/Porto-Novo',
        'telephone' => ['regex' => '/^01\d{8}$/', 'exemple' => '0197000000', 'regle' => 'Le téléphone doit comporter 10 chiffres et débuter par 01.'],
        // Tranches indicatives, à ajuster selon l'attribution de l'ARCEP en vigueur.
        'operateurs' => [
            'MTN' => $op('MTN', array_map(fn ($n) => "01{$n}", [...range(50, 59), ...range(90, 99)]), 'MTN'),
            'MOOV' => $op('Moov', array_map(fn ($n) => "01{$n}", [...range(40, 49), ...range(60, 69)]), 'MOOV'),
        ],
        'villes' => [
            'COTONOU', 'PORTO-NOVO', 'PORTO NOVO', 'PARAKOU', 'BOHICON', 'ABOMEY', 'ABOMEY-CALAVI', 'CALAVI', 'OUIDAH', 'LOKOSSA', 'NATITINGOU',
            'DJOUGOU', 'KANDI', 'MALANVILLE', 'SAVALOU', 'SAVE', 'DASSA', 'DASSA-ZOUME', 'COME', 'APLAHOUE', 'POBE', 'SAKETE', 'ALLADA',
            'GRAND-POPO', 'TANGUIETA', 'KEROU', 'NIKKI', 'BEMBEREKE', 'BASSILA', 'COVE',
        ],
    ] + $xof,

    'TG' => [
        'nom' => 'Togo', 'indicatif' => '228', 'fuseau' => 'Africa/Lome',
        'telephone' => ['regex' => '/^[79]\d{7}$/', 'exemple' => '90000000', 'regle' => 'Le téléphone doit comporter 8 chiffres et débuter par 7 ou 9.'],
        'operateurs' => ['YAS' => $op('Yas (Togocom)'), 'MOOV' => $op('Moov')],
        'villes' => ['LOME', 'SOKODE', 'KARA', 'KPALIME', 'ATAKPAME', 'DAPAONG', 'TSEVIE', 'ANEHO', 'BASSAR', 'MANGO', 'NOTSE', 'TCHAMBA', 'NIAMTOUGOU', 'BADOU', 'BAFILO', 'SOTOUBOUA'],
    ] + $xof,

    'CI' => [
        'nom' => 'Côte d’Ivoire', 'indicatif' => '225', 'fuseau' => 'Africa/Abidjan',
        'telephone' => ['regex' => '/^0[157]\d{8}$/', 'exemple' => '0700000000', 'regle' => 'Le téléphone doit comporter 10 chiffres et débuter par 01, 05 ou 07.'],
        // Wave paie sur le numéro de n'importe quel opérateur : aucun préfixe ne le désigne.
        'operateurs' => ['ORANGE' => $op('Orange', ['07']), 'MTN' => $op('MTN', ['05']), 'MOOV' => $op('Moov', ['01']), 'WAVE' => $op('Wave')],
        'villes' => ['ABIDJAN', 'YAMOUSSOUKRO', 'BOUAKE', 'DALOA', 'KORHOGO', 'SAN-PEDRO', 'SAN PEDRO', 'MAN', 'GAGNOA', 'DIVO', 'ABENGOUROU', 'BONDOUKOU', 'ODIENNE', 'GRAND-BASSAM', 'SOUBRE', 'SEGUELA', 'FERKESSEDOUGOU', 'DIMBOKRO', 'AGBOVILLE'],
    ] + $xof,

    'SN' => [
        'nom' => 'Sénégal', 'indicatif' => '221', 'fuseau' => 'Africa/Dakar',
        'telephone' => ['regex' => '/^7\d{8}$/', 'exemple' => '770000000', 'regle' => 'Le téléphone doit comporter 9 chiffres et débuter par 7.'],
        'operateurs' => ['ORANGE' => $op('Orange'), 'WAVE' => $op('Wave'), 'YAS' => $op('Yas (Free)')],
        'villes' => ['DAKAR', 'THIES', 'SAINT-LOUIS', 'SAINT LOUIS', 'KAOLACK', 'ZIGUINCHOR', 'TOUBA', 'MBOUR', 'RUFISQUE', 'TAMBACOUNDA', 'KOLDA', 'LOUGA', 'DIOURBEL', 'FATICK', 'MATAM', 'KEDOUGOU', 'KAFFRINE', 'SEDHIOU'],
    ] + $xof,

    'BF' => [
        'nom' => 'Burkina Faso', 'indicatif' => '226', 'fuseau' => 'Africa/Ouagadougou',
        'telephone' => ['regex' => '/^[0567]\d{7}$/', 'exemple' => '70000000', 'regle' => 'Le téléphone doit comporter 8 chiffres et débuter par 0, 5, 6 ou 7.'],
        'operateurs' => ['ORANGE' => $op('Orange'), 'MOOV' => $op('Moov')],
        'villes' => ['OUAGADOUGOU', 'BOBO-DIOULASSO', 'BOBO DIOULASSO', 'KOUDOUGOU', 'OUAHIGOUYA', 'BANFORA', 'KAYA', 'FADA N’GOURMA', "FADA N'GOURMA", 'DEDOUGOU', 'TENKODOGO', 'KOUPELA', 'GAOUA', 'ZINIARE', 'DORI', 'MANGA'],
    ] + $xof,

    'ML' => [
        'nom' => 'Mali', 'indicatif' => '223', 'fuseau' => 'Africa/Bamako',
        'telephone' => ['regex' => '/^[5-9]\d{7}$/', 'exemple' => '70000000', 'regle' => 'Le téléphone doit comporter 8 chiffres et débuter par un chiffre de 5 à 9.'],
        'operateurs' => ['ORANGE' => $op('Orange'), 'MOOV' => $op('Moov')],
        'villes' => ['BAMAKO', 'SIKASSO', 'SEGOU', 'MOPTI', 'KAYES', 'KOUTIALA', 'KATI', 'GAO', 'TOMBOUCTOU', 'KOULIKORO', 'BOUGOUNI', 'SAN', 'KITA', 'NIONO'],
    ] + $xof,

    'NE' => [
        'nom' => 'Niger', 'indicatif' => '227', 'fuseau' => 'Africa/Niamey',
        'telephone' => ['regex' => '/^[789]\d{7}$/', 'exemple' => '90000000', 'regle' => 'Le téléphone doit comporter 8 chiffres et débuter par 7, 8 ou 9.'],
        'operateurs' => ['AIRTEL' => $op('Airtel'), 'MOOV' => $op('Moov')],
        'villes' => ['NIAMEY', 'ZINDER', 'MARADI', 'AGADEZ', 'TAHOUA', 'DOSSO', 'DIFFA', 'TILLABERI', 'ARLIT', 'BIRNI N’KONNI', "BIRNI N'KONNI", 'GAYA', 'TESSAOUA'],
    ] + $xof,

    'GW' => [
        'nom' => 'Guinée-Bissau', 'indicatif' => '245', 'fuseau' => 'Africa/Bissau',
        'telephone' => ['regex' => '/^9\d{8}$/', 'exemple' => '950000000', 'regle' => 'Le téléphone doit comporter 9 chiffres et débuter par 9.'],
        'operateurs' => ['ORANGE' => $op('Orange'), 'TELECEL' => $op('Telecel')],
        'villes' => ['BISSAU', 'BAFATA', 'GABU', 'BISSORA', 'BOLAMA', 'CACHEU', 'CATIO', 'CANCHUNGO', 'FARIM', 'BUBA', 'MANSOA'],
    ] + $xof,

    'CM' => [
        'nom' => 'Cameroun', 'indicatif' => '237', 'fuseau' => 'Africa/Douala', 'devise' => 'XAF',
        'telephone' => ['regex' => '/^6\d{8}$/', 'exemple' => '670000000', 'regle' => 'Le téléphone doit comporter 9 chiffres et débuter par 6.'],
        'operateurs' => ['MTN' => $op('MTN'), 'ORANGE' => $op('Orange')],
        'villes' => ['YAOUNDE', 'DOUALA', 'GAROUA', 'BAMENDA', 'MAROUA', 'BAFOUSSAM', 'NGAOUNDERE', 'BERTOUA', 'EBOLOWA', 'BUEA', 'LIMBE', 'KRIBI', 'EDEA', 'KUMBA', 'NKONGSAMBA'],
    ],

    'GA' => [
        'nom' => 'Gabon', 'indicatif' => '241', 'fuseau' => 'Africa/Libreville', 'devise' => 'XAF',
        'telephone' => ['regex' => '/^[67]\d{7}$/', 'exemple' => '77000000', 'regle' => 'Le téléphone doit comporter 8 chiffres, sans le 0 initial, et débuter par 6 ou 7.'],
        'operateurs' => ['AIRTEL' => $op('Airtel'), 'MOOV' => $op('Moov')],
        'villes' => ['LIBREVILLE', 'PORT-GENTIL', 'PORT GENTIL', 'FRANCEVILLE', 'OYEM', 'MOANDA', 'MOUILA', 'LAMBARENE', 'TCHIBANGA', 'KOULAMOUTOU', 'MAKOKOU', 'BITAM'],
    ],

    'GN' => [
        'nom' => 'Guinée', 'indicatif' => '224', 'fuseau' => 'Africa/Conakry', 'devise' => 'GNF',
        'telephone' => ['regex' => '/^6\d{8}$/', 'exemple' => '620000000', 'regle' => 'Le téléphone doit comporter 9 chiffres et débuter par 6.'],
        'operateurs' => ['ORANGE' => $op('Orange'), 'MTN' => $op('MTN')],
        'villes' => ['CONAKRY', 'NZEREKORE', 'KANKAN', 'KINDIA', 'LABE', 'BOKE', 'MAMOU', 'FARANAH', 'SIGUIRI', 'KISSIDOUGOU', 'GUECKEDOU', 'COYAH', 'FRIA'],
    ],

];
