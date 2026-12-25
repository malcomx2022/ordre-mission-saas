<?php

namespace App\Http\Requests;

use App\Rules\EmailDisponible;
use App\Support\PermissionRepository;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // autorisation portée par le middleware + le contrôleur
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', new EmailDisponible],
            'password' => ['required', 'string', Password::defaults()],
            'telephone' => 'nullable|string|max:30',
            // Imprimée sous la signature d'un état quand « Signatures » n'en donne pas (EtatPaiementService).
            'fonction' => 'nullable|string|max:255',
            'role' => ['required', Rule::in(app(PermissionRepository::class)->codes())],
            'actif' => 'sometimes|boolean',
            // Fiche agent de la personne (signataire non bénéficiaire) ; une fiche = un compte.
            'agent_id' => 'nullable|integer|exists:agents,id|unique:users,agent_id',
        ];
    }

    /** @return array<string,string> */
    public function messages(): array
    {
        return [
            'agent_id.unique' => 'Cette fiche agent est déjà rattachée à un autre compte.',
            'agent_id.exists' => 'Fiche agent introuvable.',
        ];
    }
}
