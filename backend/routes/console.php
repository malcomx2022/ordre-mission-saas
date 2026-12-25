<?php

use App\Jobs\Battement;
use App\Support\Sante;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Backup automatique quotidien a 02:00
Schedule::command('db:backup --compress')
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->onOneServer()
    ->appendOutputTo(storage_path('logs/backup.log'));

// Positions de pointage : effacées au terme de la durée fixée par chaque organisation.
Schedule::command('presence:effacer-positions')->dailyAt('03:00')->onOneServer();

// Abonnements : prépare la prochaine période à régler.
Schedule::command('abonnements:echeances')->dailyAt('04:00')->onOneServer();

// Purge des tokens Sanctum expires (hygiene : ils sont deja refuses passe
// SANCTUM_EXPIRATION ; ceci nettoie la table personal_access_tokens).
Schedule::command('sanctum:prune-expired --hours=24')
    ->daily()
    ->onOneServer();

// Paiements confiés à un prestataire : relit ceux qui restent en suspens.
Schedule::command('paiements:suivre')->everyMinute()->withoutOverlapping(10)->onOneServer();

// Signes de vie lus par /up (surveillance extérieure), et anomalies écrites à l'exploitant.
Schedule::call(function () {
    Sante::battre('planificateur');
    Battement::dispatch();
})->name('battement')->everyMinute();
Schedule::command('plateforme:sante --alerter')->everyTenMinutes()->onOneServer();
