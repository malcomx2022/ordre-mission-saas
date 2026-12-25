<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Téléphonie mobile (Bénin)
    |--------------------------------------------------------------------------
    | Numérotation nationale à 10 chiffres, débutant par « 01 ».
    | La cohérence numéro ↔ opérateur s'appuie sur les deux chiffres
    | suivant « 01 » (positions 3 et 4 du numéro).
    |
    | ⚠️ Tranches indicatives — ajustables selon l'attribution ARCEP
    |    en vigueur, sans modifier le code applicatif.
    */

    'telephone' => [
        // 10 chiffres : « 01 » + 8 chiffres.
        'regex' => '/^01\d{8}$/',
        'longueur' => 10,
    ],

    'operateurs' => [
        'MTN' => ['50', '51', '52', '53', '54', '55', '56', '57', '58', '59',
            '90', '91', '92', '93', '94', '95', '96', '97', '98', '99'],
        'MOOV' => ['40', '41', '42', '43', '44', '45', '46', '47', '48', '49',
            '60', '61', '62', '63', '64', '65', '66', '67', '68', '69'],
    ],

];
