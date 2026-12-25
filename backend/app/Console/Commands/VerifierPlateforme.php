<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Organisations\Contexte;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Contrôle, à lancer à chaque mise en ligne, que PostgreSQL applique réellement le
 * cloisonnement. Un compte superutilisateur ou BYPASSRLS ignore toutes les règles
 * SANS le signaler : l'application semblerait fonctionner normalement.
 */
class VerifierPlateforme extends Command
{
    protected $signature = 'plateforme:verifier {--courriel= : Envoyer aussi un message d’essai à cette adresse}';

    protected $description = 'Vérifier que le cloisonnement des organisations est appliqué par la base';

    public function handle(): int
    {
        $anomalies = self::anomalies();
        if (app()->isProduction()) {
            $anomalies = [...$anomalies, ...self::reglages()];
        }
        if ($adresse = $this->option('courriel')) {
            try {
                Mail::raw('Ce message confirme que la plateforme sait envoyer des e-mails.', fn ($m) => $m->to($adresse)->subject('['.config('app.name').'] Message d’essai'));
                $this->line("Message d’essai remis au serveur d’envoi pour {$adresse} : vérifiez qu’il arrive, hors des indésirables.");
            } catch (\Throwable $e) {
                $anomalies[] = "E-mail d’essai non envoyé : {$e->getMessage()}";
            }
        }
        foreach ($anomalies as $a) {
            $this->error($a);
        }
        if ($anomalies === []) {
            $this->info('Cloisonnement actif : compte sans privilège et règles forcées sur toutes les tables d’organisation.'.(app()->isProduction() ? ' Réglages de production conformes.' : ''));
        }

        return $anomalies === [] ? self::SUCCESS : self::FAILURE;
    }

    /** Réglages commodes en développement, dangereux ou bloquants en production. @return string[] */
    public static function reglages(): array
    {
        $https = fn (string $cle) => str_starts_with((string) config($cle), 'https://');
        $demo = fn () => Contexte::plateforme(fn () => User::where('email', 'like', '%demo.test')->exists());

        return array_keys(array_filter([
            'Les paiements d’essai sont autorisés : ils solderaient des ordres sans verser d’argent. Réglez PAIEMENT_TESTS=false.' => config('paiement.tests_autorises'),
            'APP_DEBUG=true montrerait le détail des erreurs, secrets compris. Réglez APP_DEBUG=false.' => config('app.debug'),
            'APP_URL et FRONTEND_URL doivent commencer par https:// : les liens des e-mails et des QR codes en dépendent.' => ! $https('app.url') || ! $https('app.frontend_url'),
            'Réglez FORCER_HTTPS=true et COOKIE_SECURISE=true.' => ! config('plateforme.forcer_https') || ! config('plateforme.cookie.securise'),
            'Réglez MFA_OBLIGATOIRE=true : signer, payer ou administrer exige la double authentification.' => ! config('plateforme.mfa_obligatoire'),
            'Réglez WORKFLOW_SEPARATION_TACHES=true et WORKFLOW_VALIDATION_PAR_OM=false.' => ! config('workflow.separation_des_taches') || config('workflow.validation_par_om'),
            'MTN_COMPTE doit rester vide : une organisation paierait depuis un compte qui n’est pas le sien.' => filled(config('paiement.mtn.compte')),
            'Aucun compte de sauvegarde : renseignez DB_SAUVEGARDE_USERNAME et DB_SAUVEGARDE_PASSWORD.' => blank(config('database.connections.sauvegarde.username')),
            'Aucun e-mail ne partira (MAIL_MAILER) : ni invitation, ni mot de passe oublié.' => in_array(config('mail.default'), ['log', 'array'], true),
            'QUEUE_CONNECTION=sync : un paiement dépendrait de la page ouverte. Employez « database » et un queue:work.' => config('queue.default') === 'sync',
            'Des comptes de démonstration existent, au mot de passe public : cette base n’est pas une base de production.' => $demo(),
        ]));
    }

    /** @return string[] */
    public static function anomalies(): array
    {
        $anomalies = [];

        $role = DB::selectOne('select rolname, rolsuper, rolbypassrls from pg_roles where rolname = current_user');
        if ($role->rolsuper || $role->rolbypassrls) {
            $anomalies[] = "Le compte « {$role->rolname} » contourne le cloisonnement (superutilisateur ou BYPASSRLS) : utilisez un compte sans privilège.";
        }

        $tables = DB::select(<<<'SQL'
            select c.relname, c.relrowsecurity and c.relforcerowsecurity
                   and exists (select 1 from pg_policy p where p.polrelid = c.oid) as protegee
            from pg_class c
            join pg_namespace n on n.oid = c.relnamespace and n.nspname = current_schema()
            where c.relkind in ('r', 'p')
              and (c.relname = 'organisations'
                   or exists (select 1 from pg_attribute a where a.attrelid = c.oid and a.attname = 'organisation_id' and not a.attisdropped))
        SQL);
        foreach ($tables as $t) {
            if (! $t->protegee) {
                $anomalies[] = "La table « {$t->relname} » n’est pas protégée par une règle de cloisonnement forcée.";
            }
        }

        return $tables === [] ? ['Aucune table d’organisation : lancez les migrations.'] : $anomalies;
    }
}
