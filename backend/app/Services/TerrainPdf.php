<?php

namespace App\Services;

use App\Models\Mission;
use App\Models\OrdreMission;
use App\Models\User;
use App\Models\VisaAccueil;
use App\Support\Langue;
use App\Support\Pays;
use App\Support\Workflow;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;

/** Attestations de passage et synthèse du dossier. Aucune coordonnée GPS n'y figure. */
class TerrainPdf
{
    private const METHODES = ['POSITION' => 'Position', 'QR' => 'Code sur place', 'VISA' => 'Visa d’accueil', 'DECLARATION' => 'Pièce examinée', 'EXCEPTION' => 'Validation exceptionnelle'];

    public function attestation(OrdreMission $ordre, Collection $passages, User $auteur): string
    {
        return $this->rendre('pdf.attestation-passage', [
            'mission' => $ordre->mission, 'reference' => $ordre->reference_om, 'personnes' => [$ordre->agent->nom_complet], 'vierge' => false,
            'passages' => $passages->map(fn ($p) => [
                'sens' => $p->sens === 'ARRIVEE' ? 'Arrivée' : 'Départ', 'date' => $p->date_passage->format('d/m/Y'), 'lieu' => $p->lieu, 'moyen' => self::METHODES[$p->methode],
                'par' => $p->decide_par_nom ?? $p->visa?->signataire_nom,
            ])->all(),
            'pied' => 'Établie le '.Pays::heure(now(), 'd/m/Y à H:i')." par {$auteur->name}, d’après les passages constatés dans l’application.", 'controle' => null,
        ]);
    }

    public function visa(VisaAccueil $visa, string $langue = 'fr'): string
    {
        $personnes = OrdreMission::with('agent')->whereIn('id', $visa->ordres)->orderBy('id')->get();
        $ligne = fn ($sens, $date) => $date ? [['sens' => $sens, 'date' => $date->format('d/m/Y'), 'lieu' => $visa->lieu, 'moyen' => 'Visa d’accueil', 'par' => "{$visa->signataire_nom}, {$visa->signataire_fonction}"]] : [];

        return $this->rendre('pdf.attestation-passage', [
            'langue' => $langue, 'mission' => $visa->mission, 'reference' => $personnes->pluck('reference_om')->implode(', '), 'personnes' => $personnes->map(fn ($o) => $o->agent->nom_complet)->all(), 'vierge' => false,
            'passages' => [...$ligne('Arrivée', $visa->arrivee), ...$ligne('Départ', $visa->depart)], 'observation' => $visa->observation,
            'pied' => Langue::dire('Signée en ligne le :le.', $langue, ['le' => Pays::heure($visa->signe_le)]), 'controle' => Workflow::codeVerification($visa->sceau),
        ]);
    }

    /** Formulaire à emporter : il se fait signer et tamponner là où il n'y a ni réseau ni GPS. */
    public function vierge(Mission $mission, OrdreMission $ordre, string $langue = 'fr'): string
    {
        return $this->rendre('pdf.attestation-passage', [
            'langue' => $langue, 'mission' => $mission, 'reference' => $ordre->reference_om, 'personnes' => [$ordre->agent->nom_complet], 'vierge' => true, 'passages' => [],
            'pied' => Langue::dire('À faire remplir sur place, puis à photographier et à joindre au passage dans l’application.', $langue), 'controle' => null,
        ]);
    }

    public function dossier(array $dossier): string
    {
        return $this->rendre('pdf.dossier', $dossier + ['methodes' => self::METHODES]);
    }

    private function rendre(string $vue, array $donnees): string
    {
        return Pdf::loadView($vue, $donnees)->setPaper('A4')->setOption(['defaultFont' => 'DejaVu Sans'])->output();
    }
}
