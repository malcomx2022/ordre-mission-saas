<?php

namespace App\Http\Resources;

use App\Models\Approbation;
use App\Models\Demande;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Demande */
class DemandeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $courante = $this->relationLoaded('approbations') ? $this->approbationCourante() : null;

        return [
            'id' => $this->id,
            'numero' => $this->numero,
            'type' => $this->type,
            'statut' => $this->statut,
            'demandeur_nom' => $this->demandeur_nom,
            'est_demandeur' => $this->demandeur_id === $request->user()->id,
            'modifiable' => $this->modifiable() && $this->demandeur_id === $request->user()->id,
            'mission_id' => $this->mission_id,
            'objet' => $this->objet,
            'contexte' => $this->contexte,
            'destination' => $this->destination,
            'zone_code' => $this->zone_code,
            'date_depart' => $this->date_depart->toDateString(),
            'date_retour' => $this->date_retour->toDateString(),
            'projet_id' => $this->projet_id,
            'centre_cout_id' => $this->centre_cout_id,
            'vehicule_id' => $this->vehicule_id,
            'modele_om_id' => $this->modele_om_id,
            'moyen_transport' => $this->moyen_transport,
            'prise_en_charge_tiers' => (bool) $this->prise_en_charge_tiers,
            'autres_frais' => (int) $this->autres_frais,
            'montant_estime' => (int) $this->montant_estime,
            'motif' => $this->motif,
            'soumise_le' => $this->soumise_le?->toISOString(),
            'decidee_le' => $this->decidee_le?->toISOString(),
            'etape_courante' => $courante?->libelle,
            'participants' => $this->whenLoaded('participants', fn () => $this->participants->map(fn ($p) => [
                'agent_id' => $p->agent_id, 'nom' => $p->agent->nom_complet, 'matricule' => $p->agent->matricule, 'role' => $p->role,
                'type_prise_en_charge' => $p->type_prise_en_charge, 'nb_jours' => $p->nb_jours,
                'montant_transport' => (int) $p->montant_transport, 'montant_estime' => $p->montant_estime,
            ])),
            'etapes' => $this->whenLoaded('etapes', fn () => $this->etapes->map(fn ($e) => [
                'lieu' => $e->lieu, 'site_id' => $e->site_id, 'date_arrivee' => $e->date_arrivee->toDateString(), 'date_depart' => $e->date_depart->toDateString(),
                'activites' => $e->activites, 'contact_nom' => $e->contact_nom, 'contact_telephone' => $e->contact_telephone,
            ])),
            'livrables' => $this->whenLoaded('livrables', fn () => $this->livrables->map(fn ($l) => ['intitule' => $l->intitule, 'echeance' => $l->echeance?->toDateString()])),
            'approbations' => $this->whenLoaded('approbations', fn () => $this->approbations->map(fn (Approbation $a) => [
                'id' => $a->id, 'tour' => $a->tour, 'rang' => $a->rang, 'libelle' => $a->libelle, 'statut' => $a->statut,
                'par' => $a->decidee_par_nom, 'fonction' => $a->decidee_par_fonction, 'pour' => $a->pour_nom,
                'commentaire' => $a->commentaire, 'le' => $a->decidee_le?->toISOString(),
            ])),
        ];
    }
}
