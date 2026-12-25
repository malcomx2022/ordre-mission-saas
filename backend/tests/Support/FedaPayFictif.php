<?php

namespace Tests\Support;

use App\Services\Paiement\Prestataires\SignatureHorodatee;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * FedaPay simulé d'après sa documentation, qui COMPTE l'argent sorti. Le pire y est supposé :
 * un second envoi du même dépôt paierait une seconde fois.
 */
final class FedaPayFictif
{
    /** @var array<int,array<string,mixed>> */
    public array $depots = [];

    /** @var list<array{telephone:string,montant:int}> argent réellement sorti */
    public array $sorties = [];

    /** @var list<string> « METHODE chemin » */
    public array $appels = [];

    /** @var array<string,list<string>> étape (creer|envoyer|lire) => pannes à venir : avant | apres | <code HTTP> */
    public array $pannes = [];

    /** Statut pris par un dépôt envoyé. */
    public string $issue = 'sent';

    public static function installer(): self
    {
        $f = new self;
        Http::preventStrayRequests();
        Http::fake(['*fedapay.com/*' => fn (Request $r) => $f->repondre($r)]);

        return $f;
    }

    public function total(string $telephone): int
    {
        return array_sum(array_column(array_filter($this->sorties, fn ($s) => str_ends_with($s['telephone'], $telephone)), 'montant'));
    }

    /** @return array{0:string,1:string} corps et signature d'une notification */
    public function notification(string $evenement, array $depot, string $secret): array
    {
        $corps = json_encode(['id' => $evenement, 'name' => 'payout.sent', 'object' => 'event', 'entity' => $depot]);

        return [$corps, SignatureHorodatee::signer($corps, $secret)];
    }

    private function repondre(Request $r): mixed
    {
        $chemin = parse_url($r->url(), PHP_URL_PATH);
        $this->appels[] = "{$r->method()} {$chemin}";
        if (! $r->hasHeader('Authorization', 'Bearer sk_sandbox_bonne')) {
            return Http::response(['message' => 'Non autorisé'], 401);
        }
        $etape = match (true) {
            $r->method() === 'POST' => 'creer', $r->method() === 'PUT' => 'envoyer', $r->method() === 'DELETE' => 'retirer', default => 'lire',
        };
        $this->pannes[$etape] ??= [];
        $panne = array_shift($this->pannes[$etape]);
        if ($panne === 'avant') {
            throw new ConnectionException('timeout');
        }
        if ($panne !== null && $panne !== 'apres') {
            return Http::response(['message' => 'Refus simulé'], (int) $panne);
        }
        $reponse = $this->{$etape}($r, $chemin);
        if ($panne === 'apres') {
            throw new ConnectionException('timeout');       // traité, mais la réponse se perd
        }

        return $reponse;
    }

    private function creer(Request $r): mixed
    {
        $id = count($this->depots) + 1;
        $this->depots[$id] = ['id' => $id, 'reference' => "FP{$id}", 'status' => 'pending', 'amount' => $r['amount'], 'mode' => $r['mode'],
            'merchant_reference' => $r['merchant_reference'], 'telephone' => $r['customer']['phone_number']['number']];

        return Http::response(['v1/payout' => $this->depots[$id]], 201);
    }

    private function envoyer(Request $r): mixed
    {
        $id = $r['payouts'][0]['id'];
        $this->depots[$id]['status'] = $issue = str_ends_with($this->depots[$id]['telephone'], '0197000013') ? 'failed' : $this->issue;
        if ($issue === 'failed') {
            $this->depots[$id]['last_error_message'] = 'Compte inactif';
        } else {
            $this->sorties[] = ['telephone' => $this->depots[$id]['telephone'], 'montant' => $this->depots[$id]['amount']];
        }

        return Http::response(['v1/payouts' => [$this->depots[$id]]]);
    }

    private function retirer(Request $r, string $chemin): mixed
    {
        unset($this->depots[(int) basename($chemin)]);

        return Http::response('', 204);
    }

    private function lire(Request $r, string $chemin): mixed
    {
        if ($chemin === '/v1/payouts') {
            return Http::response(['v1/payouts' => array_values($this->depots)]);
        }
        $cle = basename($chemin);
        $d = str_contains($chemin, '/merchant/') ? collect($this->depots)->firstWhere('merchant_reference', $cle) : ($this->depots[(int) $cle] ?? null);

        return $d === null ? Http::response(['message' => 'Introuvable'], 404) : Http::response(['v1/payout' => $d]);
    }
}
