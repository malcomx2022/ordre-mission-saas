<?php

namespace App\Jobs;

use App\Models\InstructionPaiement;
use App\Services\TransmissionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Relit chez le prestataire l'état d'une instruction déjà transmise. Ne paie jamais.
 */
class SuivreInstructionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public int $instruction)
    {
        $this->onQueue('paiements');
    }

    public function handle(TransmissionService $service): void
    {
        $service->suivre(InstructionPaiement::findOrFail($this->instruction));
    }
}
