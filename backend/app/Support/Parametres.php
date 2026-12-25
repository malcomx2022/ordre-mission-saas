<?php

namespace App\Support;

use App\Models\Organisation;
use App\Support\Organisations\Contexte;
use Carbon\Carbon;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Paramètres de l'ORGANISATION courante, lus depuis organisations.reglages.
 *
 * Mis en cache 60 secondes, sous une clé propre à l'organisation. Les réglages qui
 * s'appliquent avant de connaître l'organisation (tentatives de connexion, HTTPS)
 * relèvent de la plateforme : config/plateforme.php.
 */
class Parametres
{
    private const CLE = 'partAvance';

    private const VALEUR_PAR_DEFAUT = 70;

    /** Bornes raisonnables pour une année d'exercice. */
    private const ANNEE_MIN = 2000;

    private const ANNEE_MAX = 2100;

    /** Pourcentage de l'avance (le reliquat absorbe l'arrondi). */
    public static function partAvance(): int
    {
        return Cache::remember(Contexte::cle('parametres.part_avance'), 60, fn () => self::lire());
    }

    /** Invalidation du cache du pourcentage d'avance après écriture. */
    public static function invalidateCache(): void
    {
        Cache::forget(Contexte::cle('parametres.part_avance'));
    }

    // ── Exercice / année fiscale ──────────────────────────────────────────────

    /**
     * Mois de début de l'exercice (1 = janvier … 12 = décembre).
     * Par défaut janvier : l'exercice = l'année civile.
     */
    public static function moisDebutExercice(): int
    {
        return Cache::remember(Contexte::cle('parametres.mois_debut_exercice'), 60, fn () => self::lireMoisDebut());
    }

    /**
     * Année fiscale « en cours » : la valeur configurée si elle est valide,
     * sinon celle DÉTERMINÉE à partir de la date du jour et du mois de début.
     */
    public static function anneeFiscale(): int
    {
        return Cache::remember(Contexte::cle('parametres.annee_fiscale'), 60, fn () => self::lireAnnee());
    }

    /**
     * Détermine l'année fiscale à laquelle appartient une date, selon le mois
     * de début d'exercice. L'exercice est étiqueté par son année de DÉBUT :
     * un exercice débutant en juillet et couvrant juil. N → juin N+1 vaut « N ».
     */
    public static function anneeFiscalePour(Carbon $date): int
    {
        $debut = self::moisDebutExercice();

        return $date->month >= $debut ? $date->year : $date->year - 1;
    }

    /**
     * Libellé de l'exercice : « 2026 » si l'exercice = année civile,
     * « 2026-2027 » s'il est à cheval sur deux années civiles.
     */
    public static function libelleAnneeFiscale(?int $annee = null): string
    {
        $annee ??= self::anneeFiscale();

        return self::moisDebutExercice() === 1 ? (string) $annee : $annee.'-'.($annee + 1);
    }

    /** Invalidation du cache de l'exercice après écriture. */
    public static function invalidateAnneeFiscale(): void
    {
        Cache::forget(Contexte::cle('parametres.annee_fiscale'));
        Cache::forget(Contexte::cle('parametres.mois_debut_exercice'));
    }

    // ── Réglages d'exploitation (écran Paramètres) ────────────────────────────
    //
    // Un réglage absent de les réglages garde le comportement d'avant son
    // introduction : rien ne change sur une instance qui ne l'a jamais enregistré.

    /** Bornes des réglages numériques : une valeur hors bornes est refusée à l'écriture. */
    public const SESSION_MIN = 5;

    public const SESSION_MAX = 1440;

    /** Nom de l'application : onglet du navigateur et objet des e-mails. */
    public static function nomApplication(): string
    {
        $nom = trim((string) (self::reglages()['appName'] ?? ''));

        return $nom !== '' ? $nom : (string) config('app.name');
    }

    /** L'opérateur est-il ouvert à la génération des fichiers de paiement ? */
    public static function operateurActif(string $operateur): bool
    {
        return (self::reglages()[self::cleOperateur($operateur)] ?? true) !== false;
    }

    /** Réglage d'ouverture d'un opérateur : mtnEnabled, moovEnabled, orangeEnabled… */
    public static function cleOperateur(string $operateur): string
    {
        return strtolower($operateur).'Enabled';
    }

    /** Compte émetteur MTN de l'organisation ; null si aucun n'est réglé. */
    public static function compteMtn(): ?string
    {
        $compte = trim((string) (self::reglages()['mtnCompte'] ?? '')) ?: trim((string) config('paiement.mtn.compte'));

        return $compte !== '' ? $compte : null;
    }

    /**
     * Durée de validité d'une session (jeton Sanctum), en minutes après la
     * connexion ; null si non réglée (SANCTUM_EXPIRATION s'applique).
     */
    public static function dureeSession(): ?int
    {
        $n = self::versEntier(self::reglages()['sessionDuration'] ?? null);

        return $n !== null && $n >= self::SESSION_MIN && $n <= self::SESSION_MAX ? $n : null;
    }

    /** Tracer aussi les connexions ÉCHOUÉES au journal d'audit (les réussies le sont toujours). */
    public static function journaliserConnexions(): bool
    {
        return (self::reglages()['logConnections'] ?? false) === true;
    }

    /** Mode maintenance : l'API répond 503 à tous, sauf au super administrateur. */
    public static function maintenance(): bool
    {
        return (self::reglages()['maintenanceMode'] ?? false) === true;
    }

    /** Une notification de ce type (cloche + e-mail) est-elle émise ? Oui par défaut. */
    public static function notificationActive(string $type): bool
    {
        foreach ((array) (self::reglages()['notifications'] ?? []) as $n) {
            if (is_array($n) && ($n['key'] ?? null) === $type) {
                return ($n['enabled'] ?? true) !== false;
            }
        }

        return true;
    }

    /** Réglages numériques de la présence : clé => [défaut, minimum, maximum, libellé]. */
    public const PRESENCE = [
        'presenceRayon' => [500, 50, 50000, 'Le périmètre autour du lieu prévu (mètres)'],
        'presencePrecision' => [200, 10, 5000, 'L’imprécision admise (mètres)'],
        'presenceConservation' => [90, 1, 3650, 'La conservation des positions (jours)'],
        'presenceValiditeVisa' => [15, 1, 90, 'La validité d’un lien d’accueil (jours)'],
    ];

    /**
     * Présence sur le terrain. La collecte de la POSITION est coupée par défaut : l'organisation
     * qui l'active en a informé ses agents. Sans elle, codes, visas et attestations suffisent.
     *
     * @return array{active:bool, position:bool, depart:bool, rayon:int, precision_max:int, conservation:int, validite_visa:int}
     */
    public static function presence(): array
    {
        $r = self::reglages();
        $n = fn (string $cle) => self::versEntier($r[$cle] ?? null) ?? self::PRESENCE[$cle][0];

        return [
            'active' => ($r['presenceActive'] ?? true) !== false,
            'position' => ($r['presencePosition'] ?? false) === true,
            'depart' => ($r['presenceDepart'] ?? false) === true,
            'rayon' => $n('presenceRayon'), 'precision_max' => $n('presencePrecision'),
            'conservation' => $n('presenceConservation'), 'validite_visa' => $n('presenceValiditeVisa'),
        ];
    }

    public const ARRONDI_SENS = ['PROCHE', 'INFERIEUR', 'SUPERIEUR'];

    public const ARRONDI_PAS = [1, 5, 10, 25, 50, 100];

    /** Arrondi d'un montant converti d'une devise étrangère. @return array{sens:string, pas:int} */
    public static function arrondi(): array
    {
        $r = self::reglages();

        return ['sens' => $r['arrondiSens'] ?? 'PROCHE', 'pas' => $r['arrondiPas'] ?? 1];
    }

    /** Chiffrements proposés par l'écran Messagerie. */
    public const CHIFFREMENTS_SMTP = ['TLS', 'SSL', 'Aucun'];

    /**
     * Serveur SMTP de l'écran Messagerie, au format de config('mail.mailers.smtp') ;
     * null tant qu'aucun serveur n'est renseigné (le transport du .env s'applique).
     * Le mot de passe, chiffré au repos, n'est déchiffré qu'ici, au moment d'envoyer.
     *
     * @return array<string,mixed>|null
     */
    public static function smtp(): ?array
    {
        $r = self::reglages();
        $hote = trim((string) ($r['smtpHost'] ?? ''));
        if ($hote === '') {
            return null;
        }

        $chiffrement = in_array($r['smtpEncryption'] ?? null, self::CHIFFREMENTS_SMTP, true) ? $r['smtpEncryption'] : 'TLS';
        $port = self::versEntier($r['smtpPort'] ?? null);
        $port = $port !== null && $port >= 1 && $port <= 65535 ? $port : ($chiffrement === 'SSL' ? 465 : 587);

        $motDePasse = null;
        if (! empty($r['smtpPassword'])) {
            try {
                $motDePasse = Crypt::decryptString((string) $r['smtpPassword']);
            } catch (DecryptException) {
                // APP_KEY changée depuis l'enregistrement : le secret est à ressaisir.
                Log::warning('Messagerie : mot de passe SMTP indéchiffrable (APP_KEY changée ?), à ressaisir dans Paramètres › Messagerie.');
            }
        }

        $utilisateur = trim((string) ($r['smtpUser'] ?? ''));

        return [
            'transport' => 'smtp',
            'url' => null,
            'host' => $hote,
            'port' => $port,
            'username' => $utilisateur !== '' ? $utilisateur : null,
            'password' => $motDePasse,
            // SSL : TLS implicite (smtps) ; TLS : STARTTLS exigé ; Aucun : en clair, sans STARTTLS.
            'scheme' => $chiffrement === 'SSL' ? 'smtps' : 'smtp',
            'require_tls' => $chiffrement === 'TLS',
            'auto_tls' => $chiffrement !== 'Aucun',
        ];
    }

    /**
     * Expéditeur réglé dans l'écran Messagerie : seules les parties renseignées
     * remplacent MAIL_FROM_ADDRESS / MAIL_FROM_NAME.
     *
     * @return array{address?:string,name?:string}
     */
    public static function expediteur(): array
    {
        $r = self::reglages();
        $adresse = trim((string) ($r['fromAddress'] ?? ''));
        $nom = trim((string) ($r['fromName'] ?? ''));

        return array_filter(['address' => $adresse, 'name' => $nom], fn ($v) => $v !== '');
    }

    /** Invalidation du cache des réglages d'exploitation après écriture. */
    public static function invalidateReglages(): void
    {
        Cache::forget(Contexte::cle('parametres.reglages'));
    }

    /** @return array<string,mixed> */
    private static function reglages(): array
    {
        return Cache::remember(Contexte::cle('parametres.reglages'), 60, fn () => self::charger());
    }

    // ── Lecture disque ────────────────────────────────────────────────────────

    private static function lire(): int
    {
        $valeur = self::charger()[self::CLE] ?? self::VALEUR_PAR_DEFAUT;

        return is_int($valeur) && $valeur >= 0 && $valeur <= 100 ? $valeur : self::VALEUR_PAR_DEFAUT;
    }

    private static function lireMoisDebut(): int
    {
        $valeur = self::charger()['fiscalYearStartMonth'] ?? null;
        $mois = self::versEntier($valeur);

        return $mois !== null && $mois >= 1 && $mois <= 12 ? $mois : 1;
    }

    private static function lireAnnee(): int
    {
        $annee = self::versEntier(self::charger()['fiscalYear'] ?? null);

        if ($annee !== null && $annee >= self::ANNEE_MIN && $annee <= self::ANNEE_MAX) {
            return $annee;
        }

        // Aucune année valide configurée : on la DÉTERMINE depuis la date du jour.
        return self::anneeFiscalePour(Carbon::now());
    }

    /** Réglages bruts de l'organisation courante ([] sans organisation). */
    public static function charger(): array
    {
        $organisation = Contexte::id();

        return $organisation === null ? [] : (Organisation::find($organisation)?->reglages ?? []);
    }

    /**
     * Fusionne des réglages dans ceux de l'organisation et vide leurs caches. Sous
     * verrou : deux écrans enregistrés en même temps ne s'effacent pas l'un l'autre.
     *
     * @param  array<string,mixed>  $reglages
     * @return array<string,mixed>
     */
    public static function enregistrer(array $reglages): array
    {
        $complet = DB::transaction(function () use ($reglages) {
            $organisation = Organisation::whereKey(Contexte::exiger())->lockForUpdate()->firstOrFail();
            $organisation->forceFill(['reglages' => array_merge($organisation->reglages ?? [], $reglages)])->save();

            return $organisation->reglages;
        });

        self::invalidateCache();
        self::invalidateAnneeFiscale();
        self::invalidateReglages();

        return $complet;
    }

    /** Convertit un entier ou une chaîne numérique en int ; null sinon. */
    private static function versEntier(mixed $valeur): ?int
    {
        if (is_int($valeur)) {
            return $valeur;
        }

        return is_string($valeur) && ctype_digit($valeur) ? (int) $valeur : null;
    }
}
