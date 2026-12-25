<?php

namespace App\Services;

use App\Models\Demande;
use App\Models\DocumentEmis;
use App\Models\ModeleOmVersion;
use App\Models\OrdreMission;
use App\Models\TypePriseEnCharge;
use App\Models\ZoneGeographique;
use App\Support\CategorieIndice;
use App\Support\CodeQr;
use App\Support\Compteur;
use App\Support\Pays;
use App\Support\PdfAssets;
use App\Support\Workflow;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Ordres de mission ÉMIS par la plateforme.
 *
 * Un document émis est une copie figée et scellée de ce qui a été autorisé : changer ensuite
 * une fiche, un libellé ou le modèle ne le réécrit pas. Une modification passe par un avenant,
 * qui émet la version suivante et remplace la précédente. Son QR code mène à une page
 * publique qui dit seulement si le document est valide.
 */
class DocumentService
{
    /** Référence suivante selon la numérotation du modèle. À appeler dans la transaction de création. */
    public function reference(ModeleOmVersion $version): string
    {
        $o = PdfAssets::identite();
        $gabarit = strtr($version->contenu['numerotation'], [
            '{SIGLE}' => Str::upper($o->sigle ?: $o->code), '{ANNEE}' => now()->format('Y'), '{MOIS}' => now()->format('m'),
        ]);
        do {
            // Un compteur par gabarit résolu : la numérotation repart à 1 avec l'année (ou le mois).
            $numero = Compteur::suivant('om:'.sha1($gabarit));
            $reference = str_replace('{NUMERO}', str_pad((string) $numero, 4, '0', STR_PAD_LEFT), $gabarit);
        } while (OrdreMission::where('reference_om', $reference)->exists());   // déjà prise par un ordre repris

        return $reference;
    }

    /** Émet la version suivante du document d'un ordre et remplace celle en vigueur. */
    public function emettre(OrdreMission $ordre, Demande $demande, ModeleOmVersion $modele): DocumentEmis
    {
        $precedent = $ordre->documents()->first();
        if ($precedent?->statut === 'VALIDE') {
            $precedent->update(['statut' => 'REMPLACE', 'retire_le' => now(), 'motif_retrait' => $demande->motif]);
        }

        $version = ($precedent?->version ?? 0) + 1;
        $code = strtoupper(bin2hex(random_bytes(10)));
        $donnees = $this->donnees($ordre, $demande, $modele, $version);

        return DocumentEmis::create([
            'ordre_mission_id' => $ordre->id,
            'modele_version_id' => $modele->id,
            'version' => $version,
            'code' => $code,
            'donnees' => $donnees,
            'sceau' => $this->sceller($code, $version, $donnees),
            'emis_le' => now(),
        ]);
    }

    /** L'ordre est rejeté ou annulé : son document n'autorise plus rien. */
    public function revoquer(OrdreMission $ordre, string $motif): void
    {
        DocumentEmis::where('ordre_mission_id', $ordre->id)->where('statut', 'VALIDE')
            ->update(['statut' => 'REVOQUE', 'retire_le' => now(), 'motif_retrait' => $motif]);
    }

    public function intact(DocumentEmis $document): bool
    {
        return hash_equals($document->sceau, $this->sceller($document->code, $document->version, $document->donnees));
    }

    /** Contenu du PDF : produit à la première demande, puis toujours le même fichier. */
    public function pdf(DocumentEmis $document): string
    {
        abort_unless($this->intact($document), 409, 'Ce document ne correspond plus à son scellé : il n’est pas délivré. Prévenez votre administrateur.');

        $disque = Storage::disk('local');
        if ($document->chemin !== null && $disque->exists($document->chemin)) {
            $contenu = (string) $disque->get($document->chemin);
            if (hash_equals((string) $document->empreinte, hash('sha256', $contenu))) {
                return $contenu;
            }
        }

        $contenu = $this->rendre($document->donnees, $this->adresse($document), $document->sceau);
        $chemin = "ordres-emis/{$document->ordre_mission_id}/v{$document->version}-{$document->code}.pdf";
        $disque->put($chemin, $contenu);
        $document->update(['chemin' => $chemin, 'empreinte' => hash('sha256', $contenu)]);

        return $contenu;
    }

    /** Aperçu d'un modèle avec des données fictives : filigrane, aucun code de vérification. */
    public function apercu(array $contenu): string
    {
        $jour = fn (int $n) => now()->addDays($n)->format('d/m/Y');

        return $this->rendre([
            'modele' => $contenu,
            'reference' => strtr($contenu['numerotation'], ['{SIGLE}' => PdfAssets::identite()->sigle ?: 'SIGLE', '{ANNEE}' => now()->format('Y'), '{MOIS}' => now()->format('m'), '{NUMERO}' => '0000']),
            'version' => 1, 'motif' => null, 'emis_le' => $jour(0),
            'beneficiaire' => ['nom' => 'Nom Prénom', 'matricule' => 'MAT-000', 'grade' => 'Fonction', 'categorie' => 'Catégorie', 'role' => 'Participant'],
            'mission' => ['objet' => 'Objet de la mission', 'contexte' => 'Contexte de la mission', 'destination' => 'Destination', 'zone' => 'Zone', 'du' => $jour(7), 'au' => $jour(9), 'nb_jours' => 3, 'autres' => ['Autre Participant']],
            'etapes' => [['lieu' => 'Première étape', 'du' => $jour(7), 'au' => $jour(8), 'activites' => 'Activités prévues', 'contact' => 'Contact sur place'], ['lieu' => 'Deuxième étape', 'du' => $jour(9), 'au' => $jour(9), 'activites' => 'Restitution', 'contact' => null]],
            'livrables' => [['intitule' => 'Livrable attendu', 'echeance' => $jour(14)]],
            'logistique' => ['moyen_transport' => 'Véhicule de service', 'vehicule' => 'Véhicule', 'projet' => 'Projet', 'bailleur' => 'Bailleur', 'centre_cout' => 'Centre de coûts', 'tiers' => false],
            'indemnites' => ['type' => 'Journée complète', 'nb_jours' => 3, 'transport' => 0, 'total' => 0],
            'visas' => [['libelle' => 'Étape du circuit', 'nom' => 'Approbateur', 'fonction' => 'Fonction', 'pour' => null, 'le' => $jour(0), 'code' => '0000-0000-0000']],
        ], null, null);
    }

    /** Adresse publique portée par le QR code. */
    public function adresse(DocumentEmis $document): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/verifier/'.PdfAssets::identite()->code.'/'.$document->code;
    }

    /** @return array<string,mixed> */
    private function donnees(OrdreMission $ordre, Demande $demande, ModeleOmVersion $modele, int $version): array
    {
        $ordre->loadMissing('agent');
        $mission = $ordre->mission()->with(['projet.bailleur', 'centreCout', 'vehicule', 'etapes', 'livrables', 'ordresMission.agent'])->first();
        $date = fn ($d) => $d?->format('d/m/Y');
        $actifs = $mission->ordresMission->whereNotIn('statut', ['REJETE', 'ANNULE']);

        return [
            'modele' => $modele->contenu + ['nom' => $modele->modele->nom, 'version' => $modele->version],
            'reference' => $ordre->reference_om,
            'version' => $version,
            'motif' => $demande->estAvenant() ? $demande->motif : null,
            'demande' => $demande->numero,
            'emis_le' => now()->format('d/m/Y'),
            'beneficiaire' => [
                'nom' => $ordre->agent->nom_complet, 'matricule' => $ordre->agent->matricule, 'grade' => $ordre->agent->grade,
                'categorie' => CategorieIndice::libelle($ordre->categorie),
                'role' => $ordre->role === 'CAV' ? 'Conducteur' : 'Participant',
            ],
            'mission' => [
                'objet' => $mission->objet, 'contexte' => $demande->contexte, 'destination' => $mission->destination,
                'zone' => ZoneGeographique::libellePour($mission->zone_code),
                'du' => $date($mission->date_depart), 'au' => $date($mission->date_retour), 'nb_jours' => (int) $ordre->nb_jours,
                'autres' => $actifs->where('id', '!=', $ordre->id)->map(fn ($o) => $o->agent->nom_complet)->values()->all(),
            ],
            'etapes' => $mission->etapes->map(fn ($e) => [
                'lieu' => $e->lieu, 'du' => $date($e->date_arrivee), 'au' => $date($e->date_depart), 'activites' => $e->activites,
                'contact' => trim(implode(' — ', array_filter([$e->contact_nom, $e->contact_telephone]))) ?: null,
            ])->all(),
            'livrables' => $mission->livrables->map(fn ($l) => ['intitule' => $l->intitule, 'echeance' => $date($l->echeance)])->all(),
            'logistique' => [
                'moyen_transport' => $ordre->moyen_transport, 'vehicule' => $mission->vehicule ? "{$mission->vehicule->libelle} ({$mission->vehicule->code})" : null,
                'projet' => $mission->projet?->libelle, 'bailleur' => $mission->projet?->bailleur?->libelle, 'centre_cout' => $mission->centreCout?->libelle,
                'tiers' => (bool) $mission->prise_en_charge_tiers,
            ],
            'indemnites' => [
                'type' => TypePriseEnCharge::where('code', $ordre->type_prise_en_charge)->value('libelle') ?? $ordre->type_prise_en_charge,
                'nb_jours' => (int) $ordre->nb_jours, 'transport' => (int) $ordre->montant_transport, 'total' => (int) $ordre->montant_total, 'devise' => Pays::devise(),
            ],
            'visas' => $demande->approbations()->where('tour', $demande->tour)->where('statut', 'APPROUVEE')->get()->map(fn ($a) => [
                'libelle' => $a->libelle, 'nom' => $a->decidee_par_nom, 'fonction' => $a->decidee_par_fonction, 'pour' => $a->pour_nom,
                'le' => Pays::heure($a->decidee_le), 'code' => Workflow::codeVerification($a->sceau),
            ])->all(),
        ];
    }

    private function rendre(array $donnees, ?string $adresse, ?string $sceau): string
    {
        $pdf = Pdf::loadView('pdf.ordre-emis', $donnees + [
            'qr' => $adresse ? CodeQr::dataUri($adresse, 180) : null,
            'adresse' => $adresse,
            'controle' => Workflow::codeVerification($sceau),
        ])->setPaper('A4')->setOption(['defaultFont' => 'DejaVu Sans']);

        return $pdf->output();
    }

    private function sceller(string $code, int $version, array $donnees): string
    {
        // PostgreSQL (jsonb) ne conserve pas l'ordre des clés : forme canonique avant calcul.
        $trier = function (array $a) use (&$trier): array {
            if (! array_is_list($a)) {
                ksort($a);
            }

            return array_map(fn ($v) => is_array($v) ? $trier($v) : $v, $a);
        };

        return hash_hmac('sha256', $code.'|'.$version.'|'.json_encode($trier($donnees), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), (string) config('app.key'));
    }
}
