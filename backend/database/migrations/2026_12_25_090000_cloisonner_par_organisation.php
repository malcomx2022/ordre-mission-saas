<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cloisonnement multi-organisation.
 *
 * Chaque table métier porte organisation_id, alimenté par défaut depuis la variable
 * de session `app.organisation_id` (cf. App\Support\Organisations\Contexte). La
 * sécurité au niveau des lignes (RLS) est FORCÉE : elle s'applique même au compte
 * propriétaire des tables. Le compte applicatif ne doit être ni superutilisateur ni
 * BYPASSRLS, sans quoi PostgreSQL ignore ces règles (contrôlé par `plateforme:verifier`).
 */
return new class extends Migration
{
    /** Tables métier : visibles de la seule organisation courante. */
    private const METIER = [
        'agents', 'zones_geographiques', 'baremes', 'missions', 'ordre_missions',
        'lots_paiement', 'versements', 'etats_paiement', 'om_amendements', 'om_preuves',
        'roles', 'role_permissions', 'user_permissions', 'notifications',
    ];

    private const COURANTE = "nullif(current_setting('app.organisation_id', true), '')::bigint";

    private const PLATEFORME = "current_setting('app.plateforme', true) = 'on'";

    /** Unicités à ramener à l'organisation : table => [contrainte, colonnes]. */
    private const UNICITES = [
        ['agents', 'agents_matricule_unique', ['matricule']],
        ['ordre_missions', 'ordre_missions_reference_om_unique', ['reference_om']],
        ['etats_paiement', 'etats_paiement_numero_unique', ['numero']],
        ['zones_geographiques', 'zones_geographiques_code_unique', ['code']],
        ['baremes', 'baremes_unique_cle', ['categorie', 'zone_code', 'type_prise_en_charge']],
        ['roles', 'roles_code_unique', ['code']],
        ['role_permissions', 'role_permissions_role_permission_unique', ['role', 'permission']],
    ];

    /**
     * Références internes : la clé composée interdit de rattacher une ligne à l'objet
     * d'une autre organisation. Les clés étrangères simples ne suffisent pas, leur
     * contrôle par PostgreSQL ignorant la RLS.
     */
    private const REFERENCES = [
        ['ordre_missions', 'mission_id', 'missions'],
        ['ordre_missions', 'agent_id', 'agents'],
        ['lots_paiement', 'mission_id', 'missions'],
        ['versements', 'ordre_mission_id', 'ordre_missions'],
        ['versements', 'lot_id', 'lots_paiement'],
        ['etats_paiement', 'mission_id', 'missions'],
        ['om_amendements', 'ordre_mission_id', 'ordre_missions'],
        ['om_preuves', 'ordre_mission_id', 'ordre_missions'],
        ['user_permissions', 'user_id', 'users'],
        ['notifications', 'user_id', 'users'],
        ['users', 'agent_id', 'agents'],
    ];

    public function up(): void
    {
        Schema::create('organisations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();   // saisi par l'agent sur le portail des preuves
            $table->string('nom', 150);
            $table->string('sigle', 30)->nullable();
            $table->string('mention', 150)->nullable();
            $table->string('adresse', 250)->nullable();
            $table->string('telephone', 60)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('couleur', 7)->nullable();
            $table->jsonb('reglages')->default('{}');
            $table->boolean('actif')->default(true);
            $table->timestamp('suspendue_le')->nullable();
            $table->timestamps();
        });
        $this->proteger('organisations', 'id = '.self::COURANTE.' or '.self::PLATEFORME);

        foreach (self::METIER as $table) {
            $this->rattacher($table, obligatoire: true);
        }
        // Le compte de l'exploitant n'appartient à aucune organisation ; ses actions
        // sur la plateforme sont journalisées sans organisation.
        $this->rattacher('users', obligatoire: false);
        $this->rattacher('audit_logs', obligatoire: false);

        foreach (self::UNICITES as [$table, $contrainte, $colonnes]) {
            Schema::table($table, function (Blueprint $t) use ($contrainte, $colonnes) {
                $t->dropUnique($contrainte);
                $t->unique(['organisation_id', ...$colonnes], $contrainte);
            });
        }

        foreach (array_unique(array_column(self::REFERENCES, 2)) as $cible) {
            DB::statement("alter table {$cible} add constraint {$cible}_organisation_id_id_unique unique (organisation_id, id)");
        }
        foreach (self::REFERENCES as [$table, $colonne, $cible]) {
            DB::statement(
                "alter table {$table} add constraint {$table}_{$colonne}_meme_organisation "
                ."foreign key (organisation_id, {$colonne}) references {$cible} (organisation_id, id)"
            );
        }

        foreach (self::METIER as $table) {
            $this->proteger($table, 'organisation_id = '.self::COURANTE);
        }
        $this->proteger('users', 'organisation_id = '.self::COURANTE.' or '.self::PLATEFORME);
        $this->proteger('audit_logs', 'organisation_id = '.self::COURANTE.' or (organisation_id is null and '.self::PLATEFORME.')');

        DB::statement("alter table users add constraint users_exploitant_sans_organisation check ((role = 'EXPLOITANT') = (organisation_id is null))");
        // Une adresse = un compte sur toute la plateforme : la connexion n'a pas à
        // demander l'organisation. Insensible à la casse, comme une adresse e-mail.
        DB::statement('create unique index users_email_minuscule_unique on users (lower(email))');

        $this->figerAudit();
    }

    public function down(): void
    {
        throw new RuntimeException('Cloisonnement irréversible : restaurer une sauvegarde.');
    }

    private function rattacher(string $table, bool $obligatoire): void
    {
        DB::statement(
            "alter table {$table} add column organisation_id bigint ".($obligatoire ? 'not null ' : '')
            .'default '.self::COURANTE.' references organisations (id)'
        );
        DB::statement("create index {$table}_organisation_id_index on {$table} (organisation_id)");
    }

    private function proteger(string $table, string $regle): void
    {
        DB::statement("alter table {$table} enable row level security");
        DB::statement("alter table {$table} force row level security");
        DB::statement("create policy {$table}_organisation on {$table} using ({$regle}) with check ({$regle})");
    }

    /** Journal d'audit en ajout seul : ni modification, ni suppression, ni vidage. */
    private function figerAudit(): void
    {
        DB::unprepared(<<<'SQL'
            create or replace function audit_logs_ajout_seul() returns trigger language plpgsql as $$
            begin
                -- Seul effet admis : la suppression d'un compte détache son auteur.
                if tg_op = 'UPDATE' and new.user_id is null
                   and (to_jsonb(new) - 'user_id') = (to_jsonb(old) - 'user_id') then
                    return new;
                end if;
                raise exception 'Le journal d''audit est en ajout seul.';
            end $$;
            create trigger audit_logs_ajout_seul before update or delete on audit_logs
                for each row execute function audit_logs_ajout_seul();
            create trigger audit_logs_sans_vidage before truncate on audit_logs
                for each statement execute function audit_logs_ajout_seul();
        SQL);
    }
};
