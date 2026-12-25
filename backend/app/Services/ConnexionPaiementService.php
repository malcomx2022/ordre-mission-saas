<?php

namespace App\Services;

use App\Models\ConnexionPaiement;
use App\Models\InstructionPaiement;
use App\Models\User;
use App\Services\Paiement\Prestataires\PrestataireInjoignable;
use App\Services\Paiement\Prestataires\PrestataireRefus;
use App\Services\Paiement\Prestataires\Prestataires;
use App\Services\Paiement\Prestataires\Reponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Compte de l'organisation chez un prestataire : ses clés, ce qu'il paie, et s'il est actif. */
class ConnexionPaiementService
{
    /** @param  array{environnement:string, operateurs:list<string>, actif:bool, double_controle:bool, cle_api?:?string, secret_webhook?:?string}  $data */
    public function enregistrer(string $prestataire, array $data, User $user): ConnexionPaiement
    {
        $c = ConnexionPaiement::firstOrNew(['prestataire' => $prestataire]);
        // Champ laissé vide : le secret enregistré reste.
        $secrets = array_filter(['cle_api' => $data['cle_api'] ?? null, 'secret_webhook' => $data['secret_webhook'] ?? null], fn ($v) => filled($v));
        $cleChange = isset($secrets['cle_api']) && $secrets['cle_api'] !== $c->cle_api;
        $enSuspens = $c->exists ? InstructionPaiement::where('connexion_id', $c->id)->enSuspens() : null;

        if ($data['environnement'] !== $c->environnement && $enSuspens?->clone()->exists()) {
            throw ValidationException::withMessages(['environnement' => ['Des paiements sont en suspens sur ce compte : attendez leur issue avant d’en changer.']]);
        }
        $c->fill(array_diff_key($data, ['cle_api' => 1, 'secret_webhook' => 1]) + $secrets);
        $this->exigerCoherente($c);
        if ($c->actif) {
            app(AbonnementService::class)->exigerModule('PAIEMENT_PRESTATAIRE');
        }

        // Un autre compte ne connaît pas nos paiements en suspens : il les dirait introuvables.
        $temoin = $cleChange ? $enSuspens?->clone()->whereNotNull('reference_prestataire')->latest('id')->first() : null;
        if ($temoin !== null) {
            $reponse = $this->interroger(fn () => Prestataires::connecteur($c)->consulter($temoin), 'cle_api');
            if ($reponse->statut === Reponse::INTROUVABLE) {
                throw ValidationException::withMessages(['cle_api' => ['Cette clé est celle d’un autre compte : des paiements sont en suspens sur le compte actuel.']]);
            }
        }
        if ($cleChange || $c->isDirty('environnement')) {
            $c->verifiee_le = null;
        }
        if ($c->actif && $c->verifiee_le === null) {
            $this->interroger(fn () => Prestataires::connecteur($c)->verifier(), 'cle_api');
            $c->verifiee_le = now();
        }

        return DB::transaction(function () use ($c, $user, $secrets) {
            $c->save();
            AuditService::log($user, 'UPDATE_CONNEXION_PAIEMENT', 'connexion_paiement', $c->id,
                $c->only(['prestataire', 'environnement', 'operateurs', 'actif', 'double_controle']) + ['secrets_changes' => array_keys($secrets)]);

            return $c;
        });
    }

    public function verifier(ConnexionPaiement $c, User $user): ConnexionPaiement
    {
        $this->interroger(fn () => Prestataires::connecteur($c)->verifier(), 'cle_api');
        $c->update(['verifiee_le' => now()]);
        AuditService::log($user, 'VERIFY_CONNEXION_PAIEMENT', 'connexion_paiement', $c->id, ['prestataire' => $c->prestataire]);

        return $c;
    }

    private function exigerCoherente(ConnexionPaiement $c): void
    {
        $erreurs = [];
        if ($c->environnement === 'TEST' && ! Prestataires::testsAutorises()) {
            $erreurs['environnement'] = ['Les comptes d’essai ne sont pas admis sur cette plateforme : un paiement d’essai solderait un ordre sans verser d’argent.'];
        }
        if ($c->prestataire === 'SIMULATION' && $c->environnement === 'REEL') {
            $erreurs['environnement'] = ['La simulation ne verse aucun argent : elle reste en essai.'];
        }
        if ($c->prestataire === 'FEDAPAY' && preg_match('/^sk_(sandbox|live)/', (string) $c->cle_api, $m) && ($m[1] === 'live') !== ($c->environnement === 'REEL')) {
            $erreurs['cle_api'] = [$m[1] === 'live' ? 'Cette clé paie réellement : choisissez l’environnement réel.' : 'Cette clé est une clé d’essai : choisissez l’environnement d’essai.'];
        }
        if ($c->actif) {
            if ($c->prestataire !== 'SIMULATION' && blank($c->cle_api)) {
                $erreurs['cle_api'] = ['Saisissez la clé secrète avant d’activer.'];
            }
            if (blank($c->secret_webhook) && $c->prestataire !== 'SIMULATION') {
                $erreurs['secret_webhook'] = ['Saisissez le secret des notifications avant d’activer.'];
            }
            if ($c->operateurs === []) {
                $erreurs['operateurs'] = ['Choisissez au moins un opérateur.'];
            }
            foreach (ConnexionPaiement::where('actif', true)->where('prestataire', '!=', $c->prestataire)->get() as $autre) {
                if ($communs = array_intersect($c->operateurs, $autre->operateurs)) {
                    $erreurs['operateurs'] = [implode(', ', $communs)." est déjà payé par {$autre->libelle()} : un opérateur n’a qu’un prestataire actif."];
                }
            }
        }
        if ($erreurs !== []) {
            throw ValidationException::withMessages($erreurs);
        }
    }

    /**
     * @template T
     *
     * @param  callable():T  $appel
     * @return T
     */
    private function interroger(callable $appel, string $champ): mixed
    {
        try {
            return $appel();
        } catch (PrestataireInjoignable|PrestataireRefus $e) {
            throw ValidationException::withMessages([$champ => [$e->getMessage()]]);
        }
    }
}
