<?php

namespace App\Rules;

use App\Models\User;
use App\Support\Organisations\Contexte;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * Une adresse identifie un seul compte sur TOUTE la plateforme : `unique:users` ne
 * verrait que l'organisation courante.
 */
class EmailDisponible implements ValidationRule
{
    public function __construct(private readonly ?int $sauf = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $prise = Contexte::plateforme(fn () => User::where('email', Str::lower(trim((string) $value)))
            ->when($this->sauf, fn ($q) => $q->whereKeyNot($this->sauf))
            ->exists());

        if ($prise) {
            $fail('Cette adresse e-mail est déjà utilisée.');
        }
    }
}
