<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Rules\EmailDisponible;
use App\Support\Organisations\Contexte;
use App\Support\Permissions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Crée le compte de l'exploitant (EXPLOITANT_EMAIL…). Sans effet s'il en existe déjà un. */
class InstallerPlateforme extends Command
{
    protected $signature = 'plateforme:installer';

    protected $description = 'Créer le compte de l’exploitant de la plateforme';

    public function handle(): int
    {
        return Contexte::avecPlateformeSeule(function () {
            if (User::where('role', Permissions::EXPLOITANT)->exists()) {
                $this->info('Un compte exploitant existe déjà : rien à faire.');

                return self::SUCCESS;
            }

            $compte = config('plateforme.exploitant');
            $validateur = Validator::make($compte, ['email' => ['required', 'email', new EmailDisponible], 'name' => 'required|string|max:255']);
            if ($validateur->fails()) {
                $this->error('EXPLOITANT_EMAIL / EXPLOITANT_NAME : '.implode(' ', $validateur->errors()->all()));

                return self::FAILURE;
            }

            $motDePasse = $compte['password'] ?: Str::password(16);
            $user = new User(['name' => $compte['name'], 'email' => $compte['email'], 'password' => $motDePasse]);
            $user->forceFill(['role' => Permissions::EXPLOITANT, 'actif' => true, 'must_change_password' => true])->save();

            $this->info("Compte exploitant créé : {$user->email}");
            if (! $compte['password']) {
                $this->line("Mot de passe temporaire (affiché une seule fois) : {$motDePasse}");
            }

            return self::SUCCESS;
        });
    }
}
