<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

/**
 * Restaure la base depuis une sauvegarde de storage/app/backups (.sql / .sql.gz).
 *
 * Une sauvegarde de sécurité de l'état COURANT est prise juste avant : une
 * restauration malencontreuse se défait donc en restaurant ce fichier.
 */
class DatabaseRestore extends Command
{
    protected $signature = 'db:restore {fichier : Nom du fichier dans storage/app/backups}
                            {--force : Ne pas demander de confirmation}
                            {--sans-sauvegarde : Ne pas sauvegarder l\'état courant avant (déconseillé)}';

    protected $description = 'Restaurer la base de données depuis une sauvegarde';

    public function handle(): int
    {
        $fichier = basename((string) $this->argument('fichier'));
        $chemin = storage_path('app/backups').DIRECTORY_SEPARATOR.$fichier;

        if (! (str_ends_with($fichier, '.sql') || str_ends_with($fichier, '.sql.gz')) || ! is_file($chemin)) {
            $this->error("Sauvegarde introuvable : {$fichier}");

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Écraser la base avec {$fichier} ?")) {
            return self::FAILURE;
        }

        if (! $this->option('sans-sauvegarde')) {
            if (Artisan::call('db:backup', ['--compress' => true]) !== 0) {
                $this->error('Sauvegarde de sécurité impossible : restauration annulée. '.trim(Artisan::output()));

                return self::FAILURE;
            }
            $this->info(trim(Artisan::output()));
        }

        $cfg = config('database.connections.sauvegarde');

        $source = $this->preparer($chemin);
        if ($source === null) {
            $this->error("Archive illisible : {$fichier}");

            return self::FAILURE;
        }

        // Une seule transaction : une restauration interrompue laisse la base intacte.
        $resultat = Process::timeout(1800)->env(['PGPASSWORD' => (string) $cfg['password'], 'PGSSLMODE' => (string) $cfg['sslmode']])->run([
            (string) config('database.restore_binary'),
            '--host='.$cfg['host'], '--port='.$cfg['port'], '--username='.$cfg['username'], '--no-password',
            '--no-psqlrc', '--quiet', '--single-transaction', '--set=ON_ERROR_STOP=1',
            '--file='.$source,
            (string) $cfg['database'],
        ]);
        @unlink($source);
        $code = $resultat->exitCode();
        $erreur = trim($resultat->errorOutput());

        if ($code !== 0) {
            $this->error('Échec de la restauration : '.($erreur ?: "code {$code} — vérifiez DB_RESTORE_BINARY (psql introuvable ?)."));
            Log::error('Database restore failed', ['file' => $fichier, 'code' => $code, 'stderr' => $erreur]);

            return self::FAILURE;
        }

        // Matrice des permissions et réglages de chaque organisation sont en cache :
        // sans purge, les droits d'avant la restauration resteraient en vigueur.
        Cache::flush();

        $this->info("Base restaurée depuis {$fichier}.");
        Log::warning('Database restored', ['file' => $fichier]);

        return self::SUCCESS;
    }

    /**
     * Copie la sauvegarde, compressée ou non, dans un fichier temporaire ; null si illisible.
     *
     * pg_dump 17 et plus écrit en tête un réglage que PostgreSQL 16 refuse, ce qui rendrait
     * la sauvegarde inutilisable. Sa valeur est celle par défaut : la ligne est retirée.
     */
    private function preparer(string $chemin): ?string
    {
        $entree = @gzopen($chemin, 'rb');
        $temp = tempnam(sys_get_temp_dir(), 'om_restore_');
        $sortie = $temp !== false ? fopen($temp, 'wb') : false;

        if ($entree === false || $sortie === false) {
            return null;
        }

        for ($ligne = 0; $ligne < 40 && ($entete = gzgets($entree)) !== false; $ligne++) {
            if (trim($entete) !== 'SET transaction_timeout = 0;') {
                fwrite($sortie, $entete);
            }
        }

        while (! gzeof($entree)) {
            $bloc = gzread($entree, 1 << 20);
            if ($bloc === false) {
                gzclose($entree);
                fclose($sortie);
                @unlink($temp);

                return null;
            }
            fwrite($sortie, $bloc);
        }

        gzclose($entree);
        fclose($sortie);

        return $temp;
    }
}
