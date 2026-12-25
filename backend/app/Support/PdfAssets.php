<?php

namespace App\Support;

use App\Models\Organisation;
use App\Support\Organisations\Contexte;
use Illuminate\Support\Facades\Storage;

/**
 * Éléments communs des PDF : identité de l'organisation courante et paraphes.
 */
class PdfAssets
{
    /** Identité imprimée en tête de chaque document. */
    public static function identite(): Organisation
    {
        return Organisation::findOrFail(Contexte::exiger());
    }

    /** Couleur principale de l'organisation (titres et filets). */
    public static function couleur(): string
    {
        $couleur = (string) self::identite()->couleur;

        return preg_match('/^#[0-9A-Fa-f]{6}$/', $couleur) === 1 ? $couleur : Organisation::COULEUR;
    }

    /**
     * Data-URI base64 d'une image de signature stockée sur le disque PRIVÉ.
     *
     * L'image est embarquée dans le PDF plutôt que référencée par un chemin :
     * DomPDF n'accède ainsi à aucun fichier disque (isRemoteEnabled reste désactivé)
     * et la signature ne transite jamais par une URL publique.
     *
     * Retourne null si le chemin est vide, hors du dossier autorisé, introuvable
     * ou si le contenu n'est pas une image PNG/JPEG réelle.
     */
    public static function signatureDataUri(?string $chemin): ?string
    {
        if (empty($chemin)) {
            return null;
        }

        // Cloisonnement : on n'embarque que ce qui vit sous storage/app/signatures.
        // Empêche qu'un chemin manipulé en base fasse lire un fichier arbitraire.
        $relatif = ltrim(str_replace('\\', '/', $chemin), '/');
        if (! str_starts_with($relatif, 'signatures/') || str_contains($relatif, '..')) {
            return null;
        }

        // Lecture par la façade Storage, et non par storage_path() : c'est le même
        // canal que l'écriture, donc la lecture reste cohérente quel que soit le
        // disque configuré (y compris un disque simulé en test).
        $disque = Storage::disk('local');

        if (! $disque->exists($relatif)) {
            return null;
        }

        $contenu = (string) $disque->get($relatif);

        // Type déterminé par le contenu réel, jamais par l'extension.
        $info = @getimagesizefromstring($contenu);
        $mime = $info['mime'] ?? null;

        if (! in_array($mime, ['image/png', 'image/jpeg'], true)) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($contenu);
    }
}
