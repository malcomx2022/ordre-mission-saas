<?php

use App\Models\AuditLog;
use App\Models\OmPreuve;
use App\Models\OrdreMission;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Organisations\Contexte;
use App\Support\Parametres;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class)->in('Feature');
uses(TestCase::class)->in('Unit');
// Verrous : une seconde session ne voit que des données validées, donc pas de transaction englobante.
uses(TestCase::class, DatabaseTruncation::class)->in('Verrou');

/**
 * Preuves de mission : justifie le reliquat de chaque OM de la mission (une
 * preuve ACCEPTEE par OM), condition de son paiement et de son inscription à
 * l'état des reliquats. Cf. docs/preuves-mission.md.
 */
function justifierReliquats(int $missionId): void
{
    OrdreMission::where('mission_id', $missionId)->get()->each(
        fn ($om) => OmPreuve::factory()->acceptee()->create(['ordre_mission_id' => $om->id]),
    );
}

/** Remplace les réglages de l'organisation courante, sans passer par l'API. */
function reglages(array $valeurs): void
{
    Organisation::whereKey(Contexte::exiger())->firstOrFail()->forceFill(['reglages' => $valeurs])->save();
    Parametres::invalidateCache();
    Parametres::invalidateAnneeFiscale();
    Parametres::invalidateReglages();
}

/** Réglages enregistrés, tels qu'en base (secret SMTP chiffré compris). */
function reglagesEnregistres(): array
{
    return Organisation::whereKey(Contexte::exiger())->firstOrFail()->reglages;
}

/** Compte de l'exploitant de la plateforme (aucune organisation). */
function exploitant(): User
{
    return Contexte::avecPlateformeSeule(fn () => User::factory()->create(['role' => Permissions::EXPLOITANT])->refresh());
}

/** Journal de la plateforme (actions de l'exploitant). */
function journalPlateforme(string $action): ?AuditLog
{
    return Contexte::avecPlateformeSeule(fn () => AuditLog::where('action', $action)->latest('id')->first());
}
