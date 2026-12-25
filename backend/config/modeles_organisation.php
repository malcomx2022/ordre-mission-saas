<?php

/*
 * Modèles d'organisation : point de départ proposé à la création, que l'organisation
 * adapte ensuite librement (Référentiels, Circuit, Modèles d'ordre).
 *
 * Aucun montant ici : un barème d'exemple pris pour celui de l'organisation paierait
 * des missions au mauvais taux.
 */

$villesBenin = [
    'COTONOU', 'PORTO-NOVO', 'PORTO NOVO', 'PARAKOU', 'BOHICON', 'ABOMEY',
    'ABOMEY-CALAVI', 'CALAVI', 'OUIDAH', 'LOKOSSA', 'NATITINGOU', 'DJOUGOU',
    'KANDI', 'MALANVILLE', 'SAVALOU', 'SAVE', 'DASSA', 'DASSA-ZOUME', 'COME',
    'APLAHOUE', 'POBE', 'SAKETE', 'ALLADA', 'GRAND-POPO', 'TANGUIETA', 'KEROU',
    'NIKKI', 'BEMBEREKE', 'BASSILA', 'COVE',
];

$categoriesSimples = [
    ['code' => 'DIRECTION', 'libelle' => 'Direction'],
    ['code' => 'CADRE', 'libelle' => 'Cadre'],
    ['code' => 'AGENT', 'libelle' => 'Agent'],
];

$typesSimples = [
    ['code' => 'REPAS', 'libelle' => 'Repas seulement', 'portee' => 'TOUTES'],
    ['code' => 'JOURNEE_COMPLETE', 'libelle' => 'Journée complète', 'portee' => 'TOUTES'],
    ['code' => 'NUITEE', 'libelle' => 'Journée avec nuitée', 'portee' => 'TOUTES'],
];

$zonesSimples = [
    ['code' => 'NATIONAL', 'libelle' => 'Territoire national', 'portee' => 'INTERIEUR', 'mots_cles' => $villesBenin],
    ['code' => 'INTERNATIONAL', 'libelle' => 'International', 'portee' => 'EXTERIEUR', 'mots_cles' => []],
];

return [

    'ADMINISTRATION_BJ' => [
        'libelle' => 'Administration béninoise',
        'description' => 'Catégories par indice, quatre zones et grille des repas ou de l’hébergement.',
        'referentiels' => [
            'categories' => [
                ['code' => 'INDICE_SUP_800', 'libelle' => 'Indice ≥ 800', 'libelle_court' => '≥ 800', 'indice_min' => 800, 'salaire_min' => 372000],
                ['code' => 'INDICE_400_799', 'libelle' => 'Indice 400-799', 'libelle_court' => '400-799', 'indice_min' => 400, 'salaire_min' => 186000],
                ['code' => 'INDICE_INF_400', 'libelle' => 'Indice < 400', 'libelle_court' => '< 400', 'indice_min' => 0, 'salaire_min' => 0],
            ],
            'zones' => [
                [
                    'code' => 'INTERIEUR', 'libelle_court' => 'Intérieur (Bénin)',
                    'libelle' => 'Intérieur (Bénin)',
                    'portee' => 'INTERIEUR', 'jumelle' => null,
                    'mots_cles' => [
                        'COTONOU', 'PORTO-NOVO', 'PORTO NOVO', 'PARAKOU', 'BOHICON', 'ABOMEY',
                        'ABOMEY-CALAVI', 'CALAVI', 'OUIDAH', 'LOKOSSA', 'NATITINGOU', 'DJOUGOU',
                        'KANDI', 'MALANVILLE', 'SAVALOU', 'SAVE', 'DASSA', 'DASSA-ZOUME', 'COME',
                        'APLAHOUE', 'POBE', 'SAKETE', 'ALLADA', 'GRAND-POPO', 'TANGUIETA', 'KEROU',
                        'NIKKI', 'BEMBEREKE', 'BASSILA', 'COVE',
                    ],
                ],
                [
                    'code' => 'EXT_ZONE_I', 'libelle_court' => 'Extérieur — Zone I',
                    'libelle' => 'Europe, Amérique, Éthiopie, Japon, Koweït, Abuja, Guinée Équatoriale, Libreville, Angola',
                    'portee' => 'EXTERIEUR', 'jumelle' => null,
                    'mots_cles' => [
                        'FRANCE', 'PARIS', 'BELGIQUE', 'BRUXELLES', 'ALLEMAGNE', 'ESPAGNE',
                        'ROYAUME-UNI', 'ETATS-UNIS', 'CANADA', 'BRESIL', 'ETHIOPIE', 'ADDIS-ABEBA',
                        'JAPON', 'TOKYO', 'KOWEIT', 'ABUJA', 'GUINEE EQUATORIALE', 'MALABO',
                        'GABON', 'LIBREVILLE', 'ANGOLA', 'LUANDA',
                    ],
                ],
                [
                    'code' => 'EXT_ZONE_II', 'libelle_court' => 'Extérieur — Zone II',
                    'libelle' => 'Zone Franc, RDC, Ghana, Nigeria (sauf Abuja, Guinée Éq., Libreville)',
                    'portee' => 'EXTERIEUR', 'jumelle' => 'EXT_ZONE_III',
                    'mots_cles' => [
                        'TOGO', 'LOME', 'COTE D IVOIRE', "COTE D'IVOIRE", 'ABIDJAN', 'SENEGAL',
                        'DAKAR', 'BURKINA FASO', 'OUAGADOUGOU', 'MALI', 'BAMAKO', 'NIGER', 'NIAMEY',
                        'GUINEE', 'CONAKRY', 'CAMEROUN', 'YAOUNDE', 'DOUALA', 'TCHAD',
                        'CENTRAFRIQUE', 'CONGO', 'BRAZZAVILLE', 'RDC', 'KINSHASA', 'GHANA', 'ACCRA',
                        'NIGERIA', 'LAGOS',
                    ],
                ],
                [
                    'code' => 'EXT_ZONE_III', 'libelle_court' => 'Extérieur — Zone III',
                    'libelle' => 'Afrique hors zone franc, Asie, Océanie (sauf Éthiopie, Japon, Koweït, RDC, Ghana, Nigeria, Angola, Qatar)',
                    'portee' => 'EXTERIEUR', 'jumelle' => 'EXT_ZONE_II',
                    'mots_cles' => [
                        'AFRIQUE DU SUD', 'KENYA', 'NAIROBI', 'TANZANIE', 'OUGANDA', 'RWANDA',
                        'MAROC', 'ALGERIE', 'TUNISIE', 'EGYPTE', 'CHINE', 'INDE', 'EMIRATS',
                        'DUBAI', 'TURQUIE', 'AUSTRALIE',
                    ],
                ],
            ],
            'types' => [
                ['code' => 'UN_REPAS', 'libelle' => 'Un repas', 'portee' => 'INTERIEUR'],
                ['code' => 'DEUX_REPAS', 'libelle' => 'Deux repas', 'portee' => 'INTERIEUR'],
                ['code' => 'JOURNEE_COMPLETE', 'libelle' => 'Journée complète', 'portee' => 'TOUTES'],
                ['code' => 'LOGE_NOURRI', 'libelle' => 'Logé + nourri', 'portee' => 'EXTERIEUR'],
                ['code' => 'LOGE_SEUL', 'libelle' => 'Logé seul', 'portee' => 'EXTERIEUR'],
                ['code' => 'NOURRI_SEUL', 'libelle' => 'Nourri seul', 'portee' => 'EXTERIEUR'],
            ],
        ],
        'circuit' => [
            ['libelle' => 'Avis du responsable hiérarchique', 'approbateur' => 'RESPONSABLE'],
            ['libelle' => 'Visa financier', 'approbateur' => 'ROLE', 'role' => 'DAF'],
            ['libelle' => 'Autorisation de la direction', 'approbateur' => 'ROLE', 'role' => 'DG'],
        ],
        'modele_om' => [
            'nom' => 'Ordre de mission administratif',
            'numerotation' => 'OM/{SIGLE}/{ANNEE}/{NUMERO}',
            'mentions' => 'Les autorités civiles et militaires sont priées de faciliter l’accomplissement de la présente mission.',
        ],
    ],

    'PME' => [
        'libelle' => 'PME de terrain',
        'description' => 'Trois catégories, deux zones, accord du responsable puis de la direction au-delà d’un montant.',
        'referentiels' => ['categories' => $categoriesSimples, 'zones' => $zonesSimples, 'types' => $typesSimples],
        'circuit' => [
            ['libelle' => 'Accord du responsable', 'approbateur' => 'RESPONSABLE'],
            ['libelle' => 'Accord de la direction', 'approbateur' => 'ROLE', 'role' => 'DG', 'montant_min' => 100000],
        ],
        'modele_om' => [
            'nom' => 'Ordre de mission',
            'numerotation' => '{SIGLE}-OM-{ANNEE}-{NUMERO}',
            'mentions' => 'Le collaborateur rend compte de sa mission dans les cinq jours suivant son retour.',
        ],
    ],

    'ONG' => [
        'libelle' => 'ONG et projets financés',
        'description' => 'Projet et bailleur sur chaque mission, visa financier dès qu’un projet paie.',
        'referentiels' => ['categories' => $categoriesSimples, 'zones' => $zonesSimples, 'types' => $typesSimples],
        'circuit' => [
            ['libelle' => 'Accord du responsable', 'approbateur' => 'RESPONSABLE'],
            ['libelle' => 'Éligibilité au projet', 'approbateur' => 'ROLE', 'role' => 'DAF', 'sur_projet' => true],
            ['libelle' => 'Accord de la direction (international)', 'approbateur' => 'ROLE', 'role' => 'DG', 'zones' => ['INTERNATIONAL']],
        ],
        'modele_om' => [
            'nom' => 'Ordre de mission projet',
            'numerotation' => 'OM/{SIGLE}/{ANNEE}/{NUMERO}',
            'mentions' => 'Les pièces justificatives sont conservées pour les besoins de l’audit du projet.',
            'champs_obligatoires' => ['projet'],
        ],
    ],

    'BUREAU_ETUDES' => [
        'libelle' => 'Bureau d’études',
        'description' => 'Missions rattachées à une affaire, accord de la direction.',
        'referentiels' => ['categories' => $categoriesSimples, 'zones' => $zonesSimples, 'types' => $typesSimples],
        'circuit' => [
            ['libelle' => 'Accord de la direction', 'approbateur' => 'ROLE', 'role' => 'DG'],
        ],
        'modele_om' => [
            'nom' => 'Ordre de mission',
            'numerotation' => '{SIGLE}/{ANNEE}/{NUMERO}',
            'mentions' => 'Les livrables attendus sont remis avec le compte rendu de mission.',
            'champs_obligatoires' => ['centre_cout'],
        ],
    ],
];
