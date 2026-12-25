<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Organisations\Contexte;
use App\Support\Permissions;
use App\Support\Sante;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/** Arrêts et oublis de la plateforme. Avec --alerter, écrit à l'exploitant, une fois par jour et par anomalie. */
class ControlerSante extends Command
{
    protected $signature = 'plateforme:sante {--alerter : Prévenir l’exploitant par e-mail}';

    protected $description = 'Contrôler planificateur, file d’attente, sauvegardes et espace disque';

    public function handle(): int
    {
        $anomalies = Sante::anomalies();
        foreach ($anomalies as $a) {
            $this->error($a);
        }
        if ($anomalies === []) {
            $this->info('Plateforme en ordre.');
        }
        if ($this->option('alerter')) {
            $this->alerter(array_filter($anomalies, fn (string $cle) => ! Cache::has("sante:alerte:{$cle}"), ARRAY_FILTER_USE_KEY));
        }

        return $anomalies === [] ? self::SUCCESS : self::FAILURE;
    }

    /** @param  array<string,string>  $nouvelles */
    private function alerter(array $nouvelles): void
    {
        if ($nouvelles === []) {
            return;
        }
        $adresses = Contexte::avecPlateformeSeule(fn () => User::where('role', Permissions::EXPLOITANT)->where('actif', true)->pluck('email')->all());
        try {
            Mail::raw("À vérifier sur le serveur :\n\n- ".implode("\n- ", $nouvelles)."\n\n".config('app.url'),
                fn ($m) => $m->to($adresses)->subject('['.config('app.name').'] Anomalie de la plateforme'));
        } catch (\Throwable $e) {
            report($e);      // non envoyée : elle repartira au prochain contrôle

            return;
        }
        foreach (array_keys($nouvelles) as $cle) {
            Cache::put("sante:alerte:{$cle}", true, now()->addDay());
        }
    }
}
