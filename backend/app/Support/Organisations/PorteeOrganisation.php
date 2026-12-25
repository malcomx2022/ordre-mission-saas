<?php

namespace App\Support\Organisations;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** Première barrière : seules les lignes de l'organisation courante (la RLS est la seconde). */
class PorteeOrganisation implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (Contexte::enModePlateforme() && ($model instanceof User || $model instanceof AuditLog)) {
            return; // la RLS borne ce que la plateforme peut lire
        }

        $organisation = Contexte::id();

        $organisation === null
            ? $builder->whereRaw('1 = 0')
            : $builder->where($model->qualifyColumn('organisation_id'), $organisation);
    }
}
