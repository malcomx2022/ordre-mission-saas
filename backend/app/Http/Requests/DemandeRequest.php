<?php

namespace App\Http\Requests;

use App\Models\Bareme;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Saisie d'une demande. Un brouillon peut être incomplet : la soumission contrôle le dossier. */
class DemandeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission sur la route, propriété contrôlée par le contrôleur
    }

    public function rules(): array
    {
        $actif = fn (string $table) => "nullable|integer|exists:{$table},id,actif,true";

        return [
            'cle_saisie' => 'nullable|uuid',
            'objet' => 'required|string|max:255',
            'contexte' => 'nullable|string|max:5000',
            'destination' => 'required|string|max:255',
            'zone_code' => 'required|string|exists:zones_geographiques,code,actif,true',
            'date_depart' => 'required|date',
            'date_retour' => 'required|date|after_or_equal:date_depart',
            'projet_id' => $actif('projets'),
            'centre_cout_id' => $actif('centres_couts'),
            'vehicule_id' => $actif('vehicules'),
            'modele_om_id' => $actif('modeles_om'),
            'moyen_transport' => 'nullable|string|max:120',
            'prise_en_charge_tiers' => 'sometimes|boolean',
            'autres_frais' => 'sometimes|integer|min:0|max:1000000000',
            'motif' => 'nullable|string|max:1000',
            'participants' => 'present|array|max:50',
            'participants.*.agent_id' => 'required|integer|distinct|exists:agents,id',
            'participants.*.role' => 'sometimes|in:PARTICIPANT,CAV',
            'participants.*.type_prise_en_charge' => 'required|string|exists:types_prise_en_charge,code,actif,true',
            'participants.*.nb_jours' => 'nullable|integer|min:1|max:366',
            'participants.*.montant_transport' => 'sometimes|integer|min:0|max:100000000',
            'etapes' => 'present|array|max:40',
            'etapes.*.lieu' => 'required|string|max:200',
            'etapes.*.site_id' => $actif('sites'),
            'etapes.*.date_arrivee' => 'required|date',
            'etapes.*.date_depart' => 'required|date',
            'etapes.*.activites' => 'nullable|string|max:3000',
            'etapes.*.contact_nom' => 'nullable|string|max:150',
            'etapes.*.contact_telephone' => 'nullable|string|max:60',
            'livrables' => 'sometimes|array|max:20',
            'livrables.*.intitule' => 'required|string|max:200',
            'livrables.*.echeance' => 'nullable|date',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $types = Bareme::typesAutorises((string) $this->input('zone_code'));
            foreach ($this->input('participants', []) as $i => $p) {
                if (! in_array($p['type_prise_en_charge'], $types, true)) {
                    $v->errors()->add("participants.{$i}.type_prise_en_charge", 'Cette prise en charge ne s’applique pas à la zone choisie.');
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'participants.*.agent_id.distinct' => 'Une personne figure deux fois.',
            'date_retour.after_or_equal' => 'Le retour précède le départ.',
        ];
    }
}
