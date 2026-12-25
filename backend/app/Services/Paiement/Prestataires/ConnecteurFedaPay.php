<?php

namespace App\Services\Paiement\Prestataires;

use App\Models\ConnexionPaiement;
use App\Models\InstructionPaiement;
use App\Support\Pays;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Dépôts FedaPay (« payouts »), d'après github.com/fedapay/docs et le SDK
 * officiel (relevés le 25/12/2026) :
 *   POST /v1/payouts                       crée le dépôt, en attente : aucun argent ne part ;
 *   PUT  /v1/payouts/start                 l'envoie ;
 *   GET  /v1/payouts/{id}                  son état ;
 *   GET  /v1/payouts/merchant/{référence}  le retrouve par NOTRE référence ;
 *   DELETE /v1/payouts/{id}                le retire.
 *
 * La documentation ne dit pas ce que ferait un second envoi du même dépôt : l'application n'en
 * fait donc jamais (cf. Connecteur). Elle ne nomme pas non plus tous les statuts : un statut
 * inconnu vaut « en cours », jamais « payé » ni « échoué ».
 */
class ConnecteurFedaPay implements Connecteur
{
    public function __construct(private readonly ConnexionPaiement $connexion) {}

    public function preparer(InstructionPaiement $instruction): string
    {
        // Un essai précédent a pu aboutir sans que sa réponse nous parvienne.
        $existant = $this->parReference($instruction->reference);
        if ($existant !== null) {
            return $existant;
        }

        $agent = $instruction->versement->ordreMission->agent;
        try {
            $depot = $this->depot($this->appeler('post', '/v1/payouts', [
                'amount' => $instruction->montant,
                'currency' => ['iso' => $instruction->devise],
                'mode' => $this->connexion->environnement === 'TEST'
                    ? config('paiement.prestataires.FEDAPAY.mode_essai') : Prestataires::operateurs('FEDAPAY')[$instruction->operateur],
                'description' => "Mission {$instruction->versement->ordreMission->reference_om}",
                'merchant_reference' => $instruction->reference,
                // Ni e-mail ni matricule : le prestataire ne reçoit que ce qui sert à payer.
                'customer' => [
                    'firstname' => $agent->prenoms, 'lastname' => $agent->nom,
                    'phone_number' => ['number' => '+'.Pays::indicatif().$instruction->telephone, 'country' => strtolower(Pays::code())],
                ],
            ]));
        } catch (PrestataireRefus $e) {
            // Refus d'une référence déjà connue : le dépôt existe, on le reprend.
            return $this->parReference($instruction->reference) ?? throw $e;
        }

        return isset($depot['id']) ? (string) $depot['id'] : throw new PrestataireInjoignable('Réponse de création sans identifiant.');
    }

    public function ordonner(InstructionPaiement $instruction): Reponse
    {
        return $this->interpreter($this->depot($this->appeler('put', '/v1/payouts/start', ['payouts' => [['id' => (int) $instruction->reference_prestataire]]])));
    }

    public function consulter(InstructionPaiement $instruction): Reponse
    {
        $reponse = $this->envoyer('get', $instruction->reference_prestataire !== null
            ? "/v1/payouts/{$instruction->reference_prestataire}" : "/v1/payouts/merchant/{$instruction->reference}");

        return $reponse->status() === 404 ? new Reponse(Reponse::INTROUVABLE) : $this->interpreter($this->depot($this->exiger($reponse)));
    }

    public function retirer(InstructionPaiement $instruction): void
    {
        $this->appeler('delete', "/v1/payouts/{$instruction->reference_prestataire}");
    }

    public function verifier(): void
    {
        $this->appeler('get', '/v1/payouts', ['per_page' => 1]);
    }

    public function lireNotification(Request $request): ?Notification
    {
        $corps = $request->getContent();
        if (! SignatureHorodatee::valide($corps, (string) $request->header('X-FEDAPAY-SIGNATURE'), $this->connexion->secret_webhook)) {
            return null;
        }
        $e = json_decode($corps, true);
        $e = is_array($e) ? $e : [];
        // L'objet concerné, selon la forme du message : `entity` développé, ou son seul identifiant.
        $objet = is_array($e['entity'] ?? null) ? $e['entity'] : (is_array($e['object'] ?? null) ? $e['object'] : []);
        $id = $objet['id'] ?? $e['object_id'] ?? null;
        $texte = fn ($v, int $n) => is_scalar($v) ? Str::limit((string) $v, $n, '') : null;

        return new Notification(
            evenement: $texte($e['id'] ?? null, 100) ?? hash('sha256', $corps),
            nom: $texte($e['name'] ?? $e['type'] ?? null, 100) ?? 'inconnu',
            referencePrestataire: $texte($id, 80),
            reference: $texte($objet['merchant_reference'] ?? null, 40),
        );
    }

    private function parReference(string $reference): ?string
    {
        $reponse = $this->envoyer('get', "/v1/payouts/merchant/{$reference}");
        if ($reponse->status() === 404) {
            return null;
        }
        $id = $this->depot($this->exiger($reponse))['id'] ?? null;

        return $id === null ? null : (string) $id;
    }

    /** @param  array<string,mixed>  $depot */
    private function interpreter(array $depot): Reponse
    {
        $statut = match ($depot['status'] ?? null) {
            'sent' => Reponse::REUSSIE,
            'failed', 'canceled', 'declined' => Reponse::ECHOUEE,
            'pending' => Reponse::EN_ATTENTE,
            default => Reponse::EN_COURS,
        };

        return new Reponse(
            $statut,
            is_numeric($depot['amount'] ?? null) ? (int) $depot['amount'] : null,
            isset($depot['reference']) ? Str::limit((string) $depot['reference'], 60, '') : null,
            $statut === Reponse::ECHOUEE ? Str::limit((string) ($depot['last_error_message'] ?? $depot['last_error_code'] ?? 'Dépôt refusé par le prestataire.'), 400) : null,
        );
    }

    /** Un dépôt arrive seul (`v1/payout`) ou en liste après un envoi, avec ou sans enveloppe selon la page de documentation. */
    private function depot(Response $reponse): array
    {
        $json = $reponse->json();
        $depot = is_array($json) ? ($json['v1/payout'] ?? $json['v1/payouts'][0] ?? $json['payouts'][0] ?? $json[0] ?? $json) : null;

        return is_array($depot) ? $depot : throw new PrestataireInjoignable('Réponse illisible du prestataire.');
    }

    private function appeler(string $methode, string $chemin, array $donnees = []): Response
    {
        return $this->exiger($this->envoyer($methode, $chemin, $donnees));
    }

    private function envoyer(string $methode, string $chemin, array $donnees = []): Response
    {
        try {
            return Http::baseUrl((string) config("paiement.prestataires.FEDAPAY.adresses.{$this->connexion->environnement}"))
                ->withToken((string) $this->connexion->cle_api)->acceptJson()->asJson()->withoutRedirecting()
                ->connectTimeout(config('paiement.delai_connexion'))->timeout(config('paiement.delai_reponse'))
                ->{$methode}($chemin, $donnees);
        } catch (ConnectionException) {
            throw new PrestataireInjoignable('Le prestataire n’a pas répondu à temps.');
        }
    }

    /** Un refus n'est certain que sur une erreur du CLIENT ; tout le reste laisse l'issue inconnue. */
    private function exiger(Response $reponse): Response
    {
        if ($reponse->successful()) {
            return $reponse;
        }
        $code = $reponse->status();
        if ($code < 400 || $code >= 500 || in_array($code, [408, 409, 423, 425, 429], true)) {
            throw new PrestataireInjoignable("Le prestataire a répondu par une erreur ({$code}).");
        }
        $message = $reponse->json('message');

        throw new PrestataireRefus(match ($code) {
            401 => 'Clé refusée par le prestataire.',
            403 => 'Accès refusé par le prestataire (droits de la clé, ou adresse IP du serveur non autorisée).',
            default => is_string($message) && $message !== '' ? Str::limit($message, 400) : "Demande refusée par le prestataire ({$code}).",
        });
    }
}
