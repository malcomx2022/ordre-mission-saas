<?php

namespace App\Jobs;

use App\Support\Sante;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/** Posé chaque minute par le planificateur : exécuté, il prouve que la file d'attente avance. */
class Battement implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function handle(): void
    {
        Sante::battre('file');
    }
}
