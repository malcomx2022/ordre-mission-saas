<?php

namespace App\Http\Resources;

use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'organisation_id' => $this->organisation_id,
            'role_libelle' => Permissions::LIBELLES[$this->role] ?? $this->role,
            'telephone' => $this->telephone,
            // Fiche agent de la personne (règle « signataire non bénéficiaire »).
            'agent_id' => $this->agent_id,
            'agent' => $this->whenLoaded('agent', fn () => $this->agent ? [
                'id' => $this->agent->id,
                'nom_complet' => $this->agent->nom_complet,
                'matricule' => $this->agent->matricule,
            ] : null),
            'actif' => (bool) $this->actif,
            'mfa_active' => $this->mfaActive(),
            'must_change_password' => (bool) $this->must_change_password,
            'derniere_connexion' => $this->derniere_connexion?->toISOString(),
            'cree_par' => $this->cree_par,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
