<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** Contrôle d'un fichier déposé, sur son contenu RÉEL : ni l'extension ni le type annoncé ne font foi. */
final class FichierControle
{
    /** @return array{0:string,1:string} [type MIME, extension] ; refuse tout autre format */
    public static function verifier(UploadedFile $fichier, string $champ = 'fichiers'): array
    {
        $chemin = $fichier->getRealPath();
        $nom = $fichier->getClientOriginalName();

        if ($chemin === false || ! is_readable($chemin)) {
            throw ValidationException::withMessages([$champ => ["Le fichier « {$nom} » n'a pas pu être lu."]]);
        }

        if ((string) file_get_contents($chemin, false, null, 0, 5) === '%PDF-') {
            return ['application/pdf', 'pdf'];
        }

        $image = @getimagesize($chemin);
        if ($image !== false && in_array($image[2] ?? null, [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            return $image[2] === IMAGETYPE_PNG ? ['image/png', 'png'] : ['image/jpeg', 'jpg'];
        }

        throw ValidationException::withMessages([$champ => ["Le fichier « {$nom} » n'est ni un PDF ni une photo (JPG, PNG)."]]);
    }

    /** Nom d'origine affichable : sans chemin ni caractères de contrôle. */
    public static function nomPropre(string $nom, string $defaut = 'fichier'): string
    {
        $nom = basename(str_replace('\\', '/', $nom));
        $nom = preg_replace('/[\x00-\x1F\x7F]/u', '', $nom) ?? '';

        return $nom === '' ? $defaut : $nom;
    }
}
