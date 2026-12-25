<?php

namespace App\Services\Paiement\Prestataires;

/**
 * Notification authentifiée. Elle dit seulement QUELLE opération a bougé : l'état se relit
 * toujours chez le prestataire, jamais dans le message reçu.
 */
final readonly class Notification
{
    public function __construct(
        public string $evenement,
        public string $nom,
        public ?string $referencePrestataire = null,
        public ?string $reference = null,
    ) {}
}
