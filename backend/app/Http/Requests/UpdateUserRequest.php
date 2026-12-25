<?php

namespace App\Http\Requests;

use App\Rules\EmailDisponible;
use App\Support\PermissionRepository;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $userId = $this->route('user')->id;

        return [
            'name' => 'sometimes|string|max:255',
            'email' => ['sometimes', 'email', new EmailDisponible($userId)],
            'password' => ['sometimes', 'string', Password::defaults()],
            'telephone' => 'sometimes|nullable|string|max:30',
            'role' => ['sometimes', Rule::in(app(PermissionRepository::class)->codes())],
            'actif' => 'sometimes|boolean',
            'agent_id' => ['sometimes', 'nullable', 'integer', 'exists:agents,id', Rule::unique('users', 'agent_id')->ignore($userId)],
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
