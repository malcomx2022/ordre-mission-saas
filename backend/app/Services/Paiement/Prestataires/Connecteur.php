<?php

namespace App\Services\Paiement\Prestataires;

use App\Models\ConnexionPaiement;
use App\Models\InstructionPaiement;
use Illuminate\Http\Request;

/**
 * Ce que l'application attend d'un prestataire de paiement, et rien de plus : le métier
 * (TransmissionService) n'en connaît aucun par son nom.
 *
 * Le paiement se fait en DEUX temps, pour qu'une réponse perdue ne conduise jamais à payer
 * deux fois :
 *   1. preparer() enregistre l'opération chez le prestataire SANS déplacer d'argent ; elle se
 *      répète donc sans risque ;
 *   2. ordonner() déplace l'argent. L'application ne l'appelle QU'UNE FOIS par instruction ;
 *      ensuite, elle ne fait plus que consulter().
 *
 * Un prestataire à un seul temps, qui déduplique par une clé, renvoie cette clé dans preparer().
 *
 * Toute méthode réseau lève PrestataireInjoignable (issue INCONNUE) ou PrestataireRefus
 * (refus certain, rien n'est parti).
 */
interface Connecteur
{
    /** @return string identifiant de l'opération chez le prestataire */
    public function preparer(InstructionPaiement $instruction): string;

    public function ordonner(InstructionPaiement $instruction): Reponse;

    public function consulter(InstructionPaiement $instruction): Reponse;

    /** Retire une opération préparée et jamais exécutée. Sans effet si elle est partie. */
    public function retirer(InstructionPaiement $instruction): void;

    /** Contrôle les identifiants sans rien créer. */
    public function verifier(): void;

    /** Notification reçue, ou null si sa signature n'est pas valable. */
    public function lireNotification(Request $request): ?Notification;

    public function __construct(ConnexionPaiement $connexion);
}
