<?php

/*
|--------------------------------------------------------------------------
| Circuit de validation des ordres de mission
|--------------------------------------------------------------------------
| Le circuit à trois signatures (contrôle → visa DAF → validation DG) se joue
| sur l'ÉTAT de paiement de la mission (App\Services\EtatPaiementService), pas
| OM par OM. La validation OM par OM est une voie de repli en UNE étape
| (IMPORTE → VALIDE) réservée aux missions sans état (reprise de données).
| Cf. docs/circuits-validation.md.
*/

return [

    /*
    | Interdire au même utilisateur de porter deux signatures d'un même état.
    | Une double signature par une seule personne vide le contrôle de sa substance ;
    | la règle s'applique aussi au SUPER_ADMIN.
    */
    'separation_des_taches' => env('WORKFLOW_SEPARATION_TACHES', true),

    /*
    | Validation OM par OM (repli des missions SANS état de paiement) : une seule
    | signature (CONTROLEUR, om.valider) rend l'OM payable, sans visa DAF ni
    | validation DG. Utile à une reprise de données ; sur une installation neuve,
    | la désactiver (false) impose le circuit à trois signatures de l'état à toute
    | mission. Le rejet motivé d'un OM avant tout état reste possible. Revue du 07/12/2026.
    */
    'validation_par_om' => env('WORKFLOW_VALIDATION_PAR_OM', true),

];
