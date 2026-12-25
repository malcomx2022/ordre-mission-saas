<?php

namespace App\Http\Middleware;

use App\Models\Organisation;
use App\Support\JetonPortail;
use App\Support\Organisations\Contexte;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Portail public des preuves : l'organisation vient du code saisi à l'identification,
 * puis du jeton chiffré. Code inconnu ou organisation suspendue : aucun contexte, donc
 * aucun ordre trouvé, et le même message que pour une référence erronée.
 */
class OrganisationPortail
{
    public function handle(Request $request, Closure $next): Response
    {
        $jeton = JetonPortail::lire($request);
        // Saisi (portail des preuves) ou porté par l'adresse (vérification d'un QR code).
        $code = $request->route('organisation') ?? $request->input('organisation');

        $organisation = Contexte::plateforme(fn () => match (true) {
            $jeton !== null => Organisation::where('actif', true)->find($jeton['organisation']),
            is_string($code) => Organisation::where('actif', true)->where('code', Str::lower(trim($code)))->first(),
            default => null,
        });

        return Contexte::pour($organisation?->id, fn () => $next($request));
    }
}
