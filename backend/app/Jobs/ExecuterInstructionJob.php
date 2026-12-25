<?php

namespace App\Jobs;

use App\Models\InstructionPaiement;
use App\Services\TransmissionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Donne UN ordre de paiement. Un seul essai : une tâche interrompue ne se rejoue pas à l'aveugle,
 * « paiements:suivre » reprend l'instruction là où elle en est.
 */
class ExecuterInstructionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public int $instruction)
    {
        $this->onQueue('paiements');
    }

    public function handle(TransmissionService $service): void
    {
        $service->executer(InstructionPaiement::findOrFail($this->instruction));
    }
}
