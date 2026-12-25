<?php

namespace App\Providers;

use App\Models\JetonAcces;
use App\Models\User;
use App\Support\Devise;
use App\Support\Mfa;
use App\Support\Organisations\Contexte;
use App\Support\Parametres;
use App\Support\PermissionRepository;
use App\Support\Sante;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;
use Laravel\Telescope\TelescopeServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Schema::defaultStringLength(191);

        // Matrice RBAC éditable : une seule instance (cache mémoire + Redis) par cycle.
        $this->app->singleton(PermissionRepository::class);

        // Telescope (require-dev) : chargé uniquement en local ET s'il est installé.
        // Évite un crash en production où le paquet est absent (composer --no-dev).
        if ($this->app->environment('local') && class_exists(TelescopeServiceProvider::class)) {
            $this->app->register(TelescopeServiceProvider::class);
            $this->app->register(\App\Providers\TelescopeServiceProvider::class);
        }
    }

    public function boot(): void
    {
        // Un identifiant non numérique est une adresse inconnue (404), pas une erreur du serveur.
        Route::patterns(array_fill_keys([
            'agent', 'audit', 'bareme', 'delegation', 'demande', 'document', 'entree', 'etat', 'invitation', 'livrable',
            'lot', 'mission', 'modele', 'notification', 'ordre', 'preuve', 'rapport', 'user', 'versement',
            'depense', 'liquidation', 'pointage', 'qr', 'visa', 'bailleur', 'taux',
        ], '[0-9]{1,18}'));

        // Politique de mot de passe par défaut (application financière) :
        // ≥ 12 caractères, majuscules + minuscules, chiffres et symboles.
        // Utilisée partout via Password::defaults() (création/MAJ/réinitialisation).
        Password::defaults(fn () => Password::min(12)->mixedCase()->numbers()->symbols());

        // Lien de réinitialisation : pointe vers la SPA (route /reinitialiser/{token})
        // et embarque l'email en query — le formulaire de reset les renvoie à l'API.
        ResetPassword::createUrlUsing(function ($notifiable, string $token) {
            $base = rtrim((string) config('app.frontend_url'), '/');

            return $base.'/reinitialiser/'.$token.'?email='.urlencode($notifiable->getEmailForPasswordReset());
        });

        // Symbole de la devise de l'organisation, dans tous ses documents.
        View::composer('pdf.*', fn ($vue) => $vue->with('symbole', Devise::symbole()));

        // Serveur placé derrière un proxy : sans cela, HTTPS et adresse du visiteur sont ceux du proxy.
        if ($proxys = config('plateforme.proxys_de_confiance')) {
            TrustProxies::at($proxys);
        }

        // /up répond en erreur si le planificateur ou la file s'arrête : la surveillance extérieure alerte.
        Event::listen(DiagnosingHealth::class, function () {
            if ($this->app->isProduction() && ($arrets = Sante::arrets()) !== []) {
                throw new RuntimeException(implode(' ', $arrets));
            }
        });

        $this->cloisonner();

        // Durée de session (réglage de l’organisation) : quand elle est réglée, elle remplace
        // SANCTUM_EXPIRATION — un jeton expire N minutes après la connexion, que la durée
        // soit plus courte ou plus longue. Non réglée : la validité calculée par Sanctum.
        Sanctum::authenticateAccessTokensUsing(function ($jeton, bool $valide): bool {
            $user = $jeton->tokenable;
            $duree = $user instanceof User ? Contexte::pourUtilisateur($user, fn () => Parametres::dureeSession()) : null;
            if ($duree === null) {
                return $valide;
            }

            return (! $jeton->expires_at || ! $jeton->expires_at->isPast())
                && $jeton->created_at->gt(now()->subMinutes($duree));
        });

        // Rate limiting global API: 60 req/min par utilisateur
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Connexion, inscription, enrôlement : 5 essais/min par compte (TENTATIVES_CONNEXION). La limite par
        // adresse, contre le balayage de comptes, est plus large : tout un bureau, ou les abonnés d'un
        // opérateur mobile, partagent la même.
        RateLimiter::for('login', function (Request $request) {
            $compte = $request->user()?->id ?? (Str::lower((string) $request->input('email')) ?: hash('sha256', (string) $request->input('jeton')));

            return [
                Limit::perMinute(config('plateforme.tentatives_par_adresse'))->by('login|'.$request->ip()),
                Limit::perMinute(config('plateforme.tentatives_connexion'))->by("login|{$compte}|".$request->ip()),
            ];
        });

        // Second facteur : 5 essais/min et 20/heure PAR COMPTE, quelle que soit l'adresse IP
        // (un code à 6 chiffres ne résiste qu'à condition de borner les essais).
        RateLimiter::for('mfa', function (Request $request) {
            $compte = Contexte::plateforme(fn () => Mfa::compteDuDefi((string) $request->input('defi')))?->id;
            $cle = 'mfa|'.($compte ?? 'inconnu|'.$request->ip());

            return [Limit::perMinute(5)->by($cle.'|minute'), Limit::perHour(20)->by($cle.'|heure')];
        });

        // Rate limiting pour les exports: 10/min (operations lourdes)
        RateLimiter::for('export', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });

        // Portail public des preuves de mission : 10 requêtes/min par IP, contre
        // le balayage des couples référence d'OM / matricule.
        RateLimiter::for('portail', function (Request $request) {
            return Limit::perMinute(10)->by('portail|'.$request->ip());
        });

        // Notifications d'un prestataire : une par paiement, donc par rafales.
        RateLimiter::for('webhook', fn (Request $request) => Limit::perMinute(600)->by('webhook|'.$request->ip()));

        // Rate limiting pour generation paiements: 5/min
        RateLimiter::for('paiement', function (Request $request) {
            return Limit::perMinute(5)->by($request->user()?->id ?: $request->ip());
        });
    }

    /** Le contexte d'organisation suit les jetons, les transactions et les files d'attente. */
    private function cloisonner(): void
    {
        Sanctum::usePersonalAccessTokenModel(JetonAcces::class);

        // Connexion rouverte (worker au long cours) : la nouvelle session PostgreSQL ne
        // connaît pas encore l'organisation.
        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $e) {
            if ($e->connectionName === config('database.default') && (Contexte::id() !== null || Contexte::enModePlateforme())) {
                Contexte::appliquerBase();
            }
        });

        // Un retour arrière annule aussi le set_config fait dans la transaction.
        Event::listen(TransactionRolledBack::class, fn () => Contexte::appliquerBase());

        // Un job s'exécute au nom de l'organisation qui l'a mis en file, fixée avant sa
        // désérialisation (qui relit des modèles) et rendue après, échec compris.
        Queue::createPayloadUsing(fn () => ['organisation_id' => Contexte::id()]);
        $pile = [];
        Event::listen(JobProcessing::class, function (JobProcessing $e) use (&$pile) {
            $pile[] = [Contexte::id(), Contexte::enModePlateforme()];
            Contexte::definir($e->job->payload()['organisation_id'] ?? null);
        });
        $rendre = function () use (&$pile) {
            [$organisation, $plateforme] = array_pop($pile) ?? [null, false];
            Contexte::definir($organisation, $plateforme);
        };
        Event::listen(JobProcessed::class, $rendre);
        Event::listen(JobExceptionOccurred::class, $rendre);
    }
}
