<?php

namespace App\Console\Commands;

use App\Models\Agent;
use App\Models\ConnexionPaiement;
use App\Models\InstructionPaiement;
use App\Models\OrdreMission;
use App\Models\Versement;
use App\Services\Paiement\Prestataires\ConnecteurFedaPay;
use App\Services\Paiement\Prestataires\PrestataireInjoignable;
use App\Services\Paiement\Prestataires\PrestataireRefus;
use App\Services\Paiement\Prestataires\Reponse;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/**
 * Éprouve le connecteur FedaPay contre le bac à sable de FedaPay, sans rien écrire en base.
 * Les bénéficiaires sont fictifs. La clé se lit dans l'environnement, jamais en argument :
 * elle resterait dans l'historique du terminal.
 */
class HomologuerPrestataire extends Command
{
    protected $signature = 'paiement:homologuer {--montant=100} {--attente=60 : Secondes laissées à un dépôt pour aboutir}';

    protected $description = 'Éprouver le connecteur FedaPay sur son bac à sable (clé dans FEDAPAY_CLE_ESSAI)';

    /** Numéros que le bac à sable dit payer ; tout autre échoue. */
    private const PAYE = '0164000001';

    private const REFUSE = '0197000013';

    private int $ecarts = 0;

    private ConnecteurFedaPay $connecteur;

    private string $cle;

    public function handle(): int
    {
        $this->cle = (string) getenv('FEDAPAY_CLE_ESSAI');
        if (! str_starts_with($this->cle, 'sk_sandbox')) {
            $this->error('Placez la clé secrète d’ESSAI (sk_sandbox…) dans FEDAPAY_CLE_ESSAI. Une clé réelle est refusée : elle paierait.');

            return self::FAILURE;
        }
        $this->connecteur = new ConnecteurFedaPay((new ConnexionPaiement)->forceFill(['prestataire' => 'FEDAPAY', 'environnement' => 'TEST', 'cle_api' => $this->cle]));

        try {
            $this->derouler();
        } catch (PrestataireInjoignable|PrestataireRefus $e) {
            $this->controle('échange interrompu : '.$e->getMessage(), false);
        }
        $this->newLine();
        $this->ecarts === 0 ? $this->info('Connecteur conforme sur le bac à sable.') : $this->error("{$this->ecarts} écart(s) : ne payez pas en réel.");

        return $this->ecarts === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function derouler(): void
    {
        $this->connecteur->verifier();
        $this->controle('la clé est acceptée', true);

        $paye = $this->instruction(self::PAYE);
        $this->controle('une référence inconnue est dite introuvable', $this->connecteur->consulter($paye)->statut === Reponse::INTROUVABLE);

        $paye->reference_prestataire = $this->connecteur->preparer($paye);
        $r = $this->connecteur->consulter($paye);
        $this->controle('le dépôt créé attend, au bon montant', $r->statut === Reponse::EN_ATTENTE && $r->montant === $paye->montant, $this->brut($paye));
        $this->controle('préparer de nouveau rend le même dépôt', $this->connecteur->preparer($paye) === $paye->reference_prestataire);

        $this->connecteur->ordonner($paye);
        $r = $this->issue($paye);
        $this->controle('un dépôt accepté est lu comme payé', $r->statut === Reponse::REUSSIE && $r->montant === $paye->montant && $r->referenceOperateur !== null, $this->brut($paye));

        $refuse = $this->instruction(self::REFUSE);
        $refuse->reference_prestataire = $this->connecteur->preparer($refuse);
        try {
            $this->connecteur->ordonner($refuse);
            $r = $this->issue($refuse);
            $this->controle('un dépôt refusé est lu comme échoué, avec son motif', $r->statut === Reponse::ECHOUEE, $this->brut($refuse));
        } catch (PrestataireRefus $e) {
            $this->controle('un dépôt refusé l’est dès l’envoi', $this->connecteur->consulter($refuse)->statut !== Reponse::REUSSIE, $e->getMessage());
        }

        $retire = $this->instruction(self::PAYE);
        $retire->reference_prestataire = $this->connecteur->preparer($retire);
        $this->connecteur->retirer($retire);
        $this->controle('un dépôt retiré ne peut plus partir', in_array($this->connecteur->consulter($retire)->statut, [Reponse::INTROUVABLE, Reponse::ECHOUEE], true), $this->brut($retire));

        // L'application ne fait jamais ces deux appels. On relève ce qu'ils feraient, la documentation étant muette.
        $this->newLine();
        $this->line('À relever (sans incidence sur l’application) :');
        $second = $this->appel()->put('/v1/payouts/start', ['payouts' => [['id' => (int) $paye->reference_prestataire]]]);
        $this->line("  second envoi du dépôt payé : HTTP {$second->status()} ".Str::limit($this->motif($second->json()), 200));
        $this->line('  état ensuite : '.$this->brut($paye));
    }

    /** Relit jusqu'à une issue, comme le suivi de l'application. */
    private function issue(InstructionPaiement $i): Reponse
    {
        $fin = now()->addSeconds((int) $this->option('attente'));
        do {
            $r = $this->connecteur->consulter($i);
            if (in_array($r->statut, [Reponse::REUSSIE, Reponse::ECHOUEE], true)) {
                return $r;
            }
            if ((int) $this->option('attente') > 0) {
                Sleep::for(3)->seconds();
            }
        } while (now()->lt($fin));

        return $r;
    }

    private function instruction(string $telephone): InstructionPaiement
    {
        $reference = 'HOMOL-'.Str::upper(Str::random(16));
        $om = (new OrdreMission)->forceFill(['reference_om' => $reference])->setRelation('agent', (new Agent)->forceFill(['nom' => 'ESSAI', 'prenoms' => 'Homologation']));

        return (new InstructionPaiement)
            ->forceFill(['reference' => $reference, 'montant' => (int) $this->option('montant'), 'devise' => 'XOF', 'operateur' => 'MTN', 'telephone' => $telephone])
            ->setRelation('versement', (new Versement)->setRelation('ordreMission', $om));
    }

    private function appel()
    {
        return Http::baseUrl((string) config('paiement.prestataires.FEDAPAY.adresses.TEST'))->withToken($this->cle)->acceptJson()->asJson()->withoutRedirecting()->timeout(20);
    }

    /** Statut et erreur tels que FedaPay les écrit : ce sont eux que la documentation laisse dans le vague. */
    private function brut(InstructionPaiement $i): string
    {
        $r = $this->appel()->get("/v1/payouts/{$i->reference_prestataire}");

        return "HTTP {$r->status()} ".$this->motif($r->json());
    }

    private function motif(mixed $json): string
    {
        $json = is_array($json) ? $json : [];
        $d = $json['v1/payout'] ?? $json['v1/payouts'][0] ?? $json['payouts'][0] ?? $json[0] ?? $json;

        return (string) json_encode(array_intersect_key(is_array($d) ? $d : [], array_flip(['status', 'mode', 'amount', 'last_error_code', 'last_error_message', 'message', 'errors'])), JSON_UNESCAPED_UNICODE);
    }

    private function controle(string $libelle, bool $ok, string $detail = ''): void
    {
        $this->ecarts += $ok ? 0 : 1;
        $this->line(($ok ? '  [OK] ' : '  [ÉCART] ').$libelle.($detail !== '' ? "  {$detail}" : ''));
    }
}
