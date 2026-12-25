<?php

namespace App\Services;

use App\Models\Organisation;
use App\Models\User;
use App\Support\Organisations\Contexte;
use App\Support\Pays;
use Database\Seeders\BaremeSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Cycle de vie d'une organisation cliente, tenu par l'exploitant. */
class OrganisationService
{
    /**
     * Crée l'organisation d'après un modèle (référentiels, circuit, modèle d'ordre) et son
     * premier super administrateur. Tout ou rien.
     *
     * Le barème reste vide sauf demande : des montants par défaut pris pour ceux de
     * l'organisation paieraient des missions au mauvais taux. Sans barème, la création
     * d'un ordre est refusée.
     *
     * @param  array{code:string,nom:string,sigle?:?string,pays?:string,modele?:string,bareme_modele?:bool,admin_name:string,admin_email:string,admin_password?:string}  $data
     *                                                                                                                                                                          admin_password : choisi par la personne elle-même (inscription) ; absent, un mot de passe temporaire est produit
     * @return array{organisation:Organisation, admin:User, mot_de_passe:?string}
     */
    public function creer(array $data, ?User $auteur = null): array
    {
        $modele = $data['modele'] ?? 'ADMINISTRATION_BJ';
        $pays = $data['pays'] ?? Pays::origine();
        app(PaysService::class)->exigerOuvert($pays, $modele);

        return DB::transaction(function () use ($data, $auteur, $modele, $pays) {
            $organisation = Contexte::plateforme(fn () => Organisation::create([
                'pays' => $pays,
                'devise' => Pays::profil($pays)['devise'],
                'code' => Str::lower($data['code']),
                'nom' => $data['nom'],
                'sigle' => $data['sigle'] ?? null,
            ]));

            $choisi = $data['admin_password'] ?? null;
            $motDePasse = $choisi ?? Str::password(16);
            $admin = Contexte::pour($organisation->id, function () use ($data, $modele, $choisi, $motDePasse) {
                app(ReferentielService::class)->installer($modele);
                $this->equiper($modele);
                // Le barème modèle emploie les codes de l'administration béninoise.
                if (($data['bareme_modele'] ?? false) && $modele === 'ADMINISTRATION_BJ') {
                    app(BaremeSeeder::class)->run();
                }

                $admin = new User(['name' => $data['admin_name'], 'email' => $data['admin_email'], 'password' => $motDePasse]);
                $admin->forceFill(['role' => User::ROLE_SUPER_ADMIN, 'actif' => true, 'must_change_password' => $choisi === null])->save();

                return $admin;
            });

            $this->tracer($auteur, 'CREATE_ORGANISATION', $organisation, ['admin' => $admin->email, 'modele' => $modele, 'pays' => $pays, 'inscription' => $choisi !== null]);

            return ['organisation' => Contexte::plateforme(fn () => $organisation->refresh()), 'admin' => $admin, 'mot_de_passe' => $choisi === null ? $motDePasse : null];
        });
    }

    /** Circuit d'approbation et modèle d'ordre de départ, que l'organisation adapte ensuite. */
    public function equiper(string $modele): void
    {
        $definition = config("modeles_organisation.{$modele}");
        app(CircuitService::class)->installer($definition['circuit']);
        app(ModeleOmService::class)->installer($definition['modele_om']);
    }

    /** Code court et libre, tiré du sigle ou du nom : il figure dans l'adresse du portail et des QR codes. */
    public function codeLibre(string $nom): string
    {
        $base = trim(Str::limit(Str::slug($nom), 30, ''), '-');
        $base = strlen($base) >= 2 ? $base : 'organisation';
        $pris = Contexte::plateforme(fn () => Organisation::where('code', 'like', $base.'%')->pluck('code')->all());
        for ($code = $base, $i = 2; in_array($code, $pris, true); $i++) {
            $code = "{$base}-{$i}";
        }

        return $code;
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
