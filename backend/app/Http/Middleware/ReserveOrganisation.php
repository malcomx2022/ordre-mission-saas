<?php

namespace App\Http\Middleware;

use App\Support\Organisations\Contexte;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Routes métier : fermées à l'exploitant, qui n'appartient à aucune organisation. */
class ReserveOrganisation
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(Contexte::id() === null, 403, 'Réservé aux comptes d’une organisation.');

        return $next($request);
    }
}
