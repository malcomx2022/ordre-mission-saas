<?php

namespace App\Console\Commands;

use App\Models\Organisation;
use App\Services\PresenceService;
use App\Support\Organisations\Contexte;
use Illuminate\Console\Command;

/** Durée de conservation des positions, propre à chaque organisation (Paramètres › Présence). */
class EffacerPositions extends Command
{
    protected $signature = 'presence:effacer-positions';

    protected $description = 'Effacer les positions de pointage arrivées au terme de leur conservation';

    public function handle(PresenceService $service): int
    {
        foreach (Contexte::plateforme(fn () => Organisation::pluck('id')) as $organisation) {
            $nombre = Contexte::pour($organisation, fn () => $service->effacerPositions());
            if ($nombre > 0) {
                $this->info("Organisation {$organisation} : {$nombre} position(s) effacée(s).");
            }
        }

        return self::SUCCESS;
    }
}
