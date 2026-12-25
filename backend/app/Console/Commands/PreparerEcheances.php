<?php

namespace App\Console\Commands;

use App\Models\Abonnement;
use App\Services\AbonnementService;
use App\Support\Organisations\Contexte;
use Illuminate\Console\Command;

class PreparerEcheances extends Command
{
    protected $signature = 'abonnements:echeances';

    protected $description = 'Préparer la prochaine échéance des abonnements qui arrivent à leur terme';

    public function handle(AbonnementService $service): int
    {
        $nombre = Contexte::avecPlateformeSeule(fn () => Abonnement::where('statut', '!=', 'RESILIE')->get()->filter(fn (Abonnement $a) => $service->echeance($a) !== null)->count());
        $this->info("{$nombre} échéance(s) préparée(s).");

        return self::SUCCESS;
    }
}
