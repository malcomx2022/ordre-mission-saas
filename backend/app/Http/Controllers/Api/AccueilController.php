<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\VisaAccueil;
use App\Services\PresenceService;
use App\Services\TerrainPdf;
use App\Support\Langue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Page de la personne qui reçoit la mission : un lien, une attestation. Elle ne voit ni les
 * indemnités, ni les autres missions, ni les coordonnées des personnes.
 */
class AccueilController extends Controller
{
    public function __construct(private readonly PresenceService $service) {}

    public function lire(Request $request): JsonResponse
    {
        return $this->success($this->presenter($this->visa($request)));
    }

    public function signer(Request $request): JsonResponse
    {
        $visa = $this->visa($request);
        $premiere = $visa->signe_le === null;
        $data = $request->validate([
            'nom' => [$premiere ? 'required' : 'nullable', 'string', 'max:150'], 'fonction' => [$premiere ? 'required' : 'nullable', 'string', 'max:150'],
            'ordres' => [$premiere ? 'required' : 'nullable', 'array', 'max:200'], 'ordres.*' => 'integer',
            'arrivee' => [$premiere ? 'required' : 'nullable', 'date_format:Y-m-d'], 'depart' => 'nullable|date_format:Y-m-d',
            'observation' => 'nullable|string|max:2000', 'certification' => 'accepted',
        ], ['required' => __('Ce champ est obligatoire.'), 'ordres.required' => __('Indiquez au moins une personne reçue.'), 'certification.accepted' => __('Certifiez l’exactitude de ces informations.')]);
        $this->service->signerVisa($visa, $data);

        return $this->success($this->presenter($this->visa($request)), __('Merci : l’attestation est signée.'));
    }

    public function attestation(Request $request, TerrainPdf $pdf)
    {
        $visa = $this->visa($request);
        abort_if($visa->signe_le === null, 404, __('Cette attestation n’est pas encore signée.'));

        return PresenceController::pdf($pdf->visa($visa, app()->getLocale()), 'attestation-de-passage.pdf');
    }

    private function visa(Request $request): VisaAccueil
    {
        $data = $request->validate(['jeton' => 'required|string|max:100', 'langue' => 'sometimes|'.Langue::regle()]);
        // Les messages et l'attestation suivent la langue choisie par la personne qui reçoit.
        app()->setLocale($data['langue'] ?? 'fr');

        return $this->service->visaParJeton($data['jeton']);
    }

    private function presenter(VisaAccueil $v): array
    {
        return [
            'objet' => $v->mission->objet, 'lieu' => $v->lieu, 'contact' => $v->contact_nom, 'contact_fonction' => $v->contact_fonction,
            'date_arrivee' => ($v->etape?->date_arrivee ?? $v->mission->date_depart)->toDateString(), 'date_depart' => ($v->etape?->date_depart ?? $v->mission->date_retour)->toDateString(),
            'personnes' => $v->mission->ordresActifs->map(fn ($o) => ['id' => $o->id, 'nom' => $o->agent->nom_complet, 'reference' => $o->reference_om])->values(),
            'expire_le' => $v->expire_le->toISOString(), 'close' => $v->mission->close_le !== null,
            'signature' => $v->signe_le ? [
                'nom' => $v->signataire_nom, 'fonction' => $v->signataire_fonction, 'le' => $v->signe_le->toISOString(), 'ordres' => $v->ordres,
                'arrivee' => $v->arrivee->toDateString(), 'depart' => $v->depart?->toDateString(), 'observation' => $v->observation,
            ] : null,
        ];
    }
}
