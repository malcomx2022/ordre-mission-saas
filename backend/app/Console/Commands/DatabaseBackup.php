<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

class DatabaseBackup extends Command
{
    protected $signature = 'db:backup {--compress : Compresser le fichier avec gzip (si disponible)}';

    protected $description = 'Sauvegarder la base de données';

    public function handle(): int
    {
        $cfg = config('database.connections.sauvegarde');
        if (empty($cfg['username'])) {
            $this->error('DB_SAUVEGARDE_USERNAME absent : la sauvegarde exige un compte dédié (cf. docs/installation.md).');

            return self::FAILURE;
        }

        // Répertoire unique, cohérent avec la route GET /admin/backups.
        $dir = storage_path('app/backups');
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            $this->error("Impossible de créer le répertoire de sauvegarde : {$dir}");

            return self::FAILURE;
        }

        // Nom à la seconde ; deux sauvegardes dans la même seconde (dont la sauvegarde de
        // sécurité de db:restore) ne doivent jamais écraser un fichier existant : suffixe -2, -3…
        $timestamp = now()->format('Y-m-d_His');
        $base = "backup_{$timestamp}";
        for ($n = 2; is_file("{$dir}/{$base}.sql") || is_file("{$dir}/{$base}.sql.gz"); $n++) {
            $base = "backup_{$timestamp}-{$n}";
        }
        $filename = "{$base}.sql";
        $filepath = $dir.DIRECTORY_SEPARATOR.$filename;

        // --clean : la restauration recrée chaque objet. Le mot de passe passe par
        // l'environnement, jamais par la ligne de commande (visible des autres processus).
        $resultat = Process::timeout(1800)->env(['PGPASSWORD' => (string) $cfg['password'], 'PGSSLMODE' => (string) $cfg['sslmode']])->run([
            (string) config('database.dump_binary'),
            '--host='.$cfg['host'], '--port='.$cfg['port'], '--username='.$cfg['username'], '--no-password',
            '--clean', '--if-exists', '--no-privileges', '--schema=public',
            '--file='.$filepath,
            (string) $cfg['database'],
        ]);

        if ($resultat->failed()) {
            $returnCode = $resultat->exitCode();
            $err = trim($resultat->errorOutput());
            @unlink($filepath); // dump vide/partiel
            $message = $err ?: "code {$returnCode} — vérifiez DB_DUMP_BINARY (pg_dump introuvable ?).";
            $this->error('Échec du backup : '.$message);
            Log::error('Database backup failed', ['code' => $returnCode, 'stderr' => $err]);

            return self::FAILURE;
        }

        // Compression best-effort : si gzip est indisponible, on conserve le .sql.
        if ($this->option('compress')) {
            exec('gzip '.escapeshellarg($filepath), $g, $gzipCode);
            if ($gzipCode === 0 && is_file($filepath.'.gz')) {
                $filename .= '.gz';
                $filepath .= '.gz';
            } else {
                $this->warn('gzip indisponible : sauvegarde conservée en .sql non compressé.');
            }
        }

        $size = is_file($filepath) ? $this->formatSize(filesize($filepath)) : '0 B';
        $this->cleanOldBackups($dir, 30);

        $this->info("Backup créé : {$filename} ({$size})");
        Log::info('Database backup created', ['file' => $filename, 'size' => $size]);

        return self::SUCCESS;
    }

    /** Supprime les sauvegardes plus anciennes que la rétention (jours). */
    private function cleanOldBackups(string $dir, int $retentionDays): void
    {
        $cutoff = now()->subDays($retentionDays)->timestamp;
        foreach (glob($dir.DIRECTORY_SEPARATOR.'backup_*.sql*') ?: [] as $file) {
            if (filemtime($file) < $cutoff) {
                @unlink($file);
                $this->line('Ancien backup supprimé : '.basename($file));
            }
        }
    }

    private function formatSize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, 1).' '.$units[$i];
    }
}
