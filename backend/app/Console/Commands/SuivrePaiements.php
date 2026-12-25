<?php

namespace App\Console\Commands;

use App\Models\Organisation;
use App\Services\TransmissionService;
use App\Support\Organisations\Contexte;
use Illuminate\Console\Command;
use Throwable;

/** Filet du suivi : une notification perdue ou une tâche interrompue n'arrête pas un paiement en suspens. */
class SuivrePaiements extends Command
{
    protected $signature = 'paiements:suivre';

    protected $description = 'Relire chez le prestataire les paiements en suspens et reprendre les échanges interrompus';

    public function handle(TransmissionService $service): int
    {
        $echec = false;
        // Organisations suspendues comprises : un paiement parti se suit jusqu'au bout.
        foreach (Contexte::plateforme(fn () => Organisation::pluck('id')) as $organisation) {
            try {
                $nombre = Contexte::pour($organisation, fn () => $service->reprendre());
                if ($nombre > 0) {
                    $this->info("Organisation {$organisation} : {$nombre} paiement(s) relu(s).");
                }
            } catch (Throwable $e) {
                // L'incident d'une organisation ne prive pas les autres du suivi.
                report($e);
                $echec = true;
            }
        }

        return $echec ? self::FAILURE : self::SUCCESS;
    }
}
