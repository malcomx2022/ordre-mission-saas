<?php

namespace App\Services\Paiement\Prestataires;

/** État d'une opération, dit par le prestataire. */
final readonly class Reponse
{
    /** Enregistrée, jamais exécutée. */
    public const EN_ATTENTE = 'EN_ATTENTE';

    public const EN_COURS = 'EN_COURS';

    public const REUSSIE = 'REUSSIE';

    public const ECHOUEE = 'ECHOUEE';

    public const INTROUVABLE = 'INTROUVABLE';

    public function __construct(
        public string $statut,
        public ?int $montant = null,
        public ?string $referenceOperateur = null,
        public ?string $motif = null,
    ) {}
}
