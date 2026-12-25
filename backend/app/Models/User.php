<?php

namespace App\Models;

use App\Services\UserPermissionService;
use App\Support\Organisations\AppartientOrganisation;
use App\Support\Permissions;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use AppartientOrganisation;

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /** Profils RBAC (cf. App\Support\Permissions). */
    public const ROLE_SUPER_ADMIN = Permissions::SUPER_ADMIN;

    public const ROLE_ADMIN = Permissions::ADMIN;

    public const ROLE_GESTIONNAIRE_OM = Permissions::GESTIONNAIRE_OM;

    public const ROLE_AGENT_FINANCIER = Permissions::AGENT_FINANCIER;

    /** 1re signature du circuit de validation (« Vu » du DAF). */
    public const ROLE_DAF = Permissions::DAF;

    /** 2e et dernière signature : le DG arrête l'état, l'OM devient payable. */
    public const ROLE_DG = Permissions::DG;

    public const ROLE_CONTROLEUR = Permissions::CONTROLEUR;

    public const ROLE_LECTEUR = Permissions::LECTEUR;

    public const ROLES = Permissions::PROFILS;

    protected $fillable = [
        'name',
        'email',
        'password',
        'telephone',
        'agent_id',
        'cree_par',
    ];

    /**
     * Le role ne peut etre modifie que via assignRole() pour eviter
     * qu'un utilisateur s'auto-promeuve via mass assignment.
     */
    /**
     * Fiche agent de la personne derrière ce compte (facultative) : un signataire
     * ne signe pas un état dont il est bénéficiaire (cf. docs/circuits-validation.md).
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function assignRole(string $role): self
    {
        $this->role = $role;
        $this->save();

        return $this;
    }

    protected $hidden = [
        'password',
        'remember_token',
        'mfa_secret',
        'mfa_codes',
        'mfa_dernier_pas',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'mfa_secret' => 'encrypted',
            'mfa_codes' => 'encrypted:array',
            'mfa_active_le' => 'datetime',
            'actif' => 'boolean',
            'must_change_password' => 'boolean',
            'derniere_connexion' => 'datetime',
        ];
    }

    /** Overrides de permissions propres à cet utilisateur (RBAC niveau 2). */
    public function permissionOverrides()
    {
        return $this->hasMany(UserPermission::class);
    }

    /** Mémo des permissions effectives, le temps d'une requête. */
    protected ?array $permissionsCache = null;

    /** Compte ayant créé cet utilisateur (auteur). */
    public function creePar()
    {
        return $this->belongsTo(self::class, 'cree_par');
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    /** Exploitant de la plateforme : gère les organisations, n'accède à aucune donnée métier. */
    public function estExploitant(): bool
    {
        return $this->role === Permissions::EXPLOITANT;
    }

    /** Double authentification enrôlée et active. */
    public function mfaActive(): bool
    {
        return $this->mfa_active_le !== null;
    }

    /** Les adresses e-mail identifient un compte sans tenir compte de la casse. */
    protected function email(): Attribute
    {
        return Attribute::set(fn (?string $valeur) => $valeur === null ? null : Str::lower(trim($valeur)));
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /**
     * Permissions effectives (SUPER_ADMIN -> toutes).
     *
     * = base du profil ∪ permissions accordées − permissions retirées
     * (overrides par utilisateur, RBAC niveau 2). Mémoïsé pour la requête.
     */
    public function permissions(): array
    {
        if ($this->isSuperAdmin()) {
            return Permissions::TOUTES;
        }

        if ($this->estExploitant()) {
            return [Permissions::PLATEFORME_GERER];
        }

        if ($this->permissionsCache !== null) {
            return $this->permissionsCache;
        }

        return $this->permissionsCache = app(UserPermissionService::class)->effectives($this);
    }

    /** Invalide le mémo (après modification des overrides). */
    public function oublierPermissions(): void
    {
        $this->permissionsCache = null;
    }

    /** Le SUPER_ADMIN a toutes les permissions de SON organisation (cohérent avec Gate::before). */
    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }
}
