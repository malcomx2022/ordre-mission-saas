<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DocumentEmis;
use App\Models\Organisation;
use App\Services\DocumentService;
use App\Support\Organisations\Contexte;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Ordres de mission émis : PDF pour les personnes concernées, vérification publique par le QR code. */
class DocumentController extends Controller
{
    public function __construct(private readonly DocumentService $service) {}

    public function pdf(Request $request, DocumentEmis $document)
    {
        $user = $request->user();
        $ordre = $document->ordreMission;
        abort_unless($user->hasPermission(Permissions::OM_CONSULTER) || $user->hasPermission(Permissions::DEMANDES_CONSULTER)
            || ($user->agent_id !== null && $ordre->agent_id === $user->agent_id)
            || $ordre->mission->demandes()->where('demandeur_id', $user->id)->exists(), 404);

        return response($this->service->pdf($document), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.Str::slug($ordre->reference_om)."-v{$document->version}.pdf\"",
        ]);
    }

    /**
     * Vérification PUBLIQUE : l'organisme, la référence, la période et la validité, rien d'autre.
     * Ni nom, ni destination, ni montant : le papier que l'on contrôle les porte déjà.
     */
    public function verifier(string $organisation, string $code): JsonResponse
    {
        $document = Contexte::id() === null ? null : DocumentEmis::with('ordreMission.mission')->where('code', Str::upper($code))->first();
        abort_if($document === null, 404, 'Aucun ordre de mission ne correspond à ce code.');

        $mission = $document->donnees['mission'];

        return $this->success([
            'organisation' => Organisation::findOrFail(Contexte::exiger())->nom,
            'reference' => $document->donnees['reference'],
            'version' => $document->version,
            'etat' => match (true) {
                ! $this->service->intact($document) => 'NON_CONFORME',
                $document->statut === 'REMPLACE' => 'REMPLACE',
                $document->statut === 'REVOQUE' => 'REVOQUE',
                $document->ordreMission->mission->date_retour->lt(today()) => 'TERMINE',
                default => 'VALIDE',
            },
            'du' => $mission['du'],
            'au' => $mission['au'],
            'emis_le' => $document->donnees['emis_le'],
            'retire_le' => $document->retire_le?->format('d/m/Y'),
        ]);
    }
}
