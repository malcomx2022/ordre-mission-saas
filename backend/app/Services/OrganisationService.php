<?php

namespace App\Services;

use App\Models\Organisation;
use App\Models\User;
use App\Support\Organisations\Contexte;
use Database\Seeders\BaremeSeeder;
use Database\Seeders\ZoneSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Cycle de vie d'une organisation cliente, tenu par l'exploitant. */
class OrganisationService
{
    /**
     * Crée l'organisation, ses zones et son premier super administrateur. Tout ou rien.
     *
     * Le barème reste vide sauf demande : des montants par défaut pris pour ceux de
     * l'organisation paieraient des missions au mauvais taux. Sans barème, la création
     * d'un ordre est refusée.
     *
     * @param  array{code:string,nom:string,sigle?:?string,bareme_modele?:bool,admin_name:string,admin_email:string}  $data
     * @return array{organisation:Organisation, admin:User, mot_de_passe:string}
     */
    public function creer(array $data, ?User $auteur = null): array
    {
        return DB::transaction(function () use ($data, $auteur) {
            $organisation = Contexte::plateforme(fn () => Organisation::create([
                'code' => Str::lower($data['code']),
                'nom' => $data['nom'],
                'sigle' => $data['sigle'] ?? null,
            ]));

            $motDePasse = Str::password(16);
            $admin = Contexte::pour($organisation->id, function () use ($data, $motDePasse) {
                app(ZoneSeeder::class)->run();
                if ($data['bareme_modele'] ?? false) {
                    app(BaremeSeeder::class)->run();
                }

                $admin = new User(['name' => $data['admin_name'], 'email' => $data['admin_email'], 'password' => $motDePasse]);
                $admin->forceFill(['role' => User::ROLE_SUPER_ADMIN, 'actif' => true, 'must_change_password' => true])->save();

                return $admin;
            });

            $this->tracer($auteur, 'CREATE_ORGANISATION', $organisation, ['admin' => $admin->email]);

            return ['organisation' => $organisation->refresh(), 'admin' => $admin, 'mot_de_passe' => $motDePasse];
        });
    }

    /** Suspend ou réactive : les sessions ouvertes sont fermées, aucune donnée n'est touchée. */
    public function activer(Organisation $organisation, bool $actif, ?User $auteur = null): Organisation
    {
        return DB::transaction(function () use ($organisation, $actif, $auteur) {
            Contexte::plateforme(fn () => $organisation->forceFill([
                'actif' => $actif,
                'suspendue_le' => $actif ? null : now(),
            ])->save());

            if (! $actif) {
                Contexte::pour($organisation->id, fn () => User::query()->each(fn (User $u) => $u->tokens()->delete()));
            }

            $this->tracer($auteur, $actif ? 'REACTIVER_ORGANISATION' : 'SUSPENDRE_ORGANISATION', $organisation);

            return $organisation;
        });
    }

    /** @param array<string,mixed> $donnees */
    private function tracer(?User $auteur, string $action, Organisation $organisation, array $donnees = []): void
    {
        // Journal de la plateforme (sans organisation), lu par le seul exploitant.
        Contexte::avecPlateformeSeule(fn () => AuditService::log($auteur, $action, 'organisation', $organisation->id, ['code' => $organisation->code] + $donnees));
    }
}
