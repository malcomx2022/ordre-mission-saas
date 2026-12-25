<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Ce qui s'arrête sans que personne ne le voie : planificateur, file d'attente (elle porte les
 * paiements), sauvegardes, disque. Aucune donnée d'organisation n'est lue.
 */
final class Sante
{
    /** Silence toléré, en minutes. La file attend derrière un gros lot : elle a plus de marge. */
    private const SILENCE = ['planificateur' => 5, 'file' => 15];

    private const SAUVEGARDE_HEURES = 26;

    private const DISQUE_LIBRE = 0.10;

    public static function battre(string $organe): void
    {
        Cache::put("sante:{$organe}", now()->timestamp, now()->addDays(30));
    }

    /** @return array<string,string> arrêts qui rendent le service inutilisable ou bloquent les paiements */
    public static function arrets(): array
    {
        DB::select('select 1');
        $arrets = [];
        foreach (self::SILENCE as $organe => $minutes) {
            $vu = Cache::get("sante:{$organe}");
            if ($vu === null || $vu < now()->subMinutes($minutes)->timestamp) {
                $nom = $organe === 'file' ? 'La file d’attente' : 'Le planificateur';
                $arrets[$organe] = "{$nom} ne répond plus".($vu === null ? '.' : ' depuis le '.now()->setTimestamp($vu)->format('d/m/Y H:i').'.');
            }
        }

        return $arrets;
    }

    /** @return array<string,string> */
    public static function anomalies(): array
    {
        $anomalies = self::arrets();

        $fichiers = glob(storage_path('app/backups/backup_*.sql*')) ?: [];
        $derniere = $fichiers === [] ? null : max(array_map('filemtime', $fichiers));
        if ($derniere === null || $derniere < now()->subHours(self::SAUVEGARDE_HEURES)->timestamp) {
            $anomalies['sauvegarde'] = $derniere === null ? 'Aucune sauvegarde n’existe.' : 'La dernière sauvegarde date du '.now()->setTimestamp($derniere)->format('d/m/Y H:i').'.';
        }
        if (($echecs = DB::table('failed_jobs')->where('failed_at', '>', now()->subDay())->count()) > 0) {
            $anomalies['echecs'] = "{$echecs} tâche(s) en échec depuis 24 heures : php artisan queue:failed.";
        }
        $total = disk_total_space(storage_path());
        if ($total && disk_free_space(storage_path()) / $total < self::DISQUE_LIBRE) {
            $anomalies['disque'] = 'Il reste moins de 10 % d’espace disque.';
        }

        return $anomalies;
    }
}
