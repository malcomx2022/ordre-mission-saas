<?php

namespace App\Services\Paiement;

use App\Models\Mission;
use App\Support\Pays;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Liste de paiement neutre (.xlsx), pour un opérateur dont aucun fichier réel n'a encore été
 * validé dans ce pays. Elle se recopie dans l'espace professionnel de l'opérateur ; elle ne se
 * présente pas comme son format de dépôt.
 */
class ListeFileGenerator extends FileGenerator
{
    private const ENTETE = ['Numéro international', 'Numéro national', 'Bénéficiaire', 'Montant', 'Devise', 'Motif', 'Référence'];

    public function __construct(private readonly string $operateur) {}

    protected function operateur(): string
    {
        return $this->operateur;
    }

    protected function construireFichier(Mission $mission, string $tranche, Collection $versements): array
    {
        $classeur = new Spreadsheet;
        $feuille = $classeur->getActiveSheet()->setTitle('Paiements');
        foreach (self::ENTETE as $i => $titre) {
            $feuille->setCellValueExplicit([$i + 1, 1], $titre, DataType::TYPE_STRING);
        }
        $ligne = 1;
        foreach ($versements as $v) {
            $agent = $v->ordreMission->agent;
            $ligne++;
            $textes = [1 => $this->msisdn($v->telephone), 2 => $v->telephone, 3 => $this->libelle($agent->nom, $agent->prenoms, ''), 5 => Pays::devise(), 6 => $this->libelle('MISSION', '', $mission->objet), 7 => $v->ordreMission->reference_om];
            foreach ($textes as $colonne => $texte) {
                $feuille->setCellValueExplicit([$colonne, $ligne], (string) $texte, DataType::TYPE_STRING);
            }
            $feuille->setCellValue([4, $ligne], (int) $v->montant);
        }

        $nom = $this->nomFichier("{$mission->objet} {$this->operateur}", $tranche, 'xlsx', $this->sequence);
        $chemin = "paiements/{$mission->id}/{$nom}";
        Storage::disk('local')->makeDirectory("paiements/{$mission->id}");
        (new Xlsx($classeur))->save(Storage::disk('local')->path($chemin));
        $classeur->disconnectWorksheets();

        return ['chemin' => $chemin, 'nom_fichier' => $nom, 'nb_lignes' => $versements->count(), 'montant_total' => (int) $versements->sum('montant')];
    }
}
