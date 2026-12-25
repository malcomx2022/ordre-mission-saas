<?php

namespace App\Services\Paiement\Prestataires;

use App\Models\ConnexionPaiement;
use App\Models\InstructionPaiement;
use App\Support\Organisations\Contexte;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Prestataire simulé : aucun argent, aucun réseau. Réservé aux plateformes d'essai
 * (config paiement.tests_autorises). Les deux derniers chiffres du numéro choisissent l'issue :
 *   90 paiement refusé · 91 payé, mais la réponse se perd · 92 la demande se perd, rien n'est payé
 *   93 resté en cours pendant deux consultations · 94 prestataire en panne au premier essai
 *   autres : payé.
 */
class ConnecteurSimulation implements Connecteur
{
    public function __construct(private readonly ConnexionPaiement $connexion) {}

    public function preparer(InstructionPaiement $instruction): string
    {
        if ($this->scenario($instruction) === '94' && Cache::add($this->cle($instruction).':panne', true, now()->addDay())) {
            throw new PrestataireInjoignable('Panne simulée du prestataire.');
        }
        Cache::add($this->cle($instruction), ['statut' => Reponse::EN_ATTENTE, 'ordres' => 0, 'consultations' => 0], now()->addYear());

        return "SIMU-{$instruction->reference}";
    }

    public function ordonner(InstructionPaiement $instruction): Reponse
    {
        $scenario = $this->scenario($instruction);
        if ($scenario === '92') {
            throw new PrestataireInjoignable('Demande perdue (simulation).');
        }
        $etat = Cache::get($this->cle($instruction));
        $etat['ordres']++;
        $etat['statut'] = match ($scenario) {
            '90' => Reponse::ECHOUEE, '93' => Reponse::EN_COURS, default => Reponse::REUSSIE,
        };
        Cache::put($this->cle($instruction), $etat, now()->addYear());
        if ($scenario === '91') {
            throw new PrestataireInjoignable('Réponse perdue (simulation).');
        }

        return new Reponse(Reponse::EN_COURS);
    }

    public function consulter(InstructionPaiement $instruction): Reponse
    {
        $etat = Cache::get($this->cle($instruction));
        if ($etat === null) {
            return new Reponse(Reponse::INTROUVABLE);
        }
        if ($etat['statut'] === Reponse::EN_COURS && ++$etat['consultations'] > 2) {
            $etat['statut'] = Reponse::REUSSIE;
        }
        Cache::put($this->cle($instruction), $etat, now()->addYear());

        return new Reponse($etat['statut'], $instruction->montant, "SIMU-{$instruction->id}", $etat['statut'] === Reponse::ECHOUEE ? 'Compte du bénéficiaire inactif (simulation).' : null);
    }

    public function retirer(InstructionPaiement $instruction): void
    {
        Cache::forget($this->cle($instruction));
    }

    public function verifier(): void {}

    public function lireNotification(Request $request): ?Notification
    {
        if (! SignatureHorodatee::valide($request->getContent(), (string) $request->header('X-SIMULATION-SIGNATURE'), $this->connexion->secret_webhook)) {
            return null;
        }

        return new Notification((string) $request->json('id'), (string) $request->json('name'), null, (string) $request->json('reference'));
    }

    private function scenario(InstructionPaiement $instruction): string
    {
        return substr($instruction->telephone, -2);
    }

    private function cle(InstructionPaiement $instruction): string
    {
        return Contexte::cle("simulation:{$instruction->reference}");
    }
}
