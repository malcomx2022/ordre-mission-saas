<?php

/*
 * Réglages de la PLATEFORME, fixés par l'exploitant. Ils s'appliquent avant que
 * l'organisation ne soit connue (connexion, transport) : ils ne peuvent donc pas
 * dépendre des paramètres d'une organisation.
 */
return [
    // Refuser l'API en HTTP : à activer dès que le certificat est en place.
    'forcer_https' => (bool) env('FORCER_HTTPS', false),

    // Tentatives de connexion par minute (par IP, et par e-mail × IP).
    'tentatives_connexion' => (int) env('TENTATIVES_CONNEXION', 5),

    // Une organisation peut-elle s'inscrire seule ? Sinon, seul l'exploitant en crée.
    'inscription_ouverte' => (bool) env('INSCRIPTION_OUVERTE', true),

    // Double authentification exigée des profils sensibles (cf. App\Support\Mfa).
    'mfa_obligatoire' => (bool) env('MFA_OBLIGATOIRE', true),

    // Cookie HttpOnly qui porte la session de l'interface.
    'cookie' => [
        'nom' => env('COOKIE_SESSION', 'om_session'),
        'domaine' => env('COOKIE_DOMAINE'),
        'securise' => (bool) env('COOKIE_SECURISE', env('APP_ENV') === 'production'),
    ],

    // Compte de l'exploitant créé à l'installation (`plateforme:installer`).
    'exploitant' => [
        'name' => env('EXPLOITANT_NAME', 'Exploitant de la plateforme'),
        'email' => env('EXPLOITANT_EMAIL'),
        'password' => env('EXPLOITANT_PASSWORD'),
    ],

    // Un serveur SMTP réglé par une organisation ne peut pas viser le réseau interne.
    'smtp_interne_autorise' => (bool) env('SMTP_INTERNE_AUTORISE', false),

    // Abonnements : préavis de la prochaine échéance et tolérance après la dernière période réglée.
    'abonnement' => [
        'preavis_jours' => (int) env('ABONNEMENT_PREAVIS_JOURS', 15),
        'grace_jours' => (int) env('ABONNEMENT_GRACE_JOURS', 15),
    ],
];
