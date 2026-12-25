<?php

namespace Database\Factories;

use App\Models\OmPreuve;
use App\Models\OrdreMission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Preuve de mission (sans fichier réel sur le disque : suffisante pour les
 * règles de paiement ; les tests du fichier passent par l'API de dépôt).
 *
 * @extends Factory<OmPreuve>
 */
class OmPreuveFactory extends Factory
{
    protected $model = OmPreuve::class;

    public function definition(): array
    {
        return [
            'ordre_mission_id' => OrdreMission::factory(),
            'depot' => 'DEP-'.now()->format('Y').'-'.str_pad((string) fake()->unique()->numberBetween(1, 99999), 5, '0', STR_PAD_LEFT),
            'source' => OmPreuve::SOURCE_AGENT,
            'statut' => OmPreuve::SOUMISE,
            'nom_original' => 'attestation.pdf',
            'chemin' => 'preuves/test/attestation.pdf',
            'mime' => 'application/pdf',
            'taille' => 1024,
            'empreinte' => hash('sha256', fake()->uuid()),
            'reference' => null,
        ];
    }

    public function acceptee(): static
    {
        return $this->state(fn () => [
            'statut' => OmPreuve::ACCEPTEE,
            'verifiee_le' => now(),
            'verifiee_par_nom' => 'Comptabilité',
        ]);
    }

    public function refusee(string $motif = 'Pièce illisible, merci de redéposer.'): static
    {
        return $this->state(fn () => ['statut' => OmPreuve::REFUSEE, 'motif_refus' => $motif]);
    }
}
